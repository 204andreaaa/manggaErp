<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\AdvanceRequest;
use App\Models\Erp\BudgetPlanDetail;
use App\Models\Erp\ErpApproval;
use App\Models\Erp\ErpApprovalConfig;
use App\Models\Erp\ErpWorkItem;
use App\Models\Erp\ExpenseDeclaration;
use App\Helpers\NotificationHelper;
use App\Services\BudgetGuard;
use App\Services\BudgetRollupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpenseDeclarationController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->hasPermission('expense_declarations.view'), 403);

        $declarations = ExpenseDeclaration::with([
            'budgetPlanDetail.monthlyBudgetPlan.annualBudgetPlan.budgetParent',
            'advanceRequest', 'work', 'requestBy',
        ])->latest()->paginate(20);

        return view('erp.budget.expense_declarations.index', compact('declarations'));
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('expense_declarations.create'), 403);

        $advanceRequests = AdvanceRequest::with(['budgetPlanDetail.monthlyBudgetPlan.annualBudgetPlan', 'work', 'expenseDeclarations'])
            ->where('status', 'Approved')
            ->where('payment_status', 'Paid')
            ->whereNull('settled_at')
            ->latest()
            ->get();

        $preselectedAdvance = $request->query('advance_request_id');

        return view('erp.budget.expense_declarations.create', array_merge(
            AdvanceRequestController::budgetFormOptions(),
            [
                // active types, plus the type of any open kasbon (even if deactivated since)
                'expenseTypes' => \App\Models\ExpenseType::options(
                    $advanceRequests->map(fn ($a) => $a->budgetPlanDetail?->expense_type_id)->filter()->all()
                ),
                'advanceRequests' => $advanceRequests,
                'preselectedAdvance' => $advanceRequests->firstWhere('id', (int) $preselectedAdvance) ? (int) $preselectedAdvance : null,
            ]
        ));
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('expense_declarations.create'), 403);

        $withoutAdvance = $request->input('record_type') === 'without_advance';

        $data = $request->validate([
            'record_type' => ['required', 'in:with_advance,without_advance'],
            'advance_request_id' => ['nullable', 'exists:erp_advance_requests,id'],
            'area' => [$withoutAdvance ? 'required' : 'nullable', 'string', 'max:150'],
            'work_type' => [$withoutAdvance ? 'required' : 'nullable', 'string', 'max:80'],
            'work_subtype' => ['nullable', 'string', 'max:150'],
            'work_id' => [$withoutAdvance ? 'required' : 'nullable', 'exists:erp_work_items,id'],
            'request_by_id' => ['required', 'integer', 'exists:master.users,id'],
            'request_date' => ['required', 'date'],
            'vehicle_info' => ['nullable', 'string', 'max:150'],
            'site_name' => ['nullable', 'string', 'max:150'],
            'po_number' => ['nullable', 'string', 'max:80'],
            'lines' => ['required', 'array'],
            'lines.*.checked' => ['nullable', 'boolean'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.description' => ['nullable', 'string'],
        ]);

        $this->assertRecordTypeRules($data);

        $kasbonTypeIds = $data['record_type'] === 'with_advance' && !empty($data['advance_request_id'])
            ? [AdvanceRequest::with('budgetPlanDetail')->find($data['advance_request_id'])?->budgetPlanDetail?->expense_type_id]
            : [];
        $lines = AdvanceRequestController::checkedLines($data['lines'], \App\Models\ExpenseType::options(array_filter($kasbonTypeIds)));

        if ($withoutAdvance) {
            $workId = (int) $data['work_id'];
            $monthly = \App\Services\BudgetDetailResolver::monthlyFor(
                $workId, $data['area'], $data['work_type'], $data['work_subtype'] ?? null, $data['request_date']
            );
            foreach ($lines as $typeId => $line) {
                $lines[$typeId]['detail'] = \App\Services\BudgetDetailResolver::detailFor($monthly, $typeId);
            }
            // Early check; the final approval checks again against the live numbers.
            BudgetGuard::assertFits(array_values($lines));
        } else {
            // A declaration against a kasbon always lands in the kasbon's own month,
            // Account and WID — whatever the form posted for those is ignored.
            $advanceRequest = AdvanceRequest::with('budgetPlanDetail.monthlyBudgetPlan')->findOrFail($data['advance_request_id']);
            $workId = $advanceRequest->work_id;
            $monthly = $advanceRequest->budgetPlanDetail->monthlyBudgetPlan;

            // A kasbon for a specific expense type is declared under that same type;
            // only an "Other Expense" (code OTHER) kasbon may be split across any types.
            $kasbonTypeId = $advanceRequest->budgetPlanDetail->expense_type_id;
            if ($kasbonTypeId !== \App\Models\ExpenseType::otherId()) {
                $wrong = array_diff(array_keys($lines), [$kasbonTypeId]);
                if ($wrong) {
                    $kasbonType = $advanceRequest->budgetPlanDetail->expense_type;
                    throw ValidationException::withMessages([
                        'lines' => "Kasbon {$advanceRequest->code} untuk {$kasbonType}, jadi deklarasinya hanya boleh {$kasbonType}. Hapus: "
                            .implode(', ', array_map(fn ($id) => \App\Models\ExpenseType::nameOf($id), $wrong)).'.',
                    ]);
                }
            }

            // The budget was cut by the kasbon's own expense type, so every line
            // stays on the kasbon's detail; the line's type is kept for reporting.
            foreach ($lines as $typeId => $line) {
                $lines[$typeId]['detail'] = $advanceRequest->budgetPlanDetail;
            }
        }

        $created = DB::transaction(function () use ($data, $lines, $workId, $withoutAdvance) {
            if (!$withoutAdvance) {
                $this->assertFitsKasbon(
                    AdvanceRequest::with('budgetPlanDetail')->where('id', $data['advance_request_id'])->lockForUpdate()->firstOrFail(),
                    $lines
                );
            }

            $created = [];
            foreach ($lines as $typeId => $line) {
                $created[] = $this->createWithGeneratedCode([
                    'record_type' => $data['record_type'],
                    'budget_plan_detail_id' => $line['detail']->id,
                    'expense_type_id' => $typeId,
                    'advance_request_id' => $withoutAdvance ? null : $data['advance_request_id'],
                    'work_id' => $workId,
                    'site_name' => $data['site_name'] ?? null,
                    'is_indirect' => (bool) $line['detail']->is_indirect,
                    'po_number' => $withoutAdvance ? ($data['po_number'] ?? null) : null,
                    'vehicle_info' => $data['vehicle_info'] ?? null,
                    'request_by_id' => $data['request_by_id'],
                    'request_date' => $data['request_date'],
                    'description' => $line['description'] ?? null,
                    'amount_declaration' => $line['amount'],
                    'currency' => 'IDR',
                    'exchange_rate' => 1,
                    'converted_amount_idr' => $line['amount'],
                    // The kasbon was already approved (and its budget cut), so declaring
                    // against it needs no second approval; without advance still does.
                    'status' => $withoutAdvance ? 'Draft' : 'Approved',
                ]);
            }

            if (!$withoutAdvance) {
                $advanceRequest = AdvanceRequest::find($data['advance_request_id']);
                BudgetRollupService::recalculateAdvanceRequest($advanceRequest->id);
                BudgetRollupService::recalculateDetail($advanceRequest->budget_plan_detail_id);
            }

            return $created;
        });

        foreach ($created as $declaration) {
            NotificationHelper::pushLive('expense_declaration', $declaration->id, $declaration->status);
        }

        $message = count($created) === 1
            ? 'Expense Declaration berhasil dibuat.'
            : count($created).' Expense Declaration berhasil dibuat (satu per Expense Type): '.collect($created)->pluck('code')->implode(', ').'.';

        if (!$withoutAdvance) {
            return redirect()->route('erp.advance-requests.show', $data['advance_request_id'])->with('success', $message);
        }

        return count($created) === 1
            ? redirect()->route('erp.expense-declarations.show', $created[0])->with('success', $message)
            : redirect()->route('erp.expense-declarations.index')->with('success', $message);
    }

    public function show(ExpenseDeclaration $expenseDeclaration)
    {
        abort_unless(auth()->user()->hasPermission('expense_declarations.view') || $this->isInvolved($expenseDeclaration), 403);

        $expenseDeclaration->load([
            'budgetPlanDetail.monthlyBudgetPlan.annualBudgetPlan.budgetParent',
            'advanceRequest', 'work', 'requestBy',
            'approvals.assignedUser', 'approvals.actualApprover',
        ]);

        return view('erp.budget.expense_declarations.show', compact('expenseDeclaration'));
    }

    public function submit(ExpenseDeclaration $expenseDeclaration)
    {
        abort_unless(auth()->user()->hasPermission('expense_declarations.create'), 403);

        return DB::transaction(function () use ($expenseDeclaration) {
            $expenseDeclaration = ExpenseDeclaration::where('id', $expenseDeclaration->id)->lockForUpdate()->firstOrFail();

            // A rejected declaration can be submitted again as-is: that starts a new
            // approval round from level 1, earlier rounds stay as history.
            if (!in_array($expenseDeclaration->status, ['Draft', 'Rejected'], true)) {
                return redirect()->back()->with('error', 'Hanya Expense Declaration berstatus Draft atau Rejected yang bisa disubmit.');
            }

            $latestRound = $expenseDeclaration->latestApprovalRound();
            if ($latestRound > 0 && $expenseDeclaration->status !== 'Rejected') {
                return redirect()->back()->with('error', 'Expense Declaration sudah pernah disubmit.');
            }

            $amount = (float) $expenseDeclaration->converted_amount_idr;
            $configs = ErpApprovalConfig::where('record_type', 'expense_declaration')
                ->forAmount($amount)
                ->orderBy('level')
                ->get();
            $configs = \App\Services\ApprovalAssignee::apply($configs, $expenseDeclaration);

            if ($configs->isEmpty()) {
                return redirect()->back()->with('error', 'Approval flow is not configured for this record type.');
            }

            // Submitting books the budget (only declarations without a kasbon spend budget
            // of their own), so it has to fit now.
            if ($expenseDeclaration->record_type === 'without_advance') {
                $detail = BudgetPlanDetail::where('id', $expenseDeclaration->budget_plan_detail_id)->lockForUpdate()->firstOrFail();
                if ($shortfall = BudgetGuard::detailShortfall($detail, $amount, null, $expenseDeclaration->id)) {
                    return redirect()->back()->with('error', "Expense Declaration {$expenseDeclaration->code} tidak bisa diajukan. {$shortfall}");
                }
            }

            $isFirst = true;
            $firstApproverId = null;
            foreach ($configs as $config) {
                ErpApproval::create([
                    'expense_declaration_id' => $expenseDeclaration->id,
                    'level' => $config->level,
                    'round' => $latestRound + 1,
                    'submitted_by_id' => auth()->id(),
                    'assigned_to_role_id' => $config->role_id,
                    'assigned_to_user_id' => $config->user_id,
                    'status' => $isFirst ? 'Pending' : 'Waiting',
                ]);
                if ($isFirst) {
                    $firstApproverId = $config->user_id;
                }
                $isFirst = false;
            }

            $expenseDeclaration->update(['status' => 'Submitted']);
            BudgetRollupService::recalculateDetail($expenseDeclaration->budget_plan_detail_id);

            NotificationHelper::pushLive('expense_declaration', $expenseDeclaration->id, $expenseDeclaration->status);

            if ($firstApproverId) {
                NotificationHelper::send(
                    $firstApproverId,
                    'expense_declaration_submitted',
                    'Deklarasi Menunggu Persetujuan',
                    "Expense Declaration {$expenseDeclaration->code} menunggu persetujuan Anda.",
                    route('erp.expense-declarations.show', $expenseDeclaration),
                    'expense_declaration',
                    $expenseDeclaration->id
                );
            }

            return redirect()->back()->with('success', 'Expense Declaration submitted for approval.');
        });
    }

    public function approve(Request $request, ErpApproval $approval)
    {
        // Who may act is decided by Approval Config (the person / role on the step), checked below.

        $request->validate(['comments' => 'nullable|string']);

        return DB::transaction(function () use ($request, $approval) {
            $approval = ErpApproval::where('id', $approval->id)->lockForUpdate()->firstOrFail();

            if ($approval->status !== 'Pending') {
                return redirect()->back()->with('error', 'Tahap approval ini sudah diproses sebelumnya.');
            }

            $user = auth()->user();
            $isSuperadmin = $user->hasRole('superadmin');
            $isDesignatedApprover = false;

            if ($approval->assigned_to_user_id) {
                $isDesignatedApprover = ($user->id == $approval->assigned_to_user_id);
            } elseif ($approval->assigned_to_role_id) {
                $isDesignatedApprover = DB::connection('master')
                    ->table('role_user')
                    ->where('user_id', $user->id)
                    ->where('role_id', $approval->assigned_to_role_id)
                    ->exists();
            }

            if (!$isSuperadmin && !$isDesignatedApprover) {
                return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menyetujui tahap ini.');
            }

            $declaration = $approval->expense_declaration_id
                ? ExpenseDeclaration::where('id', $approval->expense_declaration_id)->lockForUpdate()->first()
                : null;

            if (!$isSuperadmin && $declaration && $declaration->request_by_id == $user->id) {
                return redirect()->back()->with('error', 'Anda tidak dapat menyetujui Expense Declaration yang Anda ajukan sendiri.');
            }

            // A without-advance declaration cuts the budget on its last approval,
            // so it must still fit right now.
            $isFinalApproval = $declaration
                && !$declaration->approvals()->where('round', $approval->round)->where('status', 'Waiting')->where('id', '!=', $approval->id)->exists();
            if ($isFinalApproval && $declaration->record_type === 'without_advance') {
                $detail = BudgetPlanDetail::where('id', $declaration->budget_plan_detail_id)->lockForUpdate()->firstOrFail();
                if ($shortfall = BudgetGuard::detailShortfall($detail, (float) $declaration->converted_amount_idr, null, $declaration->id)) {
                    return redirect()->back()->with('error', "Expense Declaration {$declaration->code} tidak bisa di-approve. {$shortfall}");
                }
            }

            $approval->update([
                'status' => 'Approved',
                'comments' => $request->input('comments'),
                'actual_approver_id' => $user->id,
                'approved_at' => now(),
                'is_override' => $isSuperadmin && !$isDesignatedApprover,
            ]);

            if ($declaration) {
                $nextApproval = $declaration->approvals()->where('round', $approval->round)->where('status', 'Waiting')->orderBy('level')->lockForUpdate()->first();

                if ($nextApproval) {
                    $nextApproval->update(['status' => 'Pending']);

                    NotificationHelper::pushLive('expense_declaration', $declaration->id, $declaration->status);

                    if ($nextApproval->assigned_to_user_id) {
                        NotificationHelper::send(
                            $nextApproval->assigned_to_user_id,
                            'expense_declaration_submitted',
                            'Deklarasi Menunggu Persetujuan',
                            "Expense Declaration {$declaration->code} menunggu persetujuan Anda.",
                            route('erp.expense-declarations.show', $declaration),
                            'expense_declaration',
                            $declaration->id
                        );
                    }
                } else {
                    $declaration->update(['status' => 'Approved']);

                    if ($declaration->record_type === 'with_advance' && $declaration->advance_request_id) {
                        BudgetRollupService::recalculateAdvanceRequest($declaration->advance_request_id);
                    }

                    BudgetRollupService::recalculateDetail($declaration->budget_plan_detail_id);

                    NotificationHelper::pushLive('expense_declaration', $declaration->id, $declaration->status);

                    if ($declaration->request_by_id) {
                        NotificationHelper::send(
                            $declaration->request_by_id,
                            'expense_declaration_approved',
                            'Deklarasi Disetujui',
                            "Expense Declaration {$declaration->code} telah disetujui.",
                            route('erp.expense-declarations.show', $declaration),
                            'expense_declaration',
                            $declaration->id
                        );
                    }
                }
            }

            return redirect()->back()->with('success', 'Expense Declaration berhasil disetujui.');
        });
    }

    public function reject(Request $request, ErpApproval $approval)
    {
        // Who may act is decided by Approval Config (the person / role on the step), checked below.

        $request->validate(['reason' => 'required|string|max:500']);

        return DB::transaction(function () use ($request, $approval) {
            $approval = ErpApproval::where('id', $approval->id)->lockForUpdate()->firstOrFail();

            if ($approval->status !== 'Pending') {
                return redirect()->back()->with('error', 'Tahap approval ini sudah diproses sebelumnya.');
            }

            $user = auth()->user();
            $isAuthorized = $user->hasRole('superadmin');

            if (!$isAuthorized && $approval->assigned_to_user_id) {
                $isAuthorized = ($user->id == $approval->assigned_to_user_id);
            } elseif (!$isAuthorized && $approval->assigned_to_role_id) {
                $isAuthorized = DB::connection('master')
                    ->table('role_user')
                    ->where('user_id', $user->id)
                    ->where('role_id', $approval->assigned_to_role_id)
                    ->exists();
            }

            if (!$isAuthorized) {
                return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menolak tahap ini.');
            }

            $approval->update([
                'status' => 'Rejected',
                'comments' => $request->input('reason'),
                'actual_approver_id' => $user->id,
                'approved_at' => now(),
            ]);

            $declaration = $approval->expense_declaration_id
                ? ExpenseDeclaration::where('id', $approval->expense_declaration_id)->lockForUpdate()->first()
                : null;

            if ($declaration) {
                $declaration->approvals()->where('round', $approval->round)->where('status', 'Waiting')->update(['status' => 'Cancelled']);
                $declaration->update(['status' => 'Rejected']);
                // releases the budget booked at submit
                BudgetRollupService::recalculateDetail($declaration->budget_plan_detail_id);

                NotificationHelper::pushLive('expense_declaration', $declaration->id, $declaration->status);

                if ($declaration->request_by_id) {
                    NotificationHelper::send(
                        $declaration->request_by_id,
                        'expense_declaration_rejected',
                        'Deklarasi Ditolak',
                        "Expense Declaration {$declaration->code} ditolak. Alasan: {$request->input('reason')}",
                        route('erp.expense-declarations.show', $declaration),
                        'expense_declaration',
                        $declaration->id
                    );
                }
            }

            return redirect()->back()->with('success', 'Expense Declaration berhasil ditolak.');
        });
    }

    /**
     * A declaration may never exceed what is left of its kasbon. No budget check
     * beyond that: the kasbon already cut its detail when it was approved.
     */
    private function assertFitsKasbon(AdvanceRequest $advanceRequest, array $lines): void
    {
        $alreadyDeclared = (float) $advanceRequest->expenseDeclarations()
            ->where('record_type', 'with_advance')
            ->where('status', '!=', 'Rejected')
            ->sum('converted_amount_idr');
        $left = (float) $advanceRequest->actual_amount - $alreadyDeclared;
        $total = array_sum(array_map(fn ($l) => (float) $l['amount'], $lines));

        if ($total > $left + 0.005) {
            throw ValidationException::withMessages([
                'lines' => 'Total deklarasi Rp '.BudgetGuard::money($total)." melebihi sisa kasbon {$advanceRequest->code} Rp ".BudgetGuard::money($left).'.',
            ]);
        }
    }

    private function assertRecordTypeRules(array $data): void
    {
        if ($data['record_type'] === 'with_advance') {
            if (empty($data['advance_request_id'])) {
                throw ValidationException::withMessages([
                    'advance_request_id' => 'Deklarasi with_advance wajib memilih kasbon (Advance Request).',
                ]);
            }

            $advanceRequest = AdvanceRequest::find($data['advance_request_id']);
            if (!$advanceRequest || $advanceRequest->status !== 'Approved' || $advanceRequest->payment_status !== 'Paid') {
                throw ValidationException::withMessages([
                    'advance_request_id' => 'Kasbon yang dipilih harus berstatus Approved dan sudah Paid.',
                ]);
            }
            if ($advanceRequest->isSettled()) {
                throw ValidationException::withMessages([
                    'advance_request_id' => "Kasbon {$advanceRequest->code} sudah di-settle (ditutup), tidak bisa dideklarasikan lagi.",
                ]);
            }
        } else {
            if (!empty($data['advance_request_id'])) {
                throw ValidationException::withMessages([
                    'advance_request_id' => 'Deklarasi without_advance tidak boleh menunjuk kasbon.',
                ]);
            }
        }
    }

    private function createWithGeneratedCode(array $data): ExpenseDeclaration
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DB::transaction(function () use ($data) {
                    $prefix = 'EXP'.now()->format('ym').'-';
                    $latest = ExpenseDeclaration::withTrashed()
                        ->where('code', 'like', $prefix.'%')
                        ->lockForUpdate()
                        ->orderByRaw('CAST(SUBSTRING(code, '.(strlen($prefix) + 1).') AS UNSIGNED) DESC')
                        ->value('code');

                    $num = 0;
                    if ($latest && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $latest, $m)) {
                        $num = (int) $m[1];
                    }

                    $data['code'] = $prefix.str_pad($num + 1, 7, '0', STR_PAD_LEFT);

                    return ExpenseDeclaration::create($data);
                });
            } catch (\Illuminate\Database\QueryException $e) {
                if ($attempt === 2) {
                    throw $e;
                }
            }
        }
    }

    /**
     * The requester and the people named on its approval steps may open the
     * document even without the module's view permission (e.g. an approver from
     * another division).
     */
    private function isInvolved($document): bool
    {
        $user = auth()->user();
        if ($document->request_by_id == $user->id) {
            return true;
        }
        $roleIds = $user->roles()->pluck('roles.id')->all();

        return $document->approvals()
            ->where(fn ($q) => $q->where('assigned_to_user_id', $user->id)->orWhereIn('assigned_to_role_id', $roleIds ?: [0]))
            ->exists();
    }
}

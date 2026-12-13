<?php

namespace App\Http\Controllers\Erp;

use App\Helpers\NotificationHelper;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Erp\RequestForm;
use App\Models\Erp\Vehicle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RequestFormController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->hasPermission('request_forms.view'), 403);

        return view('erp.request_form.index');
    }

    public function datatable(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('request_forms.view'), 403);

        $draw = (int) $request->input('draw', 1);
        $start = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $orderColIdx = (int) $request->input('order.0.column', 1);
        $orderDir = $request->input('order.0.dir', 'desc') === 'asc' ? 'asc' : 'desc';
        $search = trim((string) $request->input('search.value', ''));

        $query = RequestForm::query()->withCount('items');
        $recordsTotal = (clone $query)->count();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('rf_no', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('requestor', 'like', "%{$search}%")
                    ->orWhere('remark', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%");
            });
        }

        $recordsFiltered = (clone $query)->count();

        $columnsMap = [
            1 => 'rf_no',
            2 => 'record_type',
            3 => 'project_code',
            4 => 'requestor',
            5 => 'rf_date',
            6 => 'status',
            7 => 'total_amount',
        ];
        $orderCol = $columnsMap[$orderColIdx] ?? 'created_at';

        $rows = $query->orderBy($orderCol, $orderDir)
            ->skip($start)
            ->take($length)
            ->get()
            ->map(function (RequestForm $rf, int $i) use ($start) {
                // Auto-sync status for legacy submitted RFs
                // (not an RF reopened by unlock: it is Draft on purpose and keeps its old rounds)
                if ($rf->status === 'Draft' && $rf->currentApprovals()->count() > 0 && ! $rf->openRevision()) {
                    $allApproved = $rf->currentApprovals()->where('status', '!=', 'Approved')->count() === 0;
                    $rf->status = $allApproved ? 'Approved' : 'Submitted';
                    $rf->update(['status' => $rf->status]);
                }

                $statusClass = match ($rf->status) {
                    'Approved' => 'success',
                    'Submitted' => 'info',
                    'Rejected' => 'danger',
                    default => 'secondary',
                };

                $viewUrl = route('erp.request-form.show', $rf);

                return [
                    'rownum' => $start + $i + 1,
                    'rf_no' => '<a class="fw-semibold" href="'.$viewUrl.'">'.e($rf->rf_no).'</a>',
                    'record_type' => e($rf->record_type_label),
                    'project_code' => e($rf->project_code ?? '-'),
                    'requestor' => e($rf->requestor ?? '-'),
                    'rf_date' => $rf->rf_date?->format('Y/m/d') ?? '-',
                    'status' => '<span class="badge bg-label-'.$statusClass.'">'.e($rf->status).'</span>',
                    'total_amount' => 'IDR '.number_format($rf->total_amount, 0, ',', '.'),
                    'remark' => e(\Illuminate\Support\Str::limit($rf->remark ?? '-', 60)),
                    'items_count' => $rf->items_count,
                    'actions' => '<a href="'.$viewUrl.'" class="btn btn-sm btn-primary"><i class="bx bx-show"></i></a>',
                ];
            });

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('request_forms.create'), 403);

        $recordType = $request->query('type');
        abort_unless(in_array($recordType, ['project', 'non_project'], true), 404);

        $products = \App\Models\Erp\ErpProduct::orderBy('name')->get();
        $users = \App\Models\User::orderBy('name')->get();
        $subProjects = \App\Models\Erp\ErpSubProject::with(['budgetParent', 'workItems'])->get();
        $workItems = \App\Models\Erp\ErpWorkItem::with('subProject.budgetParent')->get();

        return view('erp.request_form.create', [
            'recordType' => $recordType,
            'recordTypeLabel' => $recordType === 'project' ? 'Project Based' : 'Non Project Based',
            'nextRfNo' => $this->generateNextCode(),
            'products' => $products,
            'users' => $users,
            'subProjects' => $subProjects,
            'workItems' => $workItems,
            'vehicles' => $this->vehicleOptions(),
        ] + $this->departmentFormData() + $this->budgetFormData());
    }

    /**
     * Show the create form pre-filled from an existing RF ("Clone"). Nothing is
     * persisted here — it's the same create/store flow as a brand new RF, just
     * with the fields and line items pre-populated so the user can review, edit,
     * add, or remove anything before actually saving.
     */
    public function cloneForm(RequestForm $requestForm)
    {
        abort_unless(auth()->user()->hasPermission('request_forms.create'), 403);

        $requestForm->load('items');

        $recordType = $requestForm->record_type;

        $products = \App\Models\Erp\ErpProduct::orderBy('name')->get();
        $users = \App\Models\User::orderBy('name')->get();
        $subProjects = \App\Models\Erp\ErpSubProject::with(['budgetParent', 'workItems'])->get();
        $workItems = \App\Models\Erp\ErpWorkItem::with('subProject.budgetParent')->get();

        // Copy the requester-entered values as-is (qty, cost, product, etc.), but
        // always reset anything that reflects the SOURCE RF's own progress —
        // qty_fulfilled and status — since the cloned RF hasn't been through
        // PR/PO/approval yet.
        $cloneItems = $requestForm->items->map(fn ($item) => [
            'product_name' => $item->product_name,
            'product_id_text' => $item->product_id_text,
            'wid' => $item->wid,
            'area' => $item->area,
            'work_type' => $item->work_type,
            'work_subtype' => $item->work_subtype,
            'currency' => $item->currency,
            'status' => 'Requested',
            'qty' => (string) $item->qty,
            'qty_fulfilled' => '0',
            'unit_cost' => (string) $item->unit_cost,
            'original_total_cost' => (string) $item->original_total_cost,
            'actual_cost' => (string) $item->actual_cost,
            'date_required' => optional($item->date_required)->format('Y-m-d'),
            'pic' => $item->pic,
            'within_budget' => $item->within_budget ? '1' : '0',
            'remark' => $item->remark,
            'vehicle_id' => $item->vehicle_id,
            'vehicle_cost_type' => $item->vehicle_cost_type,
            'rental_start_date' => optional($item->rental_start_date)->format('Y-m-d'),
            'rental_end_date' => optional($item->rental_end_date)->format('Y-m-d'),
        ])->values()->all();

        return view('erp.request_form.create', [
            'recordType' => $recordType,
            'recordTypeLabel' => $recordType === 'project' ? 'Project Based' : 'Non Project Based',
            'nextRfNo' => $this->generateNextCode(),
            'products' => $products,
            'users' => $users,
            'subProjects' => $subProjects,
            'workItems' => $workItems,
            'vehicles' => $this->vehicleOptions($requestForm),
            'cloneFrom' => $requestForm,
            'cloneItems' => $cloneItems,
        ] + $this->departmentFormData() + $this->budgetFormData());
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('request_forms.create'), 403);

        $data = $request->validate([
            'record_type' => ['required', Rule::in(['project', 'non_project'])],
            'project_code' => ['required_if:record_type,project', 'nullable', 'max:80'],
            'requestor' => ['nullable', 'max:120'],
            'owner' => ['nullable', 'max:120'],
            'priority' => ['required', 'max:40'],
            'remark' => ['nullable', 'string'],
            'long_remark' => ['nullable', 'string'],
            'recommend_supplier' => ['nullable', 'max:200'],
            'rf_date' => ['required', 'date'],
            'expense_type_id' => $this->expenseTypeRule(),
            'items' => ['nullable', 'array'],
            'items.*.product_name' => ['required', 'max:180'],
            'items.*.product_id_text' => ['nullable', 'max:80'],
            'items.*.wid' => ['nullable', 'required_if:record_type,project', 'max:80'],
            'items.*.area' => ['nullable', 'required_if:record_type,project', 'max:255'],
            'items.*.work_type' => ['nullable', 'required_if:record_type,project', 'max:255'],
            'items.*.work_subtype' => ['nullable', 'max:255'],
            'items.*.currency' => ['required', 'max:10'],
            'items.*.original_total_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.actual_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.qty_fulfilled' => ['nullable', 'numeric', 'min:0'],
            'items.*.date_required' => ['nullable', 'date'],
            'items.*.pic' => ['nullable', 'max:120'],
            'items.*.within_budget' => ['nullable', 'boolean'],
            'items.*.status' => ['required', Rule::in(['Requested', 'Ordered', 'Completed', 'Cancelled'])],
            'items.*.remark' => ['nullable', 'string'],
        ] + $this->vehicleRules() + [
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ], [
            'items.*.wid.required_if' => 'WID wajib dipilih untuk setiap item pada RF Project.',
            'items.*.area.required_if' => 'Area / Jenis Pekerjaan (Annual Plan WID) wajib dipilih untuk setiap item pada RF Project.',
            'items.*.work_type.required_if' => 'Area / Jenis Pekerjaan (Annual Plan WID) wajib dipilih untuk setiap item pada RF Project.',
            'expense_type_id.required' => 'Jenis Biaya wajib dipilih.',
        ] + self::VEHICLE_MESSAGES);
        $this->assertVehicleLines($data['items'] ?? []);
        $this->assertBudgetLines($data);

        $department = $this->resolveDepartment($request, $data['record_type']);

        $rf = DB::transaction(function () use ($request, $data, $department) {
            $items = collect($data['items'] ?? [])->map(function (array $item) use ($data) {
                $qty = (float) $item['qty'];
                $unitCost = (int) ($item['unit_cost'] ?? 0);
                $actualCost = (int) ($item['actual_cost'] ?? 0);
                $effectiveCost = $actualCost > 0 ? $actualCost : $unitCost;

                $originalTotalCost = (int) ($item['original_total_cost'] ?? 0);
                if ($originalTotalCost <= 0 || $actualCost > 0) {
                    $originalTotalCost = (int) round($qty * $effectiveCost);
                }

                return [
                    'product_name' => $item['product_name'],
                    'product_id_text' => $item['product_id_text'] ?? null,
                    'wid' => $item['wid'] ?? null,
                    'currency' => $item['currency'],
                    'original_total_cost' => $originalTotalCost,
                    'actual_cost' => $effectiveCost,
                    'unit_cost' => $effectiveCost,
                    'qty' => $qty,
                    'qty_fulfilled' => (float) ($item['qty_fulfilled'] ?? 0),
                    'date_required' => $item['date_required'] ?? null,
                    'pic' => $item['pic'] ?? null,
                    'within_budget' => ! empty($item['within_budget']),
                    'status' => $item['status'],
                    'remark' => $item['remark'] ?? null,
                ] + $this->vehicleFields($item) + $this->budgetFields($data['record_type'], $item);
            });

            $rf = RequestForm::create($department + [
                'created_by_id' => auth()->id(),
                'rf_no' => $this->generateNextCode(),
                'record_type' => $data['record_type'],
                'project_code' => $data['record_type'] === 'project' ? $data['project_code'] : null,
                'requestor' => $data['requestor'] ?? auth()->user()->name ?? null,
                'owner' => $data['owner'] ?? auth()->user()->name ?? null,
                'priority' => $data['priority'],
                'remark' => $data['remark'] ?? null,
                'long_remark' => $data['long_remark'] ?? null,
                'recommend_supplier' => $data['recommend_supplier'] ?? null,
                'rf_date' => $data['rf_date'],
                'status' => 'Draft',
                'total_amount' => $items->sum('original_total_cost'),
                'expense_type_id' => (int) $data['expense_type_id'],
            ]);

            $items->values()->each(function (array $item, int $index) use ($rf) {
                $rf->items()->create(array_merge($item, [
                    'rf_detail_no' => $this->generateItemCode($rf->rf_no, $index + 1),
                ]));
            });

            // Save notes
            if (!empty($data['notes'])) {
                foreach ($data['notes'] as $noteContent) {
                    if (trim($noteContent) !== '') {
                        $rf->notesAttachments()->create([
                            'type' => 'note',
                            'content' => $noteContent,
                            'user_id' => auth()->id(),
                        ]);
                    }
                }
            }

            // Save attachments
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $file->store('erp/attachments', 'public');
                    $rf->notesAttachments()->create([
                        'type' => 'attachment',
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'user_id' => auth()->id(),
                    ]);
                }
            }

            // Approval steps will be generated when user clicks "Submit for Approval"

            return $rf;
        });

        NotificationHelper::pushLive('request_form', $rf->id, $rf->status);

        return redirect()
            ->route('erp.request-form.show', $rf)
            ->with('success', 'Request Form berhasil dibuat.');
    }

    public function edit(RequestForm $requestForm)
    {
        abort_unless($requestForm->isManageableBy(auth()->user()), 403, 'Hanya pembuat RF atau admin yang dapat mengubah Request Form ini.');
        abort_unless(in_array($requestForm->status, ['Draft', 'Rejected'], true), 403, 'Request Form hanya dapat di-edit saat berstatus Draft atau Rejected.');

        $requestForm->load(['items', 'notesAttachments']);
        $products = \App\Models\Erp\ErpProduct::orderBy('name')->get();
        $users = \App\Models\User::orderBy('name')->get();
        $subProjects = \App\Models\Erp\ErpSubProject::with(['budgetParent', 'workItems'])->get();
        $workItems = \App\Models\Erp\ErpWorkItem::with('subProject.budgetParent')->get();

        return view('erp.request_form.edit', [
            'rf' => $requestForm,
            'recordType' => $requestForm->record_type,
            'recordTypeLabel' => $requestForm->record_type === 'project' ? 'Project Based' : 'Non Project Based',
            'products' => $products,
            'users' => $users,
            'subProjects' => $subProjects,
            'workItems' => $workItems,
            'vehicles' => $this->vehicleOptions($requestForm),
        ] + $this->departmentFormData() + $this->budgetFormData($requestForm->expense_type_id));
    }

    public function update(Request $request, RequestForm $requestForm)
    {
        abort_unless($requestForm->isManageableBy(auth()->user()), 403, 'Hanya pembuat RF atau admin yang dapat mengubah Request Form ini.');
        abort_unless(in_array($requestForm->status, ['Draft', 'Rejected'], true), 403, 'Request Form hanya dapat di-edit saat berstatus Draft atau Rejected.');

        $data = $request->validate([
            'record_type' => ['required', Rule::in(['project', 'non_project'])],
            'project_code' => ['required_if:record_type,project', 'nullable', 'max:80'],
            'requestor' => ['nullable', 'max:120'],
            'owner' => ['nullable', 'max:120'],
            'priority' => ['required', 'max:40'],
            'remark' => ['nullable', 'string'],
            'long_remark' => ['nullable', 'string'],
            'recommend_supplier' => ['nullable', 'max:200'],
            'rf_date' => ['required', 'date'],
            'expense_type_id' => $this->expenseTypeRule($requestForm->expense_type_id),
            'items' => ['nullable', 'array'],
            'items.*.id' => ['nullable', 'exists:request_form_items,id'],
            'items.*.product_name' => ['required', 'max:180'],
            'items.*.product_id_text' => ['nullable', 'max:80'],
            'items.*.wid' => ['nullable', 'required_if:record_type,project', 'max:80'],
            'items.*.area' => ['nullable', 'required_if:record_type,project', 'max:255'],
            'items.*.work_type' => ['nullable', 'required_if:record_type,project', 'max:255'],
            'items.*.work_subtype' => ['nullable', 'max:255'],
            'items.*.currency' => ['required', 'max:10'],
            'items.*.original_total_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.actual_cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
            'items.*.qty_fulfilled' => ['nullable', 'numeric', 'min:0'],
            'items.*.date_required' => ['nullable', 'date'],
            'items.*.pic' => ['nullable', 'max:120'],
            'items.*.within_budget' => ['nullable', 'boolean'],
            'items.*.status' => ['required', Rule::in(['Requested', 'Ordered', 'Completed', 'Cancelled'])],
            'items.*.remark' => ['nullable', 'string'],
        ] + $this->vehicleRules() + [
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string'],
        ], [
            'items.*.wid.required_if' => 'WID wajib dipilih untuk setiap item pada RF Project.',
            'items.*.area.required_if' => 'Area / Jenis Pekerjaan (Annual Plan WID) wajib dipilih untuk setiap item pada RF Project.',
            'items.*.work_type.required_if' => 'Area / Jenis Pekerjaan (Annual Plan WID) wajib dipilih untuk setiap item pada RF Project.',
            'expense_type_id.required' => 'Jenis Biaya wajib dipilih.',
        ] + self::VEHICLE_MESSAGES);
        $this->assertVehicleLines($data['items'] ?? []);
        $this->assertBudgetLines($data);
        $this->assertLinesKeepPurchases($requestForm, $data['items'] ?? []);

        $department = $this->resolveDepartment($request, $data['record_type'], $requestForm);

        DB::transaction(function () use ($request, $data, $requestForm, $department) {
            $itemsData = collect($data['items'] ?? [])->map(function (array $item) use ($data) {
                $qty = (float) $item['qty'];
                $unitCost = (int) ($item['unit_cost'] ?? 0);
                $actualCost = (int) ($item['actual_cost'] ?? 0);
                $effectiveCost = $actualCost > 0 ? $actualCost : $unitCost;

                $originalTotalCost = (int) ($item['original_total_cost'] ?? 0);
                if ($originalTotalCost <= 0 || $actualCost > 0) {
                    $originalTotalCost = (int) round($qty * $effectiveCost);
                }

                return array_merge($item, [
                    'original_total_cost' => $originalTotalCost,
                    'actual_cost' => $effectiveCost,
                    'unit_cost' => $effectiveCost,
                    'qty' => $qty,
                    'qty_fulfilled' => (float) ($item['qty_fulfilled'] ?? 0),
                    'within_budget' => ! empty($item['within_budget']),
                ], $this->vehicleFields($item), $this->budgetFields($data['record_type'], $item));
            });

            $requestForm->update($department + [
                'record_type' => $data['record_type'],
                'project_code' => $data['record_type'] === 'project' ? $data['project_code'] : null,
                'requestor' => $data['requestor'] ?? auth()->user()->name ?? null,
                'owner' => $data['owner'] ?? auth()->user()->name ?? null,
                'priority' => $data['priority'],
                'remark' => $data['remark'] ?? null,
                'long_remark' => $data['long_remark'] ?? null,
                'recommend_supplier' => $data['recommend_supplier'] ?? null,
                'rf_date' => $data['rf_date'],
                'total_amount' => $itemsData->sum('original_total_cost'),
                'expense_type_id' => (int) $data['expense_type_id'],
            ]);

            // Nomor baris baru melanjutkan nomor tertinggi yang ada (count+1 bisa bentrok setelah ada baris dihapus)
            $lastSequence = (int) $requestForm->items()->pluck('rf_detail_no')
                ->map(fn ($no) => (int) substr((string) $no, strrpos((string) $no, '-') + 1))
                ->max();

            // Delete removed items
            $existingItemIds = $requestForm->items()->pluck('id')->toArray();
            $submittedItemIds = $itemsData->pluck('id')->filter()->toArray();
            $itemsToDelete = array_diff($existingItemIds, $submittedItemIds);
            
            if (!empty($itemsToDelete)) {
                $requestForm->items()->whereIn('id', $itemsToDelete)->delete();
            }

            // Update or Create items
            $itemsData->values()->each(function (array $item, int $index) use ($requestForm, &$lastSequence) {
                $itemData = collect($item)->except('id')->toArray();
                if (empty($item['id'])) {
                    $requestForm->items()->create(array_merge($itemData, [
                        'rf_detail_no' => $this->generateItemCode($requestForm->rf_no, ++$lastSequence),
                    ]));
                } else {
                    // through the model (same columns as before) so the change reaches the activity log
                    $requestForm->items()->whereKey($item['id'])->first()?->forceFill($itemData)->save();
                }
            });

            // Update notes (simplest is to delete text notes and recreate, keeping attachments)
            $requestForm->notesAttachments()->where('type', 'note')->delete();
            if (!empty($data['notes'])) {
                foreach ($data['notes'] as $noteContent) {
                    if (trim($noteContent) !== '') {
                        $requestForm->notesAttachments()->create([
                            'type' => 'note',
                            'content' => $noteContent,
                            'user_id' => auth()->id(),
                        ]);
                    }
                }
            }

            // Append new attachments
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $file->store('erp/attachments', 'public');
                    $requestForm->notesAttachments()->create([
                        'type' => 'attachment',
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'user_id' => auth()->id(),
                    ]);
                }
            }
        });

        NotificationHelper::pushLive('request_form', $requestForm->id, $requestForm->status);

        return redirect()
            ->route('erp.request-form.show', $requestForm)
            ->with('success', 'Request Form berhasil diperbarui.');
    }

    public function show(RequestForm $requestForm)
    {
        abort_unless(auth()->user()->hasPermission('request_forms.view') || $this->isInvolvedIn([$requestForm->approvals()], $requestForm->created_by_id), 403);

        // Opening the RF counts as reading the viewer's notifications about it.
        \App\Models\Notification::where('user_id', auth()->id())
            ->forCurrentProject()
            ->where('reference_type', 'request_form')->where('reference_id', $requestForm->id)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        // Auto-fix status for RF records submitted prior to status bug fix
        if ($requestForm->status === 'Draft' && $requestForm->currentApprovals()->count() > 0 && ! $requestForm->openRevision()) {
            $allApproved = $requestForm->currentApprovals()->where('status', '!=', 'Approved')->count() === 0;
            $newStatus = $allApproved ? 'Approved' : 'Submitted';
            $requestForm->update(['status' => $newStatus]);
            $requestForm->status = $newStatus;
        }

        $requestForm->load([
            'items.vehicle',
            'notesAttachments.user',
            'purchaseRequests.items',
            'approvals.assignedRole',
            'approvals.assignedUser',
            'approvals.actualApprover',
        ]);

        return view('erp.request_form.show', [
            'rf' => $requestForm,
        ]);
    }

    /**
     * Reopen an RF for changes. The approval history stays (the next submit is a new round
     * from level 1) and the unlock is logged as a revision. A PR with no PO yet is cancelled
     * (kept as history; a new PR is made after the RF is approved again). A PO that already
     * has goods receipt or payment blocks the unlock: change it through a PO revision / retur.
     */
    public function unlock(Request $request, RequestForm $requestForm)
    {
        abort_unless(auth()->user()->hasRole('superadmin'), 403, 'Hanya Superadmin yang dapat melakukan unlock.');

        if ($requestForm->status === 'Draft') {
            return redirect()->back()->with('error', 'Request Form sudah berstatus Draft.');
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Alasan unlock wajib diisi.',
        ]);

        $activePos = $requestForm->purchaseOrders()->where('status', '!=', 'Cancelled')->get();
        $busy = $activePos->filter(fn ($po) => \App\Services\PurchaseOrderPayments::hasActivity($po))->pluck('po_no');
        if ($busy->isNotEmpty()) {
            return redirect()->back()->with('error', 'RF tidak bisa di-unlock karena PO '.$busy->join(', ')
                .' sudah ada penerimaan barang (GR) atau pembayaran. Ubah lewat Revisi PO / Retur ke Supplier.');
        }

        $cancelledPrs = [];
        DB::transaction(function () use ($requestForm, $data, $activePos, &$cancelledPrs) {
            $requestForm = RequestForm::whereKey($requestForm->id)->lockForUpdate()->first();
            $revisionNo = (int) $requestForm->revisions()->max('revision_no') + 1;

            // steps of the current round that never happened stop here; the rest stays as history
            $requestForm->currentApprovals()->whereIn('status', ['Pending', 'Waiting'])->update(['status' => 'Cancelled']);

            // no PO yet: the PR no longer matches the RF; cancel it and give its qty back to the RF lines
            if ($activePos->isEmpty()) {
                foreach ($requestForm->activePurchaseRequests()->with('items.requestFormItem')->get() as $pr) {
                    foreach ($pr->items as $prItem) {
                        if ($rfItem = $prItem->requestFormItem) {
                            $left = max(0, (float) $rfItem->qty_fulfilled - (float) $prItem->pr_requested_qty);
                            $rfItem->update(['qty_fulfilled' => $left, 'status' => $left > 0 ? 'Ordered' : 'Requested']);
                        }
                    }
                    $pr->update(['status' => 'Cancelled', 'cancelled_at' => now(),
                        'cancel_reason' => "RF di-unlock untuk Revisi {$revisionNo}"]);
                    $cancelledPrs[] = $pr->pr_no;
                }
            }

            $requestForm->revisions()->create([
                'revision_no' => $revisionNo,
                'status' => 'Open',
                'reason' => $data['reason'],
                'opened_by_id' => auth()->id(),
                'status_before' => $requestForm->status,
                'before' => \App\Models\Erp\RequestFormRevision::snapshot($requestForm),
            ]);

            $requestForm->update(['status' => 'Draft']);
        });

        NotificationHelper::pushLive('request_form', $requestForm->id, 'Draft');

        $message = 'Request Form di-unlock (Revisi). Riwayat approval tetap disimpan; submit ulang memulai approval baru dari awal.';
        if ($cancelledPrs) {
            $message .= ' PR '.implode(', ', $cancelledPrs).' dibatalkan; buat PR baru setelah RF disetujui lagi.';
        } elseif ($activePos->isNotEmpty()) {
            $message .= ' PO '.$activePos->pluck('po_no')->join(', ').' tetap berjalan: barang yang sudah di-PO tidak bisa dihapus dan qty-nya tidak bisa di bawah qty PO.';
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * A line already on a PR or PO cannot be removed (the database would delete those PR / PO
     * lines with it); set its status to Cancelled instead. While a PO is active the RF qty may
     * not drop below what that PO orders: revise the PO first.
     */
    private function assertLinesKeepPurchases(RequestForm $requestForm, array $items): void
    {
        $kept = collect($items)->keyBy(fn ($item) => (int) ($item['id'] ?? 0));
        $errors = [];
        // a PR that was deleted no longer counts; a cancelled one is history and does
        $lines = $requestForm->items()->withCount([
            'purchaseRequestItems' => fn ($q) => $q->whereHas('purchaseRequest'),
            'purchaseOrderItems',
        ])->get();
        foreach ($lines as $line) {
            if (! $kept->has($line->id)) {
                if ($line->purchase_request_items_count > 0 || $line->purchase_order_items_count > 0) {
                    $errors[] = "{$line->product_name} sudah ada di PR/PO dan tidak bisa dihapus. Ubah status barisnya menjadi Cancelled.";
                }
                continue;
            }
            $onPo = $line->purchase_order_items_count > 0 ? $line->activePoQty() : 0;
            if ($onPo > 0 && (float) $kept[$line->id]['qty'] < $onPo - 0.00001) {
                $errors[] = "Qty {$line->product_name} tidak boleh di bawah qty PO aktif ("
                    .rtrim(rtrim(number_format($onPo, 2, '.', ''), '0'), '.').'). Revisi PO-nya dulu.';
            }
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => $errors]);
        }
    }

    public function destroy(RequestForm $requestForm)
    {
        abort_unless(auth()->user()->hasRole('superadmin'), 403, 'Hanya Superadmin yang berhak menghapus Request Form.');

        if ($reason = $requestForm->deleteBlockReason()) {
            return redirect()->back()->with('error', $reason);
        }

        DB::transaction(function () use ($requestForm) {
            $affectedProductIds = [];

            // 1. Only cancelled POs can be left here (their budget was refunded on cancel); clear them out
            foreach ($requestForm->purchaseOrders as $po) {
                // Track affected products to resync prices after deletion
                foreach ($po->items as $poItem) {
                    $rfItem = $poItem->requestFormItem;
                    $p = $rfItem?->erpProduct
                        ?: \App\Models\Erp\ErpProduct::where('product_code', $rfItem?->product_id_text)
                            ->orWhere('name', $rfItem?->product_name)
                            ->first();
                    if ($p) {
                        $affectedProductIds[] = $p->id;
                    }
                }

                // Delete Payment Advices belonging to this PO
                foreach ($po->paymentAdvices as $pa) {
                    foreach ($pa->details as $pad) {
                        $pad->approvals()->delete();
                        $pad->delete();
                    }
                    $pa->approvals()->delete();
                    $pa->delete();
                }

                // Delete Goods Receipts belonging to this PO
                foreach ($po->goodsReceipts as $gr) {
                    $gr->items()->delete();
                    $gr->delete();
                }

                // Delete PO Items, Approvals, Notes, and the PO record
                $po->items()->delete();
                $po->approvals()->delete();
                $po->notesAttachments()->delete();
                $po->delete();
            }

            // Resync product buying prices to latest remaining approved PO
            foreach (array_unique($affectedProductIds) as $pId) {
                \App\Models\Erp\ErpProduct::syncBuyingPriceFromLatestApprovedPo($pId);
            }

            // 2. Process and delete all Purchase Requests linked to this RF
            foreach ($requestForm->purchaseRequests as $pr) {
                $pr->items()->delete();
                $pr->delete();
            }

            // 3. Delete Request Form items, approvals, notes, and the RF record itself
            $requestForm->items()->delete();
            $requestForm->approvals()->delete();
            $requestForm->notesAttachments()->delete();
            $requestForm->delete();

            NotificationHelper::pushLive('request_form', $requestForm->id, 'Deleted');
        });

        return redirect()->route('erp.request-form.index')->with('success', "Request Form {$requestForm->rf_no} beserta PR dan PO yang sudah di-cancel berhasil dihapus.");
    }

    /** Admins choose which department a non-project RF is charged to; everyone else is locked to their own. */
    private function canPickDepartment(): bool
    {
        return auth()->user()->hasRole(['admin', 'superadmin']);
    }

    private function departmentFormData(): array
    {
        return [
            'canPickDepartment' => $this->canPickDepartment(),
            'departments' => Department::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'myDepartment' => Department::forUser(auth()->user()),
        ];
    }

    /**
     * The department columns for a save. Project RFs have none. A non-admin's RF keeps the
     * department it was stamped with, else takes its creator's; without one it is refused.
     */
    private function resolveDepartment(Request $request, string $recordType, ?RequestForm $existing = null): array
    {
        if ($recordType !== 'non_project') {
            return ['department_id' => null, 'department_name' => null];
        }

        if ($this->canPickDepartment()) {
            $request->validate([
                'department_id' => ['required', Rule::exists('master.departments', 'id')->where('status', 'active')],
            ], [
                'department_id.required' => 'Departemen wajib dipilih untuk RF Non Project.',
                'department_id.exists' => 'Departemen yang dipilih tidak ditemukan atau tidak aktif.',
            ]);
            $department = Department::find($request->input('department_id'));
        } elseif ($existing?->department_id) {
            return ['department_id' => $existing->department_id, 'department_name' => $existing->department_name];
        } else {
            $owner = $existing?->created_by_id ? User::find($existing->created_by_id) : auth()->user();
            $department = Department::forUser($owner);
            if (! $department) {
                throw ValidationException::withMessages([
                    'department_id' => 'Data departemen pembuat RF belum lengkap. Minta admin melengkapi departemen di data user/karyawan sebelum membuat RF Non Project.',
                ]);
            }
        }

        return ['department_id' => $department->id, 'department_name' => $department->name];
    }

    /** One active master expense type (or the one this RF already has). */
    private function expenseTypeRule(?int $keep = null): array
    {
        $allowed = \App\Models\ExpenseType::options(array_filter([$keep]))->pluck('id')->all();

        return ['required', 'integer', Rule::in($allowed)];
    }

    /**
     * Expense types to pick, and every Annual Plan combination per WID / year so a
     * line only offers the area / work type / subtype its WID has a plan for.
     */
    private function budgetFormData(?int $keepTypeId = null): array
    {
        $combos = \App\Models\Erp\AnnualBudgetPlan::with('workItem:id,wid_code')
            ->get(['id', 'work_item_id', 'year', 'area', 'work_type', 'work_subtype'])
            ->filter(fn ($a) => $a->workItem)
            ->map(fn ($a) => [
                'wid' => $a->workItem->wid_code,
                'year' => (int) $a->year,
                'area' => $a->area,
                'work_type' => $a->work_type,
                'work_subtype' => $a->work_subtype ?? '',
            ])->unique(fn ($c) => implode('|', $c))->values();

        return [
            'expenseTypes' => \App\Models\ExpenseType::options(array_filter([$keepTypeId])),
            'budgetCombos' => $combos,
        ];
    }

    /** Area / work type / subtype are kept on project lines only. */
    private function budgetFields(string $recordType, array $item): array
    {
        $project = $recordType === 'project';

        return [
            'area' => $project ? ($item['area'] ?? null) : null,
            'work_type' => $project ? ($item['work_type'] ?? null) : null,
            'work_subtype' => $project && ($item['work_subtype'] ?? '') !== '' ? $item['work_subtype'] : null,
        ];
    }

    /**
     * A project line names a WID and one of that WID's Annual Plans (area / work type /
     * subtype) in the RF's year, which is where its PO will draw budget from.
     */
    private function assertBudgetLines(array $data): void
    {
        if ($data['record_type'] !== 'project') {
            return;
        }
        $year = \Carbon\Carbon::parse($data['rf_date'])->year;
        foreach ($data['items'] ?? [] as $index => $item) {
            $work = \App\Models\Erp\ErpWorkItem::where('wid_code', $item['wid'] ?? '')->first();
            $subtype = ($item['work_subtype'] ?? '') === '' ? null : $item['work_subtype'];
            $exists = $work && \App\Models\Erp\AnnualBudgetPlan::where('work_item_id', $work->id)
                ->where('year', $year)
                ->where('area', $item['area'] ?? '')
                ->where('work_type', $item['work_type'] ?? '')
                ->where(fn ($q) => $subtype === null
                    ? $q->whereNull('work_subtype')->orWhere('work_subtype', '')
                    : $q->where('work_subtype', $subtype))
                ->exists();
            if (!$exists) {
                throw ValidationException::withMessages([
                    "items.{$index}.area" => 'Item '.($index + 1).' ('.($item['product_name'] ?? '-').'): WID '.($item['wid'] ?? '-')
                        ." belum punya Annual Budget Plan tahun {$year} untuk area / jenis pekerjaan yang dipilih.",
                ]);
            }
        }
    }

    /** Active vehicles to pick on a line, plus any (now inactive) vehicle the RF already uses. */
    private function vehicleOptions(?RequestForm $rf = null)
    {
        $used = $rf ? $rf->items()->whereNotNull('vehicle_id')->pluck('vehicle_id')->all() : [];

        return Vehicle::where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $used))
            ->orderBy('plate_number')->get(['id', 'plate_number', 'ownership', 'brand', 'model']);
    }

    private const VEHICLE_MESSAGES = [
        'items.*.vehicle_cost_type.required_with' => 'Jenis biaya kendaraan (Sewa / Servis / Lainnya) wajib dipilih bila plat diisi.',
        'items.*.rental_start_date.required_if' => 'Periode sewa (mulai dan selesai) wajib diisi untuk biaya Sewa.',
        'items.*.rental_end_date.required_if' => 'Periode sewa (mulai dan selesai) wajib diisi untuk biaya Sewa.',
        'items.*.rental_end_date.after_or_equal' => 'Akhir periode sewa tidak boleh sebelum awalnya.',
    ];

    /** An RF line may name a vehicle: then it says what kind of cost it is, and a rent says its period. */
    private function vehicleRules(): array
    {
        return [
            'items.*.vehicle_id' => ['nullable', 'integer', Rule::exists('tenant.erp_vehicles', 'id')->whereNull('deleted_at')],
            'items.*.vehicle_cost_type' => ['nullable', 'required_with:items.*.vehicle_id', Rule::in(Vehicle::COST_TYPES)],
            'items.*.rental_start_date' => ['nullable', 'required_if:items.*.vehicle_cost_type,Sewa', 'date'],
            'items.*.rental_end_date' => ['nullable', 'required_if:items.*.vehicle_cost_type,Sewa', 'date', 'after_or_equal:items.*.rental_start_date'],
        ];
    }

    /** A rent can only be paid for a vehicle that is rented. */
    private function assertVehicleLines(array $items): void
    {
        foreach ($items as $index => $item) {
            if (($item['vehicle_cost_type'] ?? null) === 'Sewa' && !empty($item['vehicle_id'])
                && Vehicle::whereKey($item['vehicle_id'])->value('ownership') !== 'Rent') {
                throw ValidationException::withMessages([
                    "items.{$index}.vehicle_cost_type" => 'Biaya Sewa hanya untuk kendaraan sewa (Rent).',
                ]);
            }
        }
    }

    /** The vehicle columns of a line; without a vehicle (or for a non-rent cost) they are cleared. */
    private function vehicleFields(array $item): array
    {
        $vehicleId = !empty($item['vehicle_id']) ? (int) $item['vehicle_id'] : null;
        $type = $vehicleId ? ($item['vehicle_cost_type'] ?? null) : null;
        $rent = $type === 'Sewa';

        return [
            'vehicle_id' => $vehicleId,
            'vehicle_cost_type' => $type,
            'rental_start_date' => $rent ? $item['rental_start_date'] : null,
            'rental_end_date' => $rent ? $item['rental_end_date'] : null,
        ];
    }

    private function generateNextCode(): string
    {
        $prefix = 'RF-'.now()->format('Y-m').'-';
        $latest = RequestForm::withTrashed()
            ->where('rf_no', 'like', $prefix.'%')
            ->orderByRaw('CAST(SUBSTRING(rf_no, '.(strlen($prefix) + 1).') AS UNSIGNED) DESC')
            ->value('rf_no');

        $num = 0;
        if ($latest && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $latest, $match)) {
            $num = (int) $match[1];
        }

        return $prefix.str_pad($num + 1, 5, '0', STR_PAD_LEFT);
    }

    private function generateItemCode(string $rfNo, int $sequence): string
    {
        return 'RFIN-'.str_replace('RF-', '', $rfNo).'-'.str_pad($sequence, 3, '0', STR_PAD_LEFT);
    }
}

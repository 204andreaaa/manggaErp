<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\RequestForm;
use App\Models\Erp\RequestFormItem;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpPurchaseOrderItem;
use App\Models\Erp\ErpSupplier;
use App\Models\Erp\ErpWarehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ErpPurchaseOrderController extends Controller
{
    /** PO viewers, plus whoever takes part in it: owner, requester of its RF, approvers. */
    private function canViewPo(ErpPurchaseOrder $po, string ...$alsoPermissions): bool
    {
        $user = auth()->user();
        foreach (['purchase_orders.view', 'purchase_orders.verify', ...$alsoPermissions] as $permission) {
            if ($user->hasPermission($permission)) {
                return true;
            }
        }

        return $this->isInvolvedIn([$po->approvals()], $po->owner_id, $po->requestForm?->created_by_id)
            || $this->isConfiguredVerifier('po_verification');
    }

    public function dashboard()
    {
        abort_unless(auth()->user()->hasPermission('purchase_orders.view') || auth()->user()->hasPermission('purchase_orders.create'), 403);

        // Display approved RFs that have completed PRs
        $requestForms = RequestForm::where('status', 'Approved')
            ->whereHas('purchaseRequests', function ($q) {
                $q->whereIn('status', ['Submitted', 'Completed']);
            })
            ->with(['items', 'purchaseRequests', 'purchaseOrders'])
            ->latest()
            ->get();

        return view('erp.purchase_orders.dashboard', compact('requestForms'));
    }

    public function index()
    {
        abort_unless(auth()->user()->hasPermission('purchase_orders.view'), 403);

        $purchaseOrders = ErpPurchaseOrder::with(['supplier', 'warehouse'])->latest()->get();
        return view('erp.purchase_orders.index', compact('purchaseOrders'));
    }

    public function create(RequestForm $requestForm)
    {
        abort_unless(
            auth()->user()->hasPermission('purchase_orders.create'),
            403,
            'Hanya divisi Procurement atau Super Admin yang dapat membuat Purchase Order (PO).'
        );

        // A PO is made from the RF's PR: only lines on the PR, not yet on an active PO.
        if ($requestForm->status !== 'Approved') {
            return redirect()->back()->with('error', 'PO hanya bisa dibuat dari Request Form yang Approved (RF ini sedang berstatus '.$requestForm->status.').');
        }
        if (! $requestForm->activePurchaseRequests()->exists()) {
            return redirect()->back()->with('error', 'Buat PR dulu: PO hanya bisa dibuat dari Request Form yang sudah punya PR.');
        }
        $activePoItem = function ($q) {
            $q->whereHas('purchaseOrder', fn ($po) => $po->where('status', '!=', 'Cancelled'));
        };
        $onPr = fn ($q) => $q->whereHas('purchaseRequest', fn ($pr) => $pr->active());
        $outstandingItemsCount = $requestForm->items()->whereHas('purchaseRequestItems', $onPr)->whereDoesntHave('purchaseOrderItems', $activePoItem)->count();
        if ($outstandingItemsCount === 0) {
            return redirect()->back()->with('error', 'Semua barang di Request Form ini sudah dibuatkan PO.');
        }

        $requestForm->load(['items' => function($query) use ($activePoItem, $onPr) {
            $query->whereHas('purchaseRequestItems', $onPr)->whereDoesntHave('purchaseOrderItems', $activePoItem)->with('erpProduct.uom');
        }, 'purchaseRequests.items']);
        
        $suppliers = ErpSupplier::with(['paymentTerm', 'contacts'])->get();
        $warehouses = ErpWarehouse::where('is_active', true)->get();
        $paymentTerms = \App\Models\Erp\ErpPaymentTerm::where('is_active', true)->get();
        
        $projectId = session('project_id') ?? session('current_project');
        $activeProject = $projectId ? \App\Models\Project::find($projectId) : \App\Models\Project::where('is_active', true)->first();
        // The PO is billed to the PT of the project it is made in
        $defaultInvoiceTo = $activeProject?->letterheadName() ?? '';
        $defaultAttentionTo = $defaultInvoiceTo !== '' ? 'Finance ' . $defaultInvoiceTo : '';

        $usersQuery = \App\Models\User::orderBy('name');
        if ($projectId) {
            $usersQuery->whereHas('projects', function ($q) use ($projectId) {
                $q->where('projects.id', $projectId);
            });
        }
        $users = $usersQuery->get();
        if ($users->isEmpty()) {
            $users = \App\Models\User::orderBy('name')->get();
        }

        // CEO users only for Authorized Signature
        $ceoUsers = \App\Models\User::whereHas('roles', function($q) {
            $q->where('slug', 'ceo')->orWhere('name', 'ceo')->orWhere('name', 'like', '%CEO%');
        })->orderBy('name')->get();

        if ($ceoUsers->isEmpty()) {
            $ceoUsers = \App\Models\User::where('name', 'like', '%Barry%')->get();
        }
        if ($ceoUsers->isEmpty()) {
            $ceoUsers = $users;
        }

        $poNo = $this->generatePoNo();

        return view('erp.purchase_orders.create', compact('requestForm', 'suppliers', 'warehouses', 'paymentTerms', 'users', 'ceoUsers', 'poNo', 'defaultInvoiceTo', 'defaultAttentionTo'));
    }

    public function store(Request $request)
    {
        abort_unless(
            auth()->user()->hasPermission('purchase_orders.create'),
            403,
            'Hanya divisi Procurement atau Super Admin yang dapat membuat Purchase Order (PO).'
        );

        $data = $request->validate([
            'request_form_id' => 'required|exists:request_forms,id',
            'erp_warehouse_id' => 'nullable|exists:erp_warehouses,id',
            'supplier_id' => 'required',
            'destination' => 'nullable|string',
            'contact_person' => 'nullable|string',
            'address' => 'nullable|string',
            'bank_account' => 'nullable|string',
            'date' => 'required|date',
            'eta' => 'nullable|date',
            'payment_method' => 'nullable|string',
            'description' => 'nullable|string',
            'attachments' => 'nullable|array',
            'attachments.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            
            // Print related
            'project' => 'nullable|string',
            'invoice_to' => 'nullable|string',
            'attention_to' => 'nullable|string',
            'transfer_to' => 'nullable|string',
            'other_instructions' => 'nullable|string',
            'payment_terms' => 'nullable|string',
            'signature' => 'nullable|string',
            
            // Items
            'items' => 'required|array',
            'items.*.request_form_item_id' => 'required|exists:request_form_items,id',
            'items.*.qty' => 'required|numeric|min:0',
            'items.*.unit_cost' => 'required|numeric|min:0',
            'items.*.tax_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.tax' => 'nullable|numeric|min:0',
            'items.*.remarks' => 'nullable|string',
        ]);

        $rf = RequestForm::findOrFail($data['request_form_id']);
        if ($rf->status !== 'Approved') {
            return redirect()->back()->with('error', 'PO hanya bisa dibuat dari Request Form yang Approved (RF ini sedang berstatus '.$rf->status.').')->withInput();
        }
        $lines = \App\Services\PurchaseOrderLines::normalise($data['items']);
        if (!$lines) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'PO harus punya minimal satu barang dengan qty lebih dari 0.']);
        }

        // Tolak item RF yang sudah ada di PO lain yang masih aktif (belum Cancelled)
        $requestedItemIds = collect($data['items'])->where('qty', '>', 0)->pluck('request_form_item_id')->unique();
        $alreadyOrdered = \App\Models\Erp\RequestFormItem::whereIn('id', $requestedItemIds)
            ->whereHas('purchaseOrderItems', function ($q) {
                $q->whereHas('purchaseOrder', fn ($po) => $po->where('status', '!=', 'Cancelled'));
            })
            ->exists();
        if ($alreadyOrdered) {
            return redirect()->back()->with('error', 'Sebagian barang sudah dibuatkan PO lain yang masih aktif. Silakan muat ulang halaman dan pilih barang yang belum di-PO.')->withInput();
        }
        $this->checkLinesOnPr($data['items']);

        DB::beginTransaction();
        try {
            $po = new ErpPurchaseOrder();
            $po->po_no = $this->generatePoNo();
            $po->request_form_id = $rf->id;
            $warehouse = ErpWarehouse::find($data['erp_warehouse_id'] ?? null);
            $po->erp_warehouse_id = $data['erp_warehouse_id'] ?? null;
            $po->supplier_id = $data['supplier_id'];
            $po->destination = $warehouse ? $warehouse->name : null;
            $po->contact_person = $data['contact_person'];
            $po->address = $data['address'];
            $po->bank_account = $data['bank_account'];
            $po->date = $data['date'];
            $po->eta = $data['eta'];
            $po->payment_method = $data['payment_method'];
            $po->description = $data['description'];
            
            // Jenis biaya ikut RF (satu jenis per RF)
            $po->expense_type_id = $rf->expense_type_id;

            // Print related
            $po->project = $data['project'] ?? $rf->project_code;
            $po->invoice_to = $data['invoice_to'];
            $po->attention_to = $data['attention_to'];
            $po->transfer_to = $data['transfer_to'];
            $po->other_instructions = $data['other_instructions'];
            $po->payment_terms = $data['payment_terms'];
            $po->signature = $data['signature'];

            $po->status = 'Draft';
            $po->owner_id = auth()->id();
            $po->save();

            $totalAmount = 0;
            $totalTax = 0;

            foreach ($lines as $line) {
                $po->items()->create(collect($line)->except('index')->all());
                \App\Models\Erp\RequestFormItem::where('id', $line['request_form_item_id'])->update(['status' => 'Ordered']);
                $totalAmount += $line['qty'] * $line['unit_cost'];
                $totalTax += $line['tax'];
            }

            $po->total_po_amount = $totalAmount;
            $po->tax = $totalTax;
            $po->total_po_amount_with_tax = $totalAmount + $totalTax;
            $po->balance_amount = $totalAmount + $totalTax;
            $po->save();

            // Save attachments
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $file->store('erp/attachments', 'public');
                    $po->notesAttachments()->create([
                        'type' => 'attachment',
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'user_id' => auth()->id(),
                    ]);
                }
            }

            DB::commit();

            \App\Helpers\NotificationHelper::pushLive('purchase_order', $po->id, $po->status);

            return redirect()->route('erp.purchase-orders.show', $po)->with('success', 'PO Request created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to create PO Request: ' . $e->getMessage())->withInput();
        }
    }

    public function edit(ErpPurchaseOrder $purchaseOrder)
    {
        abort_unless(
            auth()->user()->hasPermission('purchase_orders.update'),
            403,
            'Hanya divisi Procurement atau Super Admin yang dapat mengedit Purchase Order.'
        );

        if (!in_array($purchaseOrder->status, self::EDITABLE, true)) {
            return redirect()->route('erp.purchase-orders.show', $purchaseOrder)->with('error', "PO berstatus {$purchaseOrder->status} tidak dapat diedit.");
        }

        $purchaseOrder->load(['requestForm.items.erpProduct.uom', 'items.requestFormItem.erpProduct.uom', 'notesAttachments.user']);
        $requestForm = $purchaseOrder->requestForm;

        // Lines of the same RF that can be added back: on the PR (when the RF has one), not on this or another active PO.
        $hasPr = $requestForm?->activePurchaseRequests()->exists();
        $addableItems = $requestForm
            ? $requestForm->items()
                ->whereNotIn('id', $purchaseOrder->items->pluck('request_form_item_id'))
                ->whereDoesntHave('purchaseOrderItems', fn ($q) => $q->whereHas('purchaseOrder', fn ($po) => $po->where('status', '!=', 'Cancelled')))
                ->when($hasPr, fn ($q) => $q->whereHas('purchaseRequestItems', fn ($p) => $p->whereHas('purchaseRequest', fn ($pr) => $pr->active())))
                ->with('erpProduct.uom')->get()
            : collect();
        
        $suppliers = ErpSupplier::with(['paymentTerm', 'contacts'])->get();
        $warehouses = ErpWarehouse::where('is_active', true)->get();
        $paymentTerms = \App\Models\Erp\ErpPaymentTerm::where('is_active', true)->get();

        $projectId = session('project_id') ?? session('current_project');
        $activeProject = $projectId ? \App\Models\Project::find($projectId) : \App\Models\Project::where('is_active', true)->first();
        // The PO is billed to the PT of the project it is made in
        $defaultInvoiceTo = $activeProject?->letterheadName() ?? '';
        $defaultAttentionTo = $defaultInvoiceTo !== '' ? 'Finance ' . $defaultInvoiceTo : '';

        $usersQuery = \App\Models\User::orderBy('name');
        if ($projectId) {
            $usersQuery->whereHas('projects', function ($q) use ($projectId) {
                $q->where('projects.id', $projectId);
            });
        }
        $users = $usersQuery->get();
        if ($users->isEmpty()) {
            $users = \App\Models\User::orderBy('name')->get();
        }

        // CEO users only for Authorized Signature
        $ceoUsers = \App\Models\User::whereHas('roles', function($q) {
            $q->where('slug', 'ceo')->orWhere('name', 'ceo')->orWhere('name', 'like', '%CEO%');
        })->orderBy('name')->get();

        if ($ceoUsers->isEmpty()) {
            $ceoUsers = \App\Models\User::where('name', 'like', '%Barry%')->get();
        }
        if ($ceoUsers->isEmpty()) {
            $ceoUsers = $users;
        }

        return view('erp.purchase_orders.edit', compact('purchaseOrder', 'requestForm', 'addableItems', 'suppliers', 'warehouses', 'paymentTerms', 'users', 'ceoUsers', 'defaultInvoiceTo', 'defaultAttentionTo'));
    }

    /** Statuses in which a PO can still be edited. */
    private const EDITABLE = ['Draft', 'Rejected', 'Submitted', 'Approved', 'Completed'];

    /** Header fields compared for the revision log. */
    private const HEADER_FIELDS = [
        'supplier_id', 'erp_warehouse_id', 'contact_person', 'address', 'bank_account', 'date', 'eta',
        'payment_method', 'description', 'project', 'invoice_to', 'attention_to', 'transfer_to',
        'payment_terms', 'other_instructions',
    ];

    public function update(Request $request, ErpPurchaseOrder $purchaseOrder)
    {
        abort_unless(
            auth()->user()->hasPermission('purchase_orders.update'),
            403,
            'Hanya divisi Procurement atau Super Admin yang dapat mengedit Purchase Order.'
        );

        if (!in_array($purchaseOrder->status, self::EDITABLE, true)) {
            return redirect()->route('erp.purchase-orders.show', $purchaseOrder)->with('error', "PO berstatus {$purchaseOrder->status} tidak dapat diedit.");
        }

        $data = $request->validate([
            'supplier_id' => 'required',
            'erp_warehouse_id' => 'nullable|exists:erp_warehouses,id',
            'contact_person' => 'nullable|string',
            'address' => 'nullable|string',
            'bank_account' => 'nullable|string',
            'date' => 'required|date',
            'eta' => 'nullable|date',
            'payment_method' => 'nullable|string',
            'description' => 'nullable|string',
            'attachments' => 'nullable|array',
            'attachments.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',

            // Print Related
            'project' => 'nullable|string',
            'invoice_to' => 'nullable|string',
            'attention_to' => 'nullable|string',
            'transfer_to' => 'nullable|string',
            'payment_terms' => 'nullable|string',
            'other_instructions' => 'nullable|string',

            // Items
            'items' => 'required|array',
            'items.*.request_form_item_id' => 'required|exists:request_form_items,id',
            'items.*.qty' => 'required|numeric|min:0',
            'items.*.unit_cost' => 'required|numeric|min:0',
            'items.*.tax_percent' => 'nullable|numeric|min:0|max:100',
            'items.*.tax' => 'nullable|numeric|min:0',
            'items.*.remarks' => 'nullable|string',
        ]);

        $lines = \App\Services\PurchaseOrderLines::normalise($data['items']);
        if (!$lines) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'PO harus punya minimal satu barang dengan qty lebih dari 0.']);
        }

        // Lines come from this PO's own RF, and a line already on another active (not Cancelled) PO cannot be ordered twice.
        $orderedIds = collect($lines)->pluck('request_form_item_id')->unique();
        $foreign = \App\Models\Erp\RequestFormItem::whereIn('id', $orderedIds)->where('request_form_id', '!=', $purchaseOrder->request_form_id)->exists();
        $onAnotherPo = \App\Models\Erp\RequestFormItem::whereIn('id', $orderedIds)
            ->whereHas('purchaseOrderItems', fn ($q) => $q->where('purchase_order_id', '!=', $purchaseOrder->id)
                ->whereHas('purchaseOrder', fn ($po) => $po->where('status', '!=', 'Cancelled')))
            ->exists();
        if ($foreign || $onAnotherPo) {
            return redirect()->back()->with('error', 'Sebagian barang bukan dari RF PO ini atau sudah ada di PO lain yang masih aktif.')->withInput();
        }

        $warehouse = ErpWarehouse::find($data['erp_warehouse_id'] ?? null);
        $header = [
            'supplier_id' => $data['supplier_id'],
            'erp_warehouse_id' => $data['erp_warehouse_id'] ?? null,
            'destination' => $warehouse ? $warehouse->name : null,
            'contact_person' => $data['contact_person'] ?? null,
            'address' => $data['address'] ?? null,
            'bank_account' => $data['bank_account'] ?? null,
            'date' => $data['date'],
            'eta' => $data['eta'] ?? null,
            'payment_method' => $data['payment_method'] ?? null,
            'description' => $data['description'] ?? null,
            'project' => $data['project'] ?? null,
            'invoice_to' => $data['invoice_to'] ?? null,
            'attention_to' => $data['attention_to'] ?? null,
            'transfer_to' => $data['transfer_to'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? null,
            'other_instructions' => $data['other_instructions'] ?? null,
        ];

        try {
            $message = DB::transaction(function () use ($request, $purchaseOrder, $lines, $header, $orderedIds) {
                $po = ErpPurchaseOrder::where('id', $purchaseOrder->id)->lockForUpdate()->firstOrFail();
                if (!in_array($po->status, self::EDITABLE, true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => "PO berstatus {$po->status} tidak dapat diedit."]);
                }
                $statusBefore = $po->status;
                $totalBefore = (float) $po->total_po_amount_with_tax;
                $afterSubmit = !in_array($statusBefore, ['Draft', 'Rejected'], true);

                \App\Services\PurchaseOrderLines::checkAgainstReceipts($po, $lines);
                if ($afterSubmit && (string) $po->supplier_id !== (string) $header['supplier_id'] && \App\Services\PurchaseOrderPayments::hasActivity($po)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['supplier_id' => 'Supplier tidak bisa diganti karena PO ini sudah punya penerimaan barang (GR) atau termin pembayaran yang diproses.']);
                }

                $headerBefore = $po->only(self::HEADER_FIELDS);
                $previousIds = $po->items()->pluck('request_form_item_id')->map(fn ($id) => (int) $id);
                $po->update($header);
                $diff = \App\Services\PurchaseOrderLines::save($po, $lines);

                // RF lines now on this PO are Ordered; lines taken off it can be ordered again
                \App\Models\Erp\RequestFormItem::whereIn('id', $orderedIds)->update(['status' => 'Ordered']);
                \App\Models\Erp\RequestFormItem::whereIn('id', $previousIds->diff($orderedIds))->update(['status' => 'Requested']);

                if ($request->hasFile('attachments')) {
                    foreach ($request->file('attachments') as $file) {
                        $path = $file->store('erp/attachments', 'public');
                        $po->notesAttachments()->create([
                            'type' => 'attachment',
                            'file_path' => $path,
                            'file_name' => $file->getClientOriginalName(),
                            'user_id' => auth()->id(),
                        ]);
                    }
                }

                $po->refresh();
                if (!$afterSubmit) {
                    // Never submitted (or rejected): back to Draft, verification starts again.
                    $po->update([
                        'status' => 'Draft',
                        'balance_amount' => $po->total_po_amount_with_tax,
                        'rejected_date' => null,
                        'approved_date' => null,
                        'submitted_date' => null,
                        'verified_by_id' => null,
                        'verification_timestamp' => null,
                    ]);

                    return 'PO Request updated successfully.';
                }

                return $this->reviseSubmittedPo($po, $statusBefore, $totalBefore, $headerBefore, $diff);
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to update PO Request: ' . $e->getMessage())->withInput();
        }

        \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->fresh()->status);

        return redirect()->route('erp.purchase-orders.show', $purchaseOrder)->with('success', $message);
    }

    /**
     * An edit of a PO that already went to approval (Submitted / Approved / Completed).
     * The total is compared with the total being approved (Submitted) or last approved:
     * - not higher: the PO keeps its status and approvals; budget and payment follow the new numbers;
     * - higher: a new approval round starts from level 1, earlier rounds stay as history.
     * Every such edit is logged as a revision (Rev 1, Rev 2, ...).
     */
    private function reviseSubmittedPo(ErpPurchaseOrder $po, string $statusBefore, float $totalBefore, array $headerBefore, array $diff): string
    {
        $totalAfter = (float) $po->total_po_amount_with_tax;
        $basis = $statusBefore === 'Submitted'
            ? (float) ($po->submitted_total ?? $totalBefore)
            : (float) ($po->approved_total ?? $totalBefore);
        $needsReapproval = $totalAfter > $basis + 0.5;

        $headerChanges = [];
        foreach (self::HEADER_FIELDS as $field) {
            $old = $headerBefore[$field] instanceof \DateTimeInterface ? $headerBefore[$field]->format('Y-m-d') : $headerBefore[$field];
            $new = $po->{$field} instanceof \DateTimeInterface ? $po->{$field}->format('Y-m-d') : $po->{$field};
            if ((string) $old !== (string) $new) {
                $headerChanges[$field] = ['before' => $old, 'after' => $new];
            }
        }
        if (!$diff['added'] && !$diff['removed'] && !$diff['changed'] && !$headerChanges) {
            return 'Tidak ada perubahan pada PO.';
        }

        // Budget follows the new lines (a project PO books its Plan Details); short budget = the edit is refused.
        // A PO that never held a Plan Detail (approved before budget checks, or lines without WID) is revised
        // without a budget check, as it was approved.
        $plan = \App\Services\PurchaseOrderBudget::plan($po, true);
        $heldBudget = $po->items()->whereNotNull('budget_plan_detail_id')->exists();
        if ($plan['errors'] && !$heldBudget) {
            $plan = ['applies' => false, 'errors' => [], 'details' => [], 'groups' => []];
        }
        if ($budgetError = \App\Services\PurchaseOrderBudget::submitError($plan)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => $budgetError]);
        }

        $revisionNo = (int) $po->revision_no + 1;
        $money = fn (float $v) => 'Rp ' . number_format($v, 0, ',', '.');

        if ($needsReapproval) {
            $this->startApprovalRound($po, "Revisi Rev {$revisionNo}: total PO naik dari {$money($basis)} ke {$money($totalAfter)}, approval ulang dari level 1.");
            $po->refresh();
            \App\Services\PurchaseOrderBudget::book($po, $plan);
            $message = "PO direvisi (Rev {$revisionNo}). Total naik dari {$money($basis)} ke {$money($totalAfter)}, jadi PO diajukan ulang untuk approval dari level 1. Approval sebelumnya tetap tersimpan di riwayat.";
        } else {
            \App\Services\PurchaseOrderBudget::book($po, $plan);
            if ($statusBefore !== 'Submitted') {
                \App\Services\PurchaseOrderPayments::sync($po, "Rev {$revisionNo}");
                \App\Models\Erp\ErpProduct::syncProductsFromPo($po);
                $po->update(['status' => 'Approved']);
                $po->markCompletedIfDone();
            }
            $message = "PO direvisi (Rev {$revisionNo}) tanpa approval ulang karena total tidak melebihi {$money($basis)}.";
        }

        $po->update(['revision_no' => $revisionNo]);
        \App\Models\Erp\ErpPurchaseOrderRevision::create([
            'purchase_order_id' => $po->id,
            'revision_no' => $revisionNo,
            'user_id' => auth()->id(),
            'status_before' => $statusBefore,
            'status_after' => $po->fresh()->status,
            'total_before' => $totalBefore,
            'total_after' => $totalAfter,
            'basis_total' => $basis,
            'needs_reapproval' => $needsReapproval,
            'changes' => ['header' => $headerChanges] + $diff,
        ]);

        return $message;
    }

    /**
     * Start a new approval round from level 1: earlier rounds stay as history, steps still open
     * are cancelled. The PO becomes Submitted and remembers the total it was submitted with.
     */
    private function startApprovalRound(ErpPurchaseOrder $purchaseOrder, string $comment): void
    {
        $round = $purchaseOrder->latestApprovalRound() + 1;

        $purchaseOrder->approvals()
            ->whereIn('status', ['Pending', 'Waiting'])
            ->update(['status' => 'Cancelled']);

        // History row "Submitted" (level 0)
        \App\Models\Erp\ErpApproval::create([
            'purchase_order_id' => $purchaseOrder->id,
            'level' => 0,
            'round' => $round,
            'submitted_by_id' => auth()->id(),
            'status' => 'Approved',
            'comments' => $comment,
            'assigned_to_user_id' => auth()->id(),
            'actual_approver_id' => auth()->id(),
            'approved_at' => now(),
        ]);

        $totalCost = $purchaseOrder->total_po_amount_with_tax;
        $isProject = $purchaseOrder->requestForm && $purchaseOrder->requestForm->record_type === 'project' ? 1 : 0;

        $configs = \App\Models\Erp\ErpApprovalConfig::where('record_type', 'purchase_order')
            ->where(function($q) use ($isProject) {
                $q->whereNull('is_project')->orWhere('is_project', $isProject);
            })
            ->where(function($q) use ($totalCost) {
                $q->whereNull('min_amount')->orWhere('min_amount', '<=', $totalCost);
            })
            ->where(function($q) use ($totalCost) {
                $q->whereNull('max_amount')->orWhere('max_amount', '>=', $totalCost);
            })
            ->orderBy('level')
            ->get();
        $configs = \App\Services\ApprovalAssignee::apply($configs, $purchaseOrder);

        $setPending = false;
        foreach ($configs as $config) {
            \App\Models\Erp\ErpApproval::create([
                'purchase_order_id' => $purchaseOrder->id,
                'level' => $config->level,
                'round' => $round,
                'submitted_by_id' => auth()->id(),
                'assigned_to_role_id' => $config->role_id,
                'assigned_to_user_id' => $config->user_id,
                'status' => !$setPending ? 'Pending' : 'Waiting',
            ]);
            $setPending = true;
        }

        $purchaseOrder->update([
            'status' => 'Submitted',
            'submitted_date' => now(),
            'rejected_date' => null,
            'submitted_total' => $totalCost,
        ]);
    }

    public function show(ErpPurchaseOrder $purchaseOrder)
    {
        abort_unless($this->canViewPo($purchaseOrder), 403);

        $purchaseOrder->load([
            'requestForm', 
            'supplier', 
            'warehouse',
            'owner', 
            'items.requestFormItem.erpProduct.brand',
            'items.requestFormItem.erpProduct.productModel',
            'items.requestFormItem.erpProduct.uom',
            'approvals.assignedUser',
            'approvals.actualApprover',
            'approvals.assignedRole',
            'goodsReceipts.owner',
            'notesAttachments.user'
        ]);

        $budget = \App\Services\PurchaseOrderBudget::summary($purchaseOrder);

        return view('erp.purchase_orders.show', compact('purchaseOrder', 'budget'));
    }

    public function destroyAttachment(\App\Models\Erp\ErpNoteAttachment $attachment)
    {
        abort_unless(
            auth()->user()->hasPermission('purchase_orders.update'),
            403,
            'Unauthorized'
        );

        if ($attachment->file_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($attachment->file_path);
        }

        $attachment->delete();

        return redirect()->back()->with('success', 'Attachment deleted successfully.');
    }

    public function print(ErpPurchaseOrder $purchaseOrder)
    {
        abort_unless($this->canViewPo($purchaseOrder, 'purchase_orders.print'), 403);

        $purchaseOrder->load([
            'supplier', 
            'warehouse',
            'items.requestFormItem.erpProduct.uom',
            'approvals.assignedUser',
            'approvals.actualApprover'
        ]);

        return view('erp.purchase_orders.print', compact('purchaseOrder'));
    }

    public function submit(ErpPurchaseOrder $purchaseOrder)
    {
        abort_unless(
            auth()->user()->hasPermission('purchase_orders.submit') || (int) $purchaseOrder->owner_id === (int) auth()->id(),
            403
        );

        return DB::transaction(function () use ($purchaseOrder) {
            // Lock the row so two concurrent submits can't both pass the checks below.
            $purchaseOrder = ErpPurchaseOrder::where('id', $purchaseOrder->id)->lockForUpdate()->firstOrFail();

            // A rejected PO goes back to its owner and can be submitted again (new round).
            if (!in_array($purchaseOrder->status, ['Draft', 'Rejected'], true)) {
                return redirect()->back()->with('error', 'Only Draft or Rejected PO Requests can be submitted for approval.');
            }

            $poVerifConfig = \App\Models\Erp\ErpApprovalConfig::where('record_type', 'po_verification')->first();
            if ($poVerifConfig && !$purchaseOrder->verified_by_id) {
                $verifierName = $poVerifConfig->user?->name ?? 'Verifikator PO';
                return redirect()->back()->with('error', "PO harus diverifikasi oleh {$verifierName} atau Superadmin terlebih dahulu sebelum di-submit.");
            }

            // PO Project memesan (booking) Budget Plan Detail sejak di-submit; kalau sisa tidak cukup, ditolak.
            $budget = \App\Services\PurchaseOrderBudget::plan($purchaseOrder, true);
            if ($budgetError = \App\Services\PurchaseOrderBudget::submitError($budget)) {
                return redirect()->back()->with('error', $budgetError);
            }

            // Setiap submit membuat putaran (round) approval baru dari level 1.
            // Riwayat putaran sebelumnya (termasuk yang ditolak) tetap disimpan.
            $this->startApprovalRound($purchaseOrder, 'PO Submitted for approval');
            \App\Services\PurchaseOrderBudget::book($purchaseOrder, $budget);

            \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

            if ($purchaseOrder->owner_id && $purchaseOrder->owner_id !== auth()->id()) {
                \App\Helpers\NotificationHelper::send(
                    $purchaseOrder->owner_id,
                    'po_submitted',
                    'PO Diajukan untuk Approval',
                    "PO {$purchaseOrder->po_no} ({$purchaseOrder->supplier?->name}) telah diajukan ke proses persetujuan oleh " . auth()->user()->name . ".",
                    route('erp.purchase-orders.show', $purchaseOrder),
                    'purchase_order',
                    $purchaseOrder->id
                );
            }

            return redirect()->back()->with('success', 'PO submitted for approval.');
        });
    }

    public function approve(ErpPurchaseOrder $purchaseOrder, Request $request)
    {
        $user = auth()->user();
        $isSuperadmin = $user->hasRole('superadmin');

        DB::beginTransaction();
        try {
            // Lock the PO row for the duration of the approval so a double-click / double
            // request can't process the same step twice before either commits.
            $purchaseOrder = ErpPurchaseOrder::where('id', $purchaseOrder->id)->lockForUpdate()->firstOrFail();

            // Hanya PO yang sedang menunggu approval (Submitted) yang boleh disetujui.
            if ($purchaseOrder->status !== 'Submitted') {
                DB::rollBack();
                return redirect()->back()->with('error', 'Hanya PO berstatus Submitted (menunggu approval) yang dapat disetujui.');
            }

            // Check if there are dynamic approvals (latest round only)
            $activeApproval = $purchaseOrder->currentApprovals()->where('status', 'Pending')->lockForUpdate()->first();

            if ($activeApproval) {
                $isDesignatedApprover = false;
                if ($activeApproval->assigned_to_user_id) {
                    $isDesignatedApprover = ($user->id == $activeApproval->assigned_to_user_id);
                } elseif ($activeApproval->assigned_to_role_id) {
                    $isDesignatedApprover = DB::connection('master')
                        ->table('role_user')
                        ->where('user_id', $user->id)
                        ->where('role_id', $activeApproval->assigned_to_role_id)
                        ->exists();
                }

                if (!$isSuperadmin && !$isDesignatedApprover) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menyetujui tahap ini.');
                }

                // Segregation of duties: PO owner cannot approve their own PO.
                if (!$isSuperadmin && $purchaseOrder->owner_id && $purchaseOrder->owner_id == $user->id) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Anda tidak dapat menyetujui PO yang Anda ajukan sendiri.');
                }

                $activeApproval->update([
                    'status' => 'Approved',
                    'comments' => $request->input('comments'),
                    'actual_approver_id' => $user->id,
                    'approved_at' => now(),
                    'is_override' => $isSuperadmin && !$isDesignatedApprover,
                ]);

                $nextApproval = $purchaseOrder->currentApprovals()->where('status', 'Waiting')->orderBy('level')->lockForUpdate()->first();
                if ($nextApproval) {
                    $nextApproval->update(['status' => 'Pending']);
                    \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);
                } else {
                    if ($budgetError = \App\Services\PurchaseOrderBudget::approveError($purchaseOrder)) {
                        DB::rollBack();
                        return redirect()->back()->with('error', $budgetError);
                    }
                    $purchaseOrder->update([
                        'status' => 'Approved',
                        'approved_date' => now(),
                        'approved_total' => $purchaseOrder->total_po_amount_with_tax,
                    ]);
                    \App\Services\PurchaseOrderBudget::recalculate($purchaseOrder);
                    $this->paymentAdvicesAfterApproval($purchaseOrder);
                    \App\Models\Erp\ErpProduct::syncProductsFromPo($purchaseOrder);

                    \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

                    if ($purchaseOrder->owner_id && $purchaseOrder->owner_id !== $user->id) {
                        \App\Helpers\NotificationHelper::send(
                            $purchaseOrder->owner_id,
                            'po_approved',
                            'PO Disetujui (Approved)',
                            "PO {$purchaseOrder->po_no} ({$purchaseOrder->supplier?->name}) telah disetujui sepenuhnya.",
                            route('erp.purchase-orders.show', $purchaseOrder),
                            'purchase_order',
                            $purchaseOrder->id
                        );
                    }
                }

                DB::commit();
                return redirect()->back()->with('success', 'Approval PO berhasil disetujui.');
            }

            // FALLBACK RULES (If no dynamic approval configs were set up)
            $totalCost = $purchaseOrder->total_po_amount_with_tax;

            if ($totalCost <= 1000000) {
                // Must be procurement or superadmin
                if (!$user->hasRole('procurement') && !$isSuperadmin) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Only Procurement Manager (Febri Saputra) can approve POs <= 1,000,000 IDR.');
                }
            } else {
                // Must be ceo or superadmin
                if (!$user->hasRole('ceo') && !$isSuperadmin) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Only CEO (Barry Japadermawan) can approve POs > 1,000,000 IDR.');
                }
            }

            if (!$isSuperadmin && $purchaseOrder->owner_id && $purchaseOrder->owner_id == $user->id) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Anda tidak dapat menyetujui PO yang Anda ajukan sendiri.');
            }

            if ($budgetError = \App\Services\PurchaseOrderBudget::approveError($purchaseOrder)) {
                DB::rollBack();
                return redirect()->back()->with('error', $budgetError);
            }
            $purchaseOrder->update([
                'status' => 'Approved',
                'approved_date' => now(),
                'approved_total' => $purchaseOrder->total_po_amount_with_tax,
            ]);
            \App\Services\PurchaseOrderBudget::recalculate($purchaseOrder);
            $this->paymentAdvicesAfterApproval($purchaseOrder);
            \App\Models\Erp\ErpProduct::syncProductsFromPo($purchaseOrder);

            \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

            if ($purchaseOrder->owner_id && $purchaseOrder->owner_id !== $user->id) {
                \App\Helpers\NotificationHelper::send(
                    $purchaseOrder->owner_id,
                    'po_approved',
                    'PO Disetujui (Approved)',
                    "PO {$purchaseOrder->po_no} ({$purchaseOrder->supplier?->name}) telah disetujui sepenuhnya.",
                    route('erp.purchase-orders.show', $purchaseOrder),
                    'purchase_order',
                    $purchaseOrder->id
                );
            }

            DB::commit();
            return redirect()->back()->with('success', 'PO approved successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menyetujui PO: ' . $e->getMessage());
        }
    }

    /**
     * First approval creates the Payment Advice and its termins; a revision approved later
     * re-spreads the new total over the termins that are not paid yet.
     */
    private function paymentAdvicesAfterApproval(ErpPurchaseOrder $po): void
    {
        if ($po->paymentAdvices()->exists()) {
            \App\Services\PurchaseOrderPayments::sync($po, 'Rev '.(int) $po->revision_no);
            $po->refresh()->markCompletedIfDone();

            return;
        }
        $this->generatePaymentAdvices($po);
    }

    private function generatePaymentAdvices(ErpPurchaseOrder $po)
    {
        if ($po->paymentAdvices()->count() > 0) return;

        $termDef = \App\Models\Erp\ErpPaymentTerm::where('name', $po->payment_terms)->first();
        $schedule = $termDef ? $termDef->term_schedule : [['name' => '100% Payment', 'percentage' => 100]];
        if (empty($schedule)) {
            $schedule = [['name' => '100% Payment', 'percentage' => 100]];
        }

        // Create Header PA (100% of PO amount)
        $amount = $po->total_po_amount_with_tax;
        $pa = new \App\Models\Erp\ErpPaymentAdvice();
        $pa->supplier_invoice_no = 'PA-' . date('Y-m-d') . '-' . mt_rand(10000, 99999);
        $pa->erp_purchase_order_id = $po->id;
        $pa->supplier_id = $po->supplier_id;
        $pa->invoice_no = '-';
        $pa->contact_person = $po->contact_person;
        $days = 30;
        if ($po->payment_terms && preg_match('/(\d+)\s*(days|hari)/i', $po->payment_terms, $m)) {
            $days = (int) $m[1];
        }
        $pa->due_date = $po->date ? \Carbon\Carbon::parse($po->date)->addDays($days) : now()->addDays($days);
        $pa->total_invoice_amount = $amount;
        $pa->total_invoice_amount_with_tax = $amount;
        $pa->outstanding = $amount;
        $pa->status = 'Draft';
        $pa->approval_status = 'Draft';
        $pa->payment_closed = false;
        $pa->owner_id = $po->owner_id;
        $pa->save();

        // Generate Termin Details
        foreach ($schedule as $idx => $sch) {
            $percentage = $sch['percentage'] ?? 100;
            $name = $sch['name'] ?? 'Payment';
            $terminAmount = ($amount * $percentage) / 100;

            $pad = new \App\Models\Erp\ErpPaymentAdviceDetail();
            $pad->supplier_detail_no = 'SID-' . date('Y-m-d') . '-' . mt_rand(10000, 99999);
            $pad->erp_payment_advice_id = $pa->id;
            $pad->erp_purchase_order_id = $po->id;
            $pad->erp_goods_receipt_id = null; // Can be linked later
            $pad->created_date_sid = now();
            $pad->payment_amount = $terminAmount;
            $pad->payment_amount_with_tax = $terminAmount;
            $pad->payment_method = 'Bank Transfer'; // Default
            $pad->payment_type = $name . ' (' . $percentage . '%)';
            $pad->remark = 'Auto-generated termin schedule';
            $pad->days_invoice_overdue = '< 30';
            $pad->days_overdue = 1;
            $pad->approval_status = 'Draft';
            $pad->save();
        }
        
        // No need to recalculate totals since they are Draft details, outstanding remains total amount
    }

    public function reject(ErpPurchaseOrder $purchaseOrder, Request $request)
    {
        $user = auth()->user();
        $isSuperadmin = $user->hasRole('superadmin');

        $request->validate([
            'comments' => 'required|string',
        ]);

        DB::beginTransaction();
        try {
            $purchaseOrder = ErpPurchaseOrder::where('id', $purchaseOrder->id)->lockForUpdate()->firstOrFail();

            // Hanya PO yang sedang menunggu approval (Submitted) yang boleh ditolak.
            if ($purchaseOrder->status !== 'Submitted') {
                DB::rollBack();
                return redirect()->back()->with('error', 'Hanya PO berstatus Submitted (menunggu approval) yang dapat ditolak.');
            }

            // Check if there are dynamic approvals (latest round only)
            $activeApproval = $purchaseOrder->currentApprovals()->where('status', 'Pending')->lockForUpdate()->first();

            if ($activeApproval) {
                $isAuthorized = false;
                if ($isSuperadmin) {
                    $isAuthorized = true;
                } elseif ($activeApproval->assigned_to_user_id) {
                    if ($user->id == $activeApproval->assigned_to_user_id) {
                        $isAuthorized = true;
                    }
                } elseif ($activeApproval->assigned_to_role_id) {
                    $hasRole = DB::connection('master')
                        ->table('role_user')
                        ->where('user_id', $user->id)
                        ->where('role_id', $activeApproval->assigned_to_role_id)
                        ->exists();
                    if ($hasRole) {
                        $isAuthorized = true;
                    }
                }

                if (!$isAuthorized) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menolak tahap ini.');
                }

                $activeApproval->update([
                    'status' => 'Rejected',
                    'comments' => $request->input('comments'),
                    'actual_approver_id' => $user->id,
                    'approved_at' => now(),
                ]);

                // Cancel subsequent steps
                $purchaseOrder->approvals()->where('round', $activeApproval->round)->where('status', 'Waiting')->update(['status' => 'Cancelled']);

                $purchaseOrder->update([
                    'status' => 'Rejected',
                    'rejected_date' => now(),
                    'verified_by_id' => null,
                    'verification_timestamp' => null,
                ]);
                \App\Services\PurchaseOrderBudget::recalculate($purchaseOrder);

                \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

                if ($purchaseOrder->owner_id && $purchaseOrder->owner_id !== $user->id) {
                    \App\Helpers\NotificationHelper::send(
                        $purchaseOrder->owner_id,
                        'po_rejected',
                        'PO Ditolak (Rejected)',
                        "PO {$purchaseOrder->po_no} ditolak oleh {$user->name}. Alasan: {$request->input('comments')}",
                        route('erp.purchase-orders.show', $purchaseOrder),
                        'purchase_order',
                        $purchaseOrder->id
                    );
                }

                DB::commit();
                return redirect()->back()->with('success', 'PO berhasil ditolak.');
            }

            // FALLBACK RULES (If no dynamic approval configs were set up)
            $totalCost = $purchaseOrder->total_po_amount_with_tax;

            if ($totalCost <= 1000000) {
                if (!$user->hasRole('procurement') && !$isSuperadmin) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Only Procurement Manager (Febri Saputra) can reject POs <= 1,000,000 IDR.');
                }
            } else {
                if (!$user->hasRole('ceo') && !$isSuperadmin) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Only CEO (Barry Japadermawan) can reject POs > 1,000,000 IDR.');
                }
            }

            // Collect affected products before rejecting/updating
            $affectedProductIds = [];
            foreach ($purchaseOrder->items as $item) {
                $p = $item->requestFormItem?->erpProduct
                    ?: \App\Models\Erp\ErpProduct::where('product_code', $item->requestFormItem?->product_id_text)
                        ->orWhere('name', $item->requestFormItem?->product_name)
                        ->first();
                if ($p) $affectedProductIds[] = $p->id;
            }

            $purchaseOrder->update([
                'status' => 'Rejected',
                'rejected_date' => now(),
                'verified_by_id' => null,
                'verification_timestamp' => null,
                'description' => $purchaseOrder->description . "\nRejection Reason: " . $request->input('comments'),
            ]);
            \App\Services\PurchaseOrderBudget::recalculate($purchaseOrder);

            foreach (array_unique($affectedProductIds) as $pId) {
                \App\Models\Erp\ErpProduct::syncBuyingPriceFromLatestApprovedPo($pId);
            }

            \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

            if ($purchaseOrder->owner_id && $purchaseOrder->owner_id !== $user->id) {
                \App\Helpers\NotificationHelper::send(
                    $purchaseOrder->owner_id,
                    'po_rejected',
                    'PO Ditolak (Rejected)',
                    "PO {$purchaseOrder->po_no} ditolak oleh {$user->name}. Alasan: {$request->input('comments')}",
                    route('erp.purchase-orders.show', $purchaseOrder),
                    'purchase_order',
                    $purchaseOrder->id
                );
            }

            DB::commit();
            return redirect()->back()->with('success', 'PO rejected successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menolak PO: ' . $e->getMessage());
        }
    }

    public function destroy(ErpPurchaseOrder $purchaseOrder)
    {
        if (!auth()->user()->hasRole('superadmin')) {
            return redirect()->back()->with('error', 'Hanya Admin/Superadmin yang berhak menghapus PO.');
        }

        // A Draft that never went to approval has no budget cut, receipt or payment to undo.
        if ($reason = $purchaseOrder->deleteBlockReason()) {
            return redirect()->back()->with('error', $reason);
        }

        // Kembalikan status PR Item (RequestFormItem) ke 'Requested' biar bisa di-PO ulang
        $requestFormItemIds = $purchaseOrder->items()->pluck('request_form_item_id')->toArray();
        if (!empty($requestFormItemIds)) {
            \App\Models\Erp\RequestFormItem::whereIn('id', $requestFormItemIds)->update([
                'status' => 'Requested'
            ]);
        }

        $purchaseOrder->items()->delete();
        $purchaseOrder->notesAttachments()->delete();
        $purchaseOrder->delete();

        \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, 'Deleted');

        return redirect()->route('erp.procurement.dashboard')->with('success', 'PO Draft dihapus. Barang di RF dikembalikan agar dapat dipesan ulang.');
    }

    public function verify(ErpPurchaseOrder $purchaseOrder)
    {
        $user = auth()->user();
        $poVerifConfig = \App\Models\Erp\ErpApprovalConfig::where('record_type', 'po_verification')->first();
        
        $isAuthorized = false;
        if ($user->hasRole('superadmin')) {
            $isAuthorized = true;
        } elseif ($poVerifConfig) {
            if ($poVerifConfig->user_id && $user->id == $poVerifConfig->user_id) {
                $isAuthorized = true;
            } elseif ($poVerifConfig->role_id && $poVerifConfig->role && $user->hasRole($poVerifConfig->role->slug)) {
                $isAuthorized = true;
            }
        } else {
            $isAuthorized = $user->hasPermission('purchase_orders.verify');
        }

        if (!$isAuthorized) {
            $verifierName = $poVerifConfig?->user?->name ?? 'Head of Procurement / Procurement';
            return redirect()->back()->with('error', "Hanya {$verifierName} atau Superadmin yang berhak memverifikasi PO ini.");
        }

        $purchaseOrder->update([
            'verified_by_id' => $user->id,
            'verification_timestamp' => now(),
        ]);

        \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

        if ($purchaseOrder->owner_id && $purchaseOrder->owner_id !== $user->id) {
            \App\Helpers\NotificationHelper::send(
                $purchaseOrder->owner_id,
                'po_verified',
                'PO Telah Diverifikasi',
                "PO {$purchaseOrder->po_no} ({$purchaseOrder->supplier?->name}) telah diverifikasi oleh {$user->name}. Silakan ajukan untuk Approval.",
                route('erp.purchase-orders.show', $purchaseOrder),
                'purchase_order',
                $purchaseOrder->id
            );
        }

        return redirect()->back()->with('success', 'PO berhasil diverifikasi oleh ' . $user->name . '.');
    }

    public function unlock(ErpPurchaseOrder $purchaseOrder)
    {
        if (!auth()->user()->hasRole('superadmin')) {
            return redirect()->back()->with('error', 'Hanya Superadmin yang berhak meng-unlock Purchase Order.');
        }

        if ($purchaseOrder->status === 'Draft') {
            return redirect()->back()->with('error', 'Purchase Order sudah berstatus Draft.');
        }

        if ($purchaseOrder->goodsReceipts()->where('status', 'Received')->exists()) {
            return redirect()->back()->with('error', 'PO tidak dapat di-unlock karena sudah ada Goods Receipt (GR) yang telah diterima.');
        }

        if ($purchaseOrder->paymentAdvices()->where('status', 'Completed')->exists() || 
            $purchaseOrder->paymentAdvices()->whereHas('details', fn($q) => $q->whereNotNull('date_paid'))->exists()) {
            return redirect()->back()->with('error', 'PO tidak dapat di-unlock karena sudah ada Termin Pembayaran yang telah dibayar (Paid).');
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $purchaseOrder->approvals()->delete();

            foreach ($purchaseOrder->paymentAdvices as $pa) {
                $pa->details()->delete();
                $pa->delete();
            }

            $purchaseOrder->update([
                'status' => 'Draft',
                'approved_date' => null,
                'rejected_date' => null,
                'verified_by_id' => null,
                'verification_timestamp' => null,
                'gr' => false,
                'payment_closed' => false,
            ]);
            // Draft tidak memegang budget: booking / realisasinya kembali ke Plan Detail
            \App\Services\PurchaseOrderBudget::recalculate($purchaseOrder);

            \App\Models\Erp\ErpProduct::syncProductsFromPo($purchaseOrder);

            \Illuminate\Support\Facades\DB::commit();

            \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

            return redirect()->back()->with('success', 'Purchase Order berhasil di-unlock. Status kembali menjadi Draft, verifikasi & approval telah direset.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return redirect()->back()->with('error', 'Gagal meng-unlock PO: ' . $e->getMessage());
        }
    }

    /**
     * A new PO orders only lines that are on the RF's PR. The qty is free: it may be more or
     * less than the PR / RF (the project budget still has to cover it on submit).
     */
    private function checkLinesOnPr(array $items): void
    {
        $rfItems = \App\Models\Erp\RequestFormItem::whereIn('id', collect($items)->pluck('request_form_item_id'))->get()->keyBy('id');
        $errors = [];
        foreach ($items as $i => $item) {
            if ((float) $item['qty'] <= 0) {
                continue;
            }
            $rfItem = $rfItems[$item['request_form_item_id']] ?? null;
            if (!$rfItem || $rfItem->prQty() <= 0) {
                $errors["items.$i.qty"] = ($rfItem?->product_name ?? 'Barang').' belum ada di PR, jadi belum bisa di-PO.';
            }
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
    }

    private function generatePoNo()
    {
        $prefix = 'PO-' . now()->format('Y') . '-';
        $latest = ErpPurchaseOrder::where('po_no', 'like', $prefix . '%')
            ->orderBy('po_no', 'desc')
            ->first();

        if ($latest) {
            $number = intval(substr($latest->po_no, -5));
            return $prefix . str_pad($number + 1, 5, '0', STR_PAD_LEFT);
        }

        return $prefix . '00001';
    }

    public function cancel(ErpPurchaseOrder $purchaseOrder)
    {
        if (!auth()->user()->hasRole('superadmin')) {
            return redirect()->back()->with('error', 'Only Superadmin can cancel Purchase Orders.');
        }

        if ($purchaseOrder->status === 'Cancelled') {
            return redirect()->back()->with('error', 'Purchase Order is already cancelled.');
        }

        // Tidak boleh cancel bila sudah ada GR atau termin pembayaran yang sudah diproses
        if ($blockReason = $purchaseOrder->cancelBlockReason()) {
            return redirect()->back()->with('error', $blockReason);
        }

        return DB::transaction(function () use ($purchaseOrder) {
            return $this->performCancel($purchaseOrder);
        });
    }

    private function performCancel(ErpPurchaseOrder $purchaseOrder)
    {
        // Payment Advice otomatis yang belum tersentuh (hanya termin Draft) ikut di-cancel
        foreach ($purchaseOrder->paymentAdvices as $pa) {
            $pa->details()->update(['approval_status' => 'Cancelled']);
            $pa->update(['status' => 'Cancelled', 'approval_status' => 'Cancelled']);
        }

        // Collect affected products before cancelling
        $affectedProductIds = [];
        foreach ($purchaseOrder->items as $item) {
            $p = $item->requestFormItem?->erpProduct 
                ?: \App\Models\Erp\ErpProduct::where('product_code', $item->requestFormItem?->product_id_text)
                    ->orWhere('name', $item->requestFormItem?->product_name)
                    ->first();
            if ($p) $affectedProductIds[] = $p->id;
        }

        // Also cancel any pending approvals
        $purchaseOrder->approvals()->whereIn('status', ['Pending', 'Waiting'])->update(['status' => 'Cancelled']);

        // Release the request form items back to Requested so they can be re-ordered
        \App\Models\Erp\RequestFormItem::whereIn('id', $purchaseOrder->items->pluck('request_form_item_id'))->update(['status' => 'Requested']);

        $purchaseOrder->update([
            'status' => 'Cancelled',
            'rejected_date' => now(), // track cancellation timestamp
        ]);
        // Cancelled tidak memegang budget: booking / realisasinya kembali ke Plan Detail
        \App\Services\PurchaseOrderBudget::recalculate($purchaseOrder);

        foreach (array_unique($affectedProductIds) as $pId) {
            \App\Models\Erp\ErpProduct::syncBuyingPriceFromLatestApprovedPo($pId);
        }

        \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

        return redirect()->back()->with('success', 'Purchase Order has been cancelled successfully, and the budget has been refunded.');
    }
}

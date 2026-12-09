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
        if (! $requestForm->purchaseRequests()->exists()) {
            return redirect()->back()->with('error', 'Buat PR dulu: PO hanya bisa dibuat dari Request Form yang sudah punya PR.');
        }
        $activePoItem = function ($q) {
            $q->whereHas('purchaseOrder', fn ($po) => $po->where('status', '!=', 'Cancelled'));
        };
        $onPr = fn ($q) => $q->whereHas('purchaseRequest');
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
            'items.*.tax' => 'required|numeric|min:0',
            'items.*.remarks' => 'nullable|string',
        ]);

        $rf = RequestForm::findOrFail($data['request_form_id']);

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
        $this->checkQtyAgainstPr($data['items'], true);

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

            foreach ($data['items'] as $itemData) {
                if ($itemData['qty'] > 0) {
                    $itemTotal = ($itemData['qty'] * $itemData['unit_cost']) + $itemData['tax'];
                    
                    $po->items()->create([
                        'request_form_item_id' => $itemData['request_form_item_id'],
                        'qty' => $itemData['qty'],
                        'unit_cost' => $itemData['unit_cost'],
                        'tax' => $itemData['tax'],
                        'total_cost' => $itemTotal,
                        'remarks' => $itemData['remarks'],
                    ]);

                    \App\Models\Erp\RequestFormItem::where('id', $itemData['request_form_item_id'])->update([
                        'status' => 'Ordered'
                    ]);

                    $totalAmount += ($itemData['qty'] * $itemData['unit_cost']);
                    $totalTax += $itemData['tax'];
                }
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

        if ($purchaseOrder->status !== 'Draft' && $purchaseOrder->status !== 'Rejected') {
            return redirect()->route('erp.purchase-orders.show', $purchaseOrder)->with('error', 'Only Draft or Rejected PO Requests can be edited.');
        }

        $purchaseOrder->load(['requestForm.items.erpProduct.uom', 'items.requestFormItem.erpProduct.uom', 'notesAttachments.user']);
        $requestForm = $purchaseOrder->requestForm;
        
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

        return view('erp.purchase_orders.edit', compact('purchaseOrder', 'requestForm', 'suppliers', 'warehouses', 'paymentTerms', 'users', 'ceoUsers', 'defaultInvoiceTo', 'defaultAttentionTo'));
    }

    public function update(Request $request, ErpPurchaseOrder $purchaseOrder)
    {
        abort_unless(
            auth()->user()->hasPermission('purchase_orders.update'),
            403,
            'Hanya divisi Procurement atau Super Admin yang dapat mengedit Purchase Order.'
        );

        if ($purchaseOrder->status !== 'Draft' && $purchaseOrder->status !== 'Rejected') {
            return redirect()->route('erp.purchase-orders.show', $purchaseOrder)->with('error', 'Only Draft or Rejected PO Requests can be edited.');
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
            'items.*.tax' => 'required|numeric|min:0',
            'items.*.remarks' => 'nullable|string',
        ]);

        // Same rules as creating a PO: lines come from this PO's own RF, and a line that is
        // already on another active (not Cancelled) PO cannot be ordered twice.
        $orderedIds = collect($data['items'])->where('qty', '>', 0)->pluck('request_form_item_id')->map(fn ($id) => (int) $id)->unique();
        $foreign = \App\Models\Erp\RequestFormItem::whereIn('id', $orderedIds)->where('request_form_id', '!=', $purchaseOrder->request_form_id)->exists();
        $onAnotherPo = \App\Models\Erp\RequestFormItem::whereIn('id', $orderedIds)
            ->whereHas('purchaseOrderItems', fn ($q) => $q->where('purchase_order_id', '!=', $purchaseOrder->id)
                ->whereHas('purchaseOrder', fn ($po) => $po->where('status', '!=', 'Cancelled')))
            ->exists();
        if ($foreign || $onAnotherPo) {
            return redirect()->back()->with('error', 'Sebagian barang bukan dari RF PO ini atau sudah ada di PO lain yang masih aktif.')->withInput();
        }
        $this->checkQtyAgainstPr($data['items'], false);
        $previousIds = $purchaseOrder->items()->pluck('request_form_item_id')->map(fn ($id) => (int) $id);

        DB::beginTransaction();
        try {
            $warehouse = ErpWarehouse::find($data['erp_warehouse_id'] ?? null);

            $purchaseOrder->update([
                'supplier_id' => $data['supplier_id'],
                'erp_warehouse_id' => $data['erp_warehouse_id'] ?? null,
                'destination' => $warehouse ? $warehouse->name : null,
                'contact_person' => $data['contact_person'] ?? null,
                'address' => $data['address'] ?? null,
                'bank_account' => $data['bank_account'] ?? null,
                'date' => $data['date'],
                'eta' => $data['eta'] ?? null,
                'payment_method' => $data['payment_method'],
                'description' => $data['description'] ?? null,
                
                // Print Related
                'project' => $data['project'] ?? null,
                'invoice_to' => $data['invoice_to'] ?? null,
                'attention_to' => $data['attention_to'] ?? null,
                'transfer_to' => $data['transfer_to'] ?? null,
                'payment_terms' => $data['payment_terms'] ?? null,
                'other_instructions' => $data['other_instructions'] ?? null,

                // Reset status to Draft and reset verification if PO was edited/rejected
                'status' => 'Draft',
                'rejected_date' => null,
                'approved_date' => null,
                'submitted_date' => null,
                'verified_by_id' => null,
                'verification_timestamp' => null,
            ]);

            // Clear existing items and recreate
            $purchaseOrder->items()->delete();

            $totalAmount = 0;
            $totalTax = 0;

            if (!empty($data['items'])) {
                foreach ($data['items'] as $itemData) {
                    // like on create, a line with qty 0 is not ordered
                    if ($itemData['qty'] <= 0) {
                        continue;
                    }
                    $itemTotal = ($itemData['qty'] * $itemData['unit_cost']) + $itemData['tax'];

                    $purchaseOrder->items()->create([
                        'request_form_item_id' => $itemData['request_form_item_id'],
                        'qty' => $itemData['qty'],
                        'unit_cost' => $itemData['unit_cost'],
                        'tax' => $itemData['tax'],
                        'total_cost' => $itemTotal,
                        'remarks' => $itemData['remarks'] ?? null,
                    ]);

                    $totalAmount += ($itemData['qty'] * $itemData['unit_cost']);
                    $totalTax += $itemData['tax'];
                }
            }

            // RF lines now on this PO are Ordered; lines taken off it can be ordered again
            \App\Models\Erp\RequestFormItem::whereIn('id', $orderedIds)->update(['status' => 'Ordered']);
            \App\Models\Erp\RequestFormItem::whereIn('id', $previousIds->diff($orderedIds))->update(['status' => 'Requested']);

            $purchaseOrder->update([
                'total_po_amount' => $totalAmount,
                'tax' => $totalTax,
                'total_po_amount_with_tax' => $totalAmount + $totalTax,
                'balance_amount' => $totalAmount + $totalTax,
            ]);

            // Save attachments
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $path = $file->store('erp/attachments', 'public');
                    $purchaseOrder->notesAttachments()->create([
                        'type' => 'attachment',
                        'file_path' => $path,
                        'file_name' => $file->getClientOriginalName(),
                        'user_id' => auth()->id(),
                    ]);
                }
            }

            DB::commit();

            \App\Helpers\NotificationHelper::pushLive('purchase_order', $purchaseOrder->id, $purchaseOrder->status);

            return redirect()->route('erp.purchase-orders.show', $purchaseOrder)->with('success', 'PO Request updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to update PO Request: ' . $e->getMessage())->withInput();
        }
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
            $round = $purchaseOrder->latestApprovalRound() + 1;

            // Batalkan langkah aktif (Pending / Waiting) yang mungkin tersisa dari data lama
            $purchaseOrder->approvals()
                ->whereIn('status', ['Pending', 'Waiting'])
                ->update(['status' => 'Cancelled']);

            // Buat baris riwayat "Submitted" (Level 0)
            \App\Models\Erp\ErpApproval::create([
                'purchase_order_id' => $purchaseOrder->id,
                'level' => 0,
                'round' => $round,
                'submitted_by_id' => auth()->id(),
                'status' => 'Approved', // Set Approved agar baris ini dianggap selesai
                'comments' => 'PO Submitted for approval',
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
            ]);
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
                    ]);
                    \App\Services\PurchaseOrderBudget::recalculate($purchaseOrder);
                    $this->generatePaymentAdvices($purchaseOrder);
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
            ]);
            \App\Services\PurchaseOrderBudget::recalculate($purchaseOrder);
            $this->generatePaymentAdvices($purchaseOrder);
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
            $purchaseOrder->paymentAdvices()->whereHas('details', fn($q) => $q->where('status', 'Paid'))->exists()) {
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
     * A PO line orders exactly what the PR asked for. On create every ordered line must be on
     * the PR; on edit a line with no PR (a PO made before PRs were required) is left as it is.
     */
    private function checkQtyAgainstPr(array $items, bool $requirePr): void
    {
        $rfItems = \App\Models\Erp\RequestFormItem::whereIn('id', collect($items)->pluck('request_form_item_id'))->get()->keyBy('id');
        $errors = [];
        foreach ($items as $i => $item) {
            if ((float) $item['qty'] <= 0) {
                continue;
            }
            $rfItem = $rfItems[$item['request_form_item_id']] ?? null;
            $prQty = $rfItem ? $rfItem->prQty() : 0.0;
            if ($prQty <= 0) {
                if ($requirePr) {
                    $errors["items.$i.qty"] = ($rfItem?->product_name ?? 'Barang').' belum ada di PR, jadi belum bisa di-PO.';
                }
                continue;
            }
            if (abs((float) $item['qty'] - $prQty) > 0.00001) {
                $errors["items.$i.qty"] = 'Qty PO '.($rfItem->product_name ?? '').' harus sama dengan qty PR ('.rtrim(rtrim(number_format($prQty, 2, '.', ''), '0'), '.').').';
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

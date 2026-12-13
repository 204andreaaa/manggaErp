<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\ErpPaymentAdvice;
use App\Models\Erp\ErpPaymentAdviceDetail;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpGoodsReceipt;
use App\Models\Erp\ErpApproval;
use App\Helpers\NotificationHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ErpPaymentAdviceController extends Controller
{
    private function canSeeList(): bool
    {
        return auth()->user()->hasPermission('payment_advices.view') || auth()->user()->hasPermission('payment_advice_details.view');
    }

    /** PA viewers, plus the owner and whoever is on an approval step of the PA or one of its termins. */
    private function canViewPa(ErpPaymentAdvice $pa): bool
    {
        return $this->canSeeList() || $this->isInvolvedIn([
            $pa->approvals(),
            \App\Models\Erp\ErpApproval::whereIn('payment_advice_detail_id', $pa->details()->select('id')),
        ], $pa->owner_id);
    }

    public function index()
    {
        abort_unless($this->canSeeList(), 403);
        return view('erp.payment_advices.index');
    }

    public function datatable(Request $r)
    {
        abort_unless($this->canSeeList(), 403);

        try {
            $draw   = (int) $r->input('draw', 1);
            $start  = (int) $r->input('start', 0);
            $length = (int) $r->input('length', 10);
            $search = trim((string) $r->input('search.value', ''));

            $query = ErpPaymentAdvice::query()->with(['purchaseOrder', 'supplier', 'owner']);

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('supplier_invoice_no', 'like', "%{$search}%")
                      ->orWhere('invoice_no', 'like', "%{$search}%")
                      ->orWhereHas('supplier', fn($s) => $s->where('name', 'like', "%{$search}%"))
                      ->orWhereHas('purchaseOrder', fn($p) => $p->where('po_no', 'like', "%{$search}%"));
                });
            }

            $recordsTotal    = ErpPaymentAdvice::count();
            $recordsFiltered = (clone $query)->count();

            $rows = $query->orderBy('created_at', 'desc')
                ->skip($start)->take($length)->get()
                ->map(function ($pa, $i) use ($start) {
                    // Sama dengan halaman detail: pakai status header PA (bukan approval_status yang tidak pernah berubah)
                    $appBadge = '<span class="badge ' . $pa->status_badge_class . ' fw-bold">' . e($pa->display_status) . '</span>';

                    $closedBadge = $pa->payment_closed
                        ? '<span class="badge bg-label-success">Closed</span>'
                        : '<span class="badge bg-label-warning">Not Closed</span>';
                    return [
                        'rownum' => $start + $i + 1,
                        'supplier_invoice_no' => '<a href="' . route('erp.payment-advices.show', $pa) . '" class="fw-bold text-primary">' . e($pa->supplier_invoice_no) . '</a>',
                        'po_no' => e($pa->purchaseOrder?->po_no ?? '-'),
                        'supplier_name' => e($pa->supplier?->name ?? '-'),
                        'invoice_no' => e($pa->invoice_no ?? '-'),
                        'total_amount' => 'IDR ' . number_format($pa->total_invoice_amount_with_tax, 0, ',', '.'),
                        'outstanding' => 'IDR ' . number_format($pa->outstanding, 0, ',', '.'),
                        'due_date' => $pa->due_date?->format('Y-m-d') ?? '-',
                        'approval_status' => $appBadge,
                        'payment_closed' => $closedBadge,
                        'action' => '<a href="' . route('erp.payment-advices.show', $pa) . '" class="btn btn-xs btn-primary"><i class="bx bx-show me-1"></i>View</a>',
                    ];
                });

            return response()->json([
                'draw'            => $draw,
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data'            => $rows,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'draw' => 1, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => [],
            ]);
        }
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('payment_advices.update'), 403, 'Hanya tim Finance yang berhak membuat Payment Advice.');

        $poId = $request->input('po_id');
        $grId = $request->input('gr_id');

        $purchaseOrder = $poId ? ErpPurchaseOrder::with('supplier', 'goodsReceipts')->find($poId) : null;
        $goodsReceipt = $grId ? ErpGoodsReceipt::with('purchaseOrder.supplier')->find($grId) : null;

        if ($goodsReceipt && !$purchaseOrder) {
            $purchaseOrder = $goodsReceipt->purchaseOrder;
        }

        return view('erp.payment_advices.create', compact('purchaseOrder', 'goodsReceipt'));
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('payment_advices.update'), 403, 'Hanya tim Finance yang berhak membuat Payment Advice.');

        $data = $request->validate([
            'erp_purchase_order_id' => 'required|exists:erp_purchase_orders,id',
            'erp_goods_receipt_id' => 'nullable|exists:erp_goods_receipts,id',
            'invoice_no' => 'required|string|max:150',
            'contact_person' => 'nullable|string|max:150',
            'due_date' => 'nullable|date',
            'total_invoice_amount' => 'required|numeric|min:0',
            'initial_payment_amount' => 'required|numeric|min:0|lte:total_invoice_amount',
            'payment_method' => 'required|string|max:100',
            'payment_type' => 'required|string|max:100',
            'remark' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $po = ErpPurchaseOrder::findOrFail($data['erp_purchase_order_id']);
            $gr = !empty($data['erp_goods_receipt_id']) ? ErpGoodsReceipt::find($data['erp_goods_receipt_id']) : $po->goodsReceipts()->first();

            $pa = new ErpPaymentAdvice();
            $pa->supplier_invoice_no = $this->generateSiNo();
            $pa->erp_purchase_order_id = $po->id;
            $pa->supplier_id = $po->supplier_id;
            $pa->invoice_no = $data['invoice_no'];
            $pa->contact_person = $data['contact_person'] ?? $po->contact_person;
            $pa->due_date = $data['due_date'] ?? now()->addDays(30);
            $pa->total_invoice_amount = $data['total_invoice_amount'];
            $pa->total_invoice_amount_with_tax = $data['total_invoice_amount'];
            $pa->status = 'Draft';
            $pa->approval_status = 'Draft';
            $pa->payment_closed = false;
            $pa->owner_id = auth()->id();
            $pa->save();

            // Create initial Payment Advice Detail (Termin 1 / DP 1)
            $pad = new ErpPaymentAdviceDetail();
            $pad->supplier_detail_no = $this->generateSidNo();
            $pad->erp_payment_advice_id = $pa->id;
            $pad->erp_purchase_order_id = $po->id;
            $pad->erp_goods_receipt_id = $gr?->id;
            $pad->gr_date = $gr?->date;
            $pad->created_date_sid = now();
            $pad->payment_amount = $data['initial_payment_amount'];
            $pad->payment_amount_with_tax = $data['initial_payment_amount'];
            $pad->payment_method = $data['payment_method'];
            $pad->payment_type = $data['payment_type'];
            $pad->remark = $data['remark'] ?? null;
            $pad->days_invoice_overdue = '< 30';
            $pad->days_overdue = 1;
            $pad->approval_status = 'Draft';
            $pad->save();

            $this->recalculateTotals($pa);

            DB::commit();

            NotificationHelper::pushLive('payment_advice', $pa->id, $pa->approval_status);

            return redirect()->route('erp.payment-advices.show', $pa)->with('success', 'Payment Advice Header & Termin 1 berhasil dibuat.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal membuat Payment Advice: ' . $e->getMessage())->withInput();
        }
    }

    public function storeDetail(Request $request, ErpPaymentAdvice $paymentAdvice)
    {
        abort_unless(auth()->user()->hasPermission('payment_advices.update'), 403, 'Hanya tim Finance yang berhak menambah termin pembayaran.');

        if ($paymentAdvice->status === 'Cancelled') {
            return redirect()->back()->with('error', 'Payment Advice ini sudah di-cancel (PO dibatalkan).');
        }

        if ($paymentAdvice->payment_closed || $paymentAdvice->outstanding <= 0) {
            return redirect()->back()->with('error', 'Payment Advice ini sudah Lunas, tidak dapat menambah rincian termin lagi.');
        }

        $allocatedSum = $paymentAdvice->details()->where('approval_status', '!=', 'Cancelled')->sum('payment_amount_with_tax');
        $unallocated = max(0, $paymentAdvice->total_invoice_amount_with_tax - $allocatedSum);

        if ($unallocated <= 0) {
            return redirect()->back()->with('error', 'Seluruh total invoice (100%) sudah teralokasi ke dalam jadwal termin yang ada. Harap hapus termin Draft yang ada terlebih dahulu jika ingin membuat termin kustom baru.');
        }

        $data = $request->validate([
            'payment_amount' => 'required|numeric|min:1|max:' . $unallocated,
            'payment_method' => 'required|string|max:100',
            'payment_type' => 'required|string|max:100',
            'erp_goods_receipt_id' => 'nullable|exists:erp_goods_receipts,id',
            'remark' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $gr = !empty($data['erp_goods_receipt_id']) ? ErpGoodsReceipt::find($data['erp_goods_receipt_id']) : $paymentAdvice->purchaseOrder?->goodsReceipts()->first();

            $pad = new ErpPaymentAdviceDetail();
            $pad->supplier_detail_no = $this->generateSidNo();
            $pad->erp_payment_advice_id = $paymentAdvice->id;
            $pad->erp_purchase_order_id = $paymentAdvice->erp_purchase_order_id;
            $pad->erp_goods_receipt_id = $gr?->id;
            $pad->gr_date = $gr?->date;
            $pad->created_date_sid = now();
            $pad->payment_amount = $data['payment_amount'];
            $pad->payment_amount_with_tax = $data['payment_amount'];
            $pad->payment_method = $data['payment_method'];
            $pad->payment_type = $data['payment_type'];
            $pad->remark = $data['remark'] ?? null;
            $pad->days_invoice_overdue = '< 30';
            $pad->days_overdue = 1;
            $pad->approval_status = 'Draft';
            $pad->save();

            $this->recalculateTotals($paymentAdvice);

            DB::commit();

            NotificationHelper::pushLive('payment_advice', $paymentAdvice->id, $paymentAdvice->approval_status);

            return redirect()->route('erp.payment-advices.show', $paymentAdvice)->with('success', 'Termin pembayaran baru (' . $pad->supplier_detail_no . ') berhasil ditambahkan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal membuat termin pembayaran: ' . $e->getMessage());
        }
    }

    /** Largest amount a termin may have: the PA total minus the other termins that are not cancelled. */
    public static function maxTerminAmount(ErpPaymentAdviceDetail $termin): float
    {
        $pa = $termin->paymentAdvice;
        $others = (float) $pa->details()->whereKeyNot($termin->id)->where('approval_status', '!=', 'Cancelled')->sum('payment_amount_with_tax');

        return max(0, round((float) $pa->total_invoice_amount_with_tax - $others, 2));
    }

    /**
     * Edit a termin nobody is acting on yet (Draft / Rejected, not paid). It keeps its number and
     * its place in the queue, which delete + add again would lose.
     */
    public function updateDetail(Request $request, ErpPaymentAdviceDetail $paymentAdviceDetail)
    {
        abort_unless(auth()->user()->hasPermission('payment_advices.update'), 403, 'Hanya tim Finance yang berhak mengubah termin pembayaran.');

        if (!in_array($paymentAdviceDetail->approval_status ?: 'Draft', ['Draft', 'Rejected'], true) || $paymentAdviceDetail->date_paid) {
            return redirect()->back()->with('error', 'Hanya termin Draft atau Rejected yang bisa diedit. Termin yang sedang diajukan, sudah di-Approve, dibayar atau dibatalkan dikunci.');
        }
        $pa = $paymentAdviceDetail->paymentAdvice;
        if (!$pa || $pa->status === 'Cancelled') {
            return redirect()->back()->with('error', 'Payment Advice ini sudah di-cancel.');
        }

        $max = self::maxTerminAmount($paymentAdviceDetail);
        $data = $request->validate([
            'payment_amount' => 'required|numeric|min:1|max:'.$max,
            'payment_type' => 'required|string|max:100',
            'payment_method' => 'required|string|max:100',
            'remark' => 'nullable|string',
            'erp_goods_receipt_id' => 'nullable|integer',
        ], [
            'payment_amount.max' => 'Nominal termin maksimal Rp '.number_format($max, 0, ',', '.').' (total PA dikurangi termin lain).',
        ]);

        $grId = $data['erp_goods_receipt_id'] ?? null;
        if ($grId && !ErpGoodsReceipt::whereKey($grId)->where('erp_purchase_order_id', $pa->erp_purchase_order_id)->exists()) {
            return redirect()->back()->with('error', 'GR yang dipilih bukan dari PO Payment Advice ini.')->withInput();
        }
        $gr = $grId ? ErpGoodsReceipt::find($grId) : null;

        DB::beginTransaction();
        try {
            $paymentAdviceDetail->update([
                'payment_amount' => $data['payment_amount'],
                'payment_amount_with_tax' => $data['payment_amount'],
                'payment_type' => $data['payment_type'],
                'payment_method' => $data['payment_method'],
                'remark' => $data['remark'] ?? null,
                'erp_goods_receipt_id' => $gr?->id,
                'gr_date' => $gr?->date,
            ]);
            $this->recalculateTotals($pa);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Gagal mengubah termin: '.$e->getMessage());
        }

        NotificationHelper::pushLive('payment_advice', $pa->id, $pa->approval_status);

        return redirect()->back()->with('success', 'Termin '.$paymentAdviceDetail->supplier_detail_no.' berhasil diubah.');
    }

    public function destroyDetail(ErpPaymentAdviceDetail $paymentAdviceDetail)
    {
        if (!auth()->user()->hasPermission('payment_advices.update')) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk menghapus termin pembayaran.');
        }

        if (!in_array($paymentAdviceDetail->approval_status ?: 'Draft', ['Draft', 'Rejected'], true) || $paymentAdviceDetail->date_paid) {
            return redirect()->back()->with('error', 'Hanya termin Draft atau Rejected yang bisa dihapus. Termin yang sedang diajukan, sudah di-Approve, dibayar atau dibatalkan tidak dapat dihapus.');
        }

        DB::beginTransaction();
        try {
            $pa = $paymentAdviceDetail->paymentAdvice;
            $paymentAdviceDetail->delete();

            if ($pa) {
                $this->recalculateTotals($pa);
            }

            DB::commit();

            if ($pa) {
                NotificationHelper::pushLive('payment_advice', $pa->id, $pa->approval_status);
            }

            return redirect()->back()->with('success', 'Termin pembayaran berhasil dihapus.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menghapus termin: ' . $e->getMessage());
        }
    }

    /**
     * Take part of a supplier credit off this termin: the credit goes down by the amount and
     * an offset settlement points to the termin. Returns the amount taken.
     */
    private function applySupplierCredit(ErpPaymentAdviceDetail $termin, int $creditId, float $amount): float
    {
        abort_unless(auth()->user()->hasPermission('supplier_credits.manage'), 403, 'Hanya Finance yang bisa memakai Saldo Supplier.');
        $credit = \App\Models\Erp\ErpSupplierCredit::whereKey($creditId)->lockForUpdate()->first();
        $supplierId = $termin->paymentAdvice?->supplier_id ?? $termin->paymentAdvice?->purchaseOrder?->supplier_id;
        if (!$credit || $credit->status !== 'Open' || (int) $credit->supplier_id !== (int) $supplierId) {
            throw new \RuntimeException('Saldo Supplier yang dipilih tidak berlaku untuk supplier termin ini.');
        }
        $max = min((float) $credit->remaining, (float) $termin->payment_amount_with_tax);
        if ($amount > $max + 0.005) {
            throw new \RuntimeException('Potongan saldo maksimal Rp '.number_format($max, 0, ',', '.').'.');
        }
        \App\Models\Erp\ErpSupplierCreditSettlement::create([
            'erp_supplier_credit_id' => $credit->id,
            'type' => 'offset',
            'amount' => $amount,
            'date' => now()->toDateString(),
            'erp_payment_advice_detail_id' => $termin->id,
            'reference' => $termin->supplier_detail_no,
            'note' => 'Dipotong dari termin '.$termin->payment_type.' PO '.($termin->paymentAdvice?->purchaseOrder?->po_no ?? '-'),
            'user_id' => auth()->id(),
        ]);
        $credit->settle($amount);

        return $amount;
    }

    /** A termin of a PO that is back in approval after a revision waits for that approval. */
    private function poRevisionBlock(ErpPaymentAdviceDetail $detail): ?string
    {
        $po = $detail->paymentAdvice?->purchaseOrder;
        if ($po && $po->status === 'Submitted' && (int) $po->revision_no > 0) {
            return "PO {$po->po_no} sedang approval ulang (Rev {$po->revision_no}). Termin baru bisa diproses setelah PO di-approve.";
        }

        return null;
    }

    private function recalculateTotals(ErpPaymentAdvice $paymentAdvice)
    {
        \App\Services\PurchaseOrderPayments::recalculate($paymentAdvice);
    }

    public function show(ErpPaymentAdvice $paymentAdvice)
    {
        abort_unless($this->canViewPa($paymentAdvice), 403);

        $paymentAdvice->load([
            'purchaseOrder',
            'supplier',
            'owner',
            'details.goodsReceipt',
            'details.approvals.assignedRole',
            'details.approvals.assignedUser',
            'details.approvals.actualApprover',
            'approvals'
        ]);

        return view('erp.payment_advices.show', compact('paymentAdvice'));
    }

    public function showDetail(ErpPaymentAdviceDetail $paymentAdviceDetail)
    {
        abort_unless($paymentAdviceDetail->paymentAdvice && $this->canViewPa($paymentAdviceDetail->paymentAdvice), 403);

        $paymentAdviceDetail->load([
            'paymentAdvice.purchaseOrder',
            'paymentAdvice.supplier',
            'paymentAdvice.owner',
            'goodsReceipt',
            'approvals.assignedRole',
            'approvals.assignedUser',
            'approvals.actualApprover'
        ]);

        $approvals = $paymentAdviceDetail->approvals;

        return view('erp.payment_advice_details.show', compact('paymentAdviceDetail', 'approvals'));
    }

    public function updateInvoice(Request $request, ErpPaymentAdviceDetail $paymentAdviceDetail)
    {
        abort_unless(auth()->user()->hasPermission('payment_advice_details.update_invoice'), 403, 'Hanya tim Finance yang berhak mengedit data invoice.');

        $request->validate([
            'invoice_no' => 'required|string|max:100',
            'invoice_attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $updateData = [
            'invoice_no' => $request->invoice_no,
        ];

        if ($request->hasFile('invoice_attachment')) {
            $file = $request->file('invoice_attachment');
            $filename = 'inv_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $destDir = public_path('uploads/invoices');
            if (!file_exists($destDir)) {
                mkdir($destDir, 0755, true);
            }
            $file->move($destDir, $filename);
            $updateData['invoice_attachment'] = 'uploads/invoices/' . $filename;
        }

        $paymentAdviceDetail->update($updateData);

        NotificationHelper::pushLive('payment_advice', $paymentAdviceDetail->erp_payment_advice_id, $paymentAdviceDetail->approval_status);

        return redirect()->back()->with('success', 'Data Invoice Vendor (' . $paymentAdviceDetail->invoice_no . ') berhasil disimpan.');
    }

    public function submitDetail(Request $request, ErpPaymentAdviceDetail $paymentAdviceDetail)
    {
        abort_unless(auth()->user()->hasPermission('payment_advice_details.submit'), 403, 'Hanya tim Finance yang berhak mengajukan tagihan untuk approval.');

        if ($paymentAdviceDetail->approval_status === 'Cancelled') {
            return redirect()->back()->with('error', 'Termin ini sudah di-cancel (PO dibatalkan).');
        }
        if ($reason = $this->poRevisionBlock($paymentAdviceDetail)) {
            return redirect()->back()->with('error', $reason);
        }

        $invoiceNo = $request->invoice_no ?: $paymentAdviceDetail->invoice_no;
        if (empty($invoiceNo) || $invoiceNo === '-') {
            return redirect()->back()->with('error', 'Nomor Invoice Vendor wajib diisi sebelum submit approval.');
        }

        $request->validate([
            'invoice_attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        // A rejected termin can be submitted again: that starts a new approval round
        // from level 1, earlier rounds stay as history.
        $latestRound = $paymentAdviceDetail->latestApprovalRound();
        if ($latestRound > 0 && $paymentAdviceDetail->approval_status !== 'Rejected') {
            return redirect()->back()->with('error', 'Payment Advice Detail is already submitted for approval.');
        }

        // Sequential validation check
        $unapprovedPrev = $paymentAdviceDetail->previousUnapprovedDetail();
        if ($unapprovedPrev) {
            return redirect()->back()->with('error', 'Termin pembayaran harus diajukan secara berurutan. Harap selesaikan dan setujui (Approved) termin sebelumnya (' . $unapprovedPrev->payment_type . ' - ' . $unapprovedPrev->supplier_detail_no . ') terlebih dahulu.');
        }

        DB::beginTransaction();
        try {
            $grId = $request->input('erp_goods_receipt_id') ?: ($paymentAdviceDetail->erp_goods_receipt_id ?: $paymentAdviceDetail->purchaseOrder?->goodsReceipts?->first()?->id);

            $updateData = [
                'invoice_no' => $invoiceNo,
                'erp_goods_receipt_id' => $grId,
                'submitted_by_id' => auth()->id(),
                'approval_status' => 'Submitted'
            ];

            if ($request->hasFile('invoice_attachment')) {
                $file = $request->file('invoice_attachment');
                $filename = 'inv_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $destDir = public_path('uploads/invoices');
                if (!file_exists($destDir)) {
                    mkdir($destDir, 0755, true);
                }
                $file->move($destDir, $filename);
                $updateData['invoice_attachment'] = 'uploads/invoices/' . $filename;
            }

            // Update the detail with invoice no, attachment and linked GR
            $paymentAdviceDetail->update($updateData);

            // Create Approval Flow
            $amount = $paymentAdviceDetail->payment_amount_with_tax;
            $configs = \App\Models\Erp\ErpApprovalConfig::where('record_type', 'payment_advice')
                ->where(function($q) use ($amount) {
                    $q->whereNull('min_amount')->orWhere('min_amount', '<=', $amount);
                })
                ->where(function($q) use ($amount) {
                    $q->whereNull('max_amount')->orWhere('max_amount', '>=', $amount);
                })
                ->orderBy('level')
                ->get();

            $firstApproverId = null;
            if ($configs->isEmpty()) {
                // If no dynamic configs, fallback to 1-level CEO/Finance
                \App\Models\Erp\ErpApproval::create([
                    'payment_advice_detail_id' => $paymentAdviceDetail->id,
                    'level' => 1,
                    'round' => $latestRound + 1,
                    'submitted_by_id' => auth()->id(),
                    'status' => 'Pending',
                ]);
            } else {
                $isFirst = true;
                foreach ($configs as $config) {
                    \App\Models\Erp\ErpApproval::create([
                        'payment_advice_detail_id' => $paymentAdviceDetail->id,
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
            }

            DB::commit();

            NotificationHelper::pushLive('payment_advice', $paymentAdviceDetail->erp_payment_advice_id, $paymentAdviceDetail->approval_status);

            if ($firstApproverId) {
                NotificationHelper::send(
                    $firstApproverId,
                    'payment_advice_submitted',
                    'Termin Pembayaran Menunggu Persetujuan',
                    "Termin {$paymentAdviceDetail->supplier_detail_no} menunggu persetujuan Anda.",
                    route('erp.payment-advices.show', $paymentAdviceDetail->erp_payment_advice_id),
                    'payment_advice_detail',
                    $paymentAdviceDetail->id
                );
            }

            return redirect()->back()->with('success', 'Rincian termin berhasil disubmit untuk approval.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal submit approval: ' . $e->getMessage());
        }
    }

    public function approveDetail(Request $request, ErpPaymentAdviceDetail $paymentAdviceDetail)
    {
        $user = auth()->user();
        $isSuperadmin = $user->hasRole('superadmin');
        if ($reason = $this->poRevisionBlock($paymentAdviceDetail)) {
            return redirect()->back()->with('error', $reason);
        }

        DB::beginTransaction();
        try {
            $activeApproval = $paymentAdviceDetail->currentApprovals()->where('status', 'Pending')->lockForUpdate()->first();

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
                } else {
                    // Tanpa approval config: fallback 1-level Finance / CEO
                    $isDesignatedApprover = $user->hasRole(['finance', 'ceo']);
                }

                if (!$isSuperadmin && !$isDesignatedApprover) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menyetujui termin ini.');
                }

                $paOwnerId = $paymentAdviceDetail->paymentAdvice?->owner_id;
                if (!$isSuperadmin && $paOwnerId && $paOwnerId == $user->id) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Anda tidak dapat menyetujui Payment Advice yang Anda ajukan sendiri.');
                }

                $activeApproval->update([
                    'status' => 'Approved',
                    'comments' => $request->input('comments', 'Approved by ' . $user->name),
                    'actual_approver_id' => $user->id,
                    'approved_at' => now(),
                    'is_override' => $isSuperadmin && !$isDesignatedApprover,
                ]);

                // Promote next step if any
                $nextApproval = $paymentAdviceDetail->currentApprovals()->where('status', 'Waiting')->orderBy('level')->lockForUpdate()->first();
                $notifyUserId = null;
                $notifyFinal = false;
                if ($nextApproval) {
                    $nextApproval->update(['status' => 'Pending']);
                    $notifyUserId = $nextApproval->assigned_to_user_id;
                } else {
                    // Fully approved
                    $paymentAdviceDetail->update([
                        'approval_status' => 'Approved',
                        'approved_date' => now()
                    ]);

                    // Recalculate PA Header
                    if ($paymentAdviceDetail->paymentAdvice) {
                        $this->recalculateTotals($paymentAdviceDetail->paymentAdvice);
                    }
                    $notifyUserId = $paymentAdviceDetail->submitted_by_id;
                    $notifyFinal = true;
                }

                DB::commit();

                NotificationHelper::pushLive('payment_advice', $paymentAdviceDetail->erp_payment_advice_id, $paymentAdviceDetail->approval_status);

                if ($notifyUserId) {
                    NotificationHelper::send(
                        $notifyUserId,
                        $notifyFinal ? 'payment_advice_approved' : 'payment_advice_submitted',
                        $notifyFinal ? 'Termin Pembayaran Disetujui' : 'Termin Pembayaran Menunggu Persetujuan',
                        $notifyFinal
                            ? "Termin {$paymentAdviceDetail->supplier_detail_no} telah disetujui."
                            : "Termin {$paymentAdviceDetail->supplier_detail_no} menunggu persetujuan Anda.",
                        route('erp.payment-advices.show', $paymentAdviceDetail->erp_payment_advice_id),
                        'payment_advice_detail',
                        $paymentAdviceDetail->id
                    );
                }

                return redirect()->back()->with('success', 'Approval Rincian Termin berhasil disetujui.');
            }

            // FALLBACK RULES (No active dynamic approval, use legacy flow)
            if (!$isSuperadmin && !$user->hasRole('finance') && !$user->hasRole('ceo')) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Hanya Finance / CEO / Superadmin yang berhak menyetujui Termin ini.');
            }

            $paOwnerId = $paymentAdviceDetail->paymentAdvice?->owner_id;
            if (!$isSuperadmin && $paOwnerId && $paOwnerId == $user->id) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Anda tidak dapat menyetujui Payment Advice yang Anda ajukan sendiri.');
            }

            $paymentAdviceDetail->update([
                'approval_status' => 'Approved',
                'approved_date' => now()
            ]);

            \App\Models\Erp\ErpApproval::create([
                'payment_advice_detail_id' => $paymentAdviceDetail->id,
                'level' => 1,
                'round' => $paymentAdviceDetail->latestApprovalRound() + 1,
                'submitted_by_id' => $user->id,
                'status' => 'Approved',
                'assigned_to_user_id' => $user->id,
                'actual_approver_id' => $user->id,
                'approved_at' => now(),
                'comments' => 'Approved by ' . $user->name,
            ]);

            if ($paymentAdviceDetail->paymentAdvice) {
                $this->recalculateTotals($paymentAdviceDetail->paymentAdvice);
            }

            DB::commit();

            NotificationHelper::pushLive('payment_advice', $paymentAdviceDetail->erp_payment_advice_id, $paymentAdviceDetail->approval_status);

            return redirect()->back()->with('success', 'Rincian Termin berhasil disetujui (Approved).');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menyetujui Rincian Termin: ' . $e->getMessage());
        }
    }

    public function rejectDetail(Request $request, ErpPaymentAdviceDetail $paymentAdviceDetail)
    {
        $user = auth()->user();

        DB::beginTransaction();
        try {
            $activeApproval = $paymentAdviceDetail->currentApprovals()->where('status', 'Pending')->lockForUpdate()->first();

            if ($activeApproval) {
                $isAuthorized = false;
                if ($user->hasRole('superadmin')) {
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
                } elseif ($user->hasRole(['finance', 'ceo'])) {
                    // Tanpa approval config: fallback 1-level Finance / CEO
                    $isAuthorized = true;
                }

                if (!$isAuthorized) {
                    DB::rollBack();
                    return redirect()->back()->with('error', 'Anda tidak memiliki akses untuk menolak termin ini.');
                }

                $activeApproval->update([
                    'status' => 'Rejected',
                    'comments' => $request->input('reason', 'Rejected by ' . $user->name),
                    'actual_approver_id' => $user->id,
                    'approved_at' => now(),
                ]);

                // Cancel subsequent steps
                $paymentAdviceDetail->approvals()->where('round', $activeApproval->round)->where('status', 'Waiting')->update(['status' => 'Cancelled']);

                $paymentAdviceDetail->update([
                    'approval_status' => 'Rejected'
                ]);

                DB::commit();

                NotificationHelper::pushLive('payment_advice', $paymentAdviceDetail->erp_payment_advice_id, $paymentAdviceDetail->approval_status);

                if ($paymentAdviceDetail->submitted_by_id) {
                    NotificationHelper::send(
                        $paymentAdviceDetail->submitted_by_id,
                        'payment_advice_rejected',
                        'Termin Pembayaran Ditolak',
                        "Termin {$paymentAdviceDetail->supplier_detail_no} ditolak. Alasan: {$request->input('reason')}",
                        route('erp.payment-advices.show', $paymentAdviceDetail->erp_payment_advice_id),
                        'payment_advice_detail',
                        $paymentAdviceDetail->id
                    );
                }

                return redirect()->back()->with('success', 'Rincian Termin berhasil ditolak.');
            }

            // FALLBACK RULES
            if (!$user->hasRole('superadmin') && !$user->hasRole('finance') && !$user->hasRole('ceo')) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Hanya Finance / CEO / Superadmin yang berhak menolak (Reject) Termin ini.');
            }

            $paymentAdviceDetail->update([
                'approval_status' => 'Rejected'
            ]);

            \App\Models\Erp\ErpApproval::create([
                'payment_advice_detail_id' => $paymentAdviceDetail->id,
                'level' => 1,
                'round' => $paymentAdviceDetail->latestApprovalRound() + 1,
                'submitted_by_id' => $user->id,
                'status' => 'Rejected',
                'assigned_to_user_id' => $user->id,
                'actual_approver_id' => $user->id,
                'approved_at' => now(),
                'comments' => $request->input('reason', 'Rejected by ' . $user->name),
            ]);

            DB::commit();

            NotificationHelper::pushLive('payment_advice', $paymentAdviceDetail->erp_payment_advice_id, $paymentAdviceDetail->approval_status);

            return redirect()->back()->with('success', 'Rincian Termin telah ditolak (Rejected).');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menolak Termin: ' . $e->getMessage());
        }
    }

    public function markPaidDetail(Request $request, ErpPaymentAdviceDetail $paymentAdviceDetail)
    {
        $user = auth()->user();
        if (!$user->hasPermission('payment_advice_details.mark_paid')) {
            return redirect()->back()->with('error', 'Hanya Tim Finance / Superadmin yang berhak memproses pembayaran termin.');
        }

        if ($paymentAdviceDetail->approval_status !== 'Approved') {
            return redirect()->back()->with('error', 'Hanya termin yang sudah di-Approve yang dapat ditandai sudah dibayar.');
        }
        if ($reason = $this->poRevisionBlock($paymentAdviceDetail)) {
            return redirect()->back()->with('error', $reason);
        }

        // Proof of the transfer is required, unless Saldo Supplier covers the whole termin (nothing is transferred).
        $offsetAll = $request->filled('credit_id')
            && (float) $request->input('credit_amount') + 0.5 >= (float) $paymentAdviceDetail->payment_amount_with_tax;
        $request->validate([
            'payment_receipt' => ($offsetAll ? 'nullable' : 'required').'|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'credit_id' => 'nullable|integer',
            'credit_amount' => 'nullable|numeric|min:0',
        ], [
            'payment_receipt.required' => 'Bukti pembayaran (slip transfer) wajib diupload sebelum termin ditandai dibayar.',
        ]);

        DB::beginTransaction();
        try {
            $updateData = [
                'date_paid' => now()
            ];

            // Saldo Supplier: part of this termin is covered by an earlier over-payment to the same supplier
            if ($request->filled('credit_id') && (float) $request->input('credit_amount') > 0) {
                $updateData['credit_offset'] = $this->applySupplierCredit($paymentAdviceDetail, (int) $request->input('credit_id'), (float) $request->input('credit_amount'));
            }

            if ($request->hasFile('payment_receipt')) {
                $file = $request->file('payment_receipt');
                $filename = 'receipt_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('uploads/receipts'), $filename);
                $updateData['payment_receipt'] = 'uploads/receipts/' . $filename;
            }

            $paymentAdviceDetail->update($updateData);

            // PA baru lunas (Completed) saat semua termin yang menutup invoice sudah dibayar
            if ($paymentAdviceDetail->paymentAdvice) {
                $this->recalculateTotals($paymentAdviceDetail->paymentAdvice);
            }

            DB::commit();

            NotificationHelper::pushLive('payment_advice', $paymentAdviceDetail->erp_payment_advice_id, 'Paid');

            if ($paymentAdviceDetail->submitted_by_id) {
                NotificationHelper::send(
                    $paymentAdviceDetail->submitted_by_id,
                    'payment_advice_paid',
                    'Termin Pembayaran Sudah Dibayar',
                    "Termin {$paymentAdviceDetail->supplier_detail_no} telah dibayar.",
                    route('erp.payment-advices.show', $paymentAdviceDetail->erp_payment_advice_id),
                    'payment_advice_detail',
                    $paymentAdviceDetail->id
                );
            }

            return redirect()->back()->with('success', 'Pembayaran termin berhasil dicatat & ditandai Lunas.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal mencatat pembayaran: ' . $e->getMessage());
        }
    }

    public function destroy(ErpPaymentAdvice $paymentAdvice)
    {
        if (!auth()->user()->hasRole('superadmin')) {
            return redirect()->back()->with('error', 'Hanya Superadmin yang berhak menghapus Payment Advice.');
        }

        DB::beginTransaction();
        try {
            $paymentAdvice->details()->delete();
            $paymentAdvice->approvals()->delete();
            $paymentAdvice->delete();

            DB::commit();

            NotificationHelper::pushLive('payment_advice', $paymentAdvice->id, 'Deleted');

            return redirect()->route('erp.payment-advices.index')->with('success', 'Payment Advice berhasil dihapus.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menghapus Payment Advice: ' . $e->getMessage());
        }
    }

    private function generateSiNo()
    {
        $prefix = 'SI' . now()->format('Y-m') . '-';
        $latest = ErpPaymentAdvice::where('supplier_invoice_no', 'like', $prefix . '%')
            ->orderBy('supplier_invoice_no', 'desc')
            ->first();

        if ($latest) {
            $number = intval(substr($latest->supplier_invoice_no, -5));
            return $prefix . str_pad($number + 1, 5, '0', STR_PAD_LEFT);
        }

        return $prefix . '26978';
    }

    private function generateSidNo()
    {
        $prefix = 'SID-' . now()->format('Y-m') . '-';
        $latest = ErpPaymentAdviceDetail::where('supplier_detail_no', 'like', $prefix . '%')
            ->orderBy('supplier_detail_no', 'desc')
            ->first();

        if ($latest) {
            $number = intval(substr($latest->supplier_detail_no, -5));
            return $prefix . str_pad($number + 1, 5, '0', STR_PAD_LEFT);
        }

        return $prefix . '63503';
    }
}

<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\ErpGoodsReceipt;
use App\Models\Erp\ErpProduct;
use App\Models\Erp\ErpSupplierReturn;
use App\Services\SupplierReturns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Retur ke Supplier (RS-), made from a received Goods Receipt. */
class ErpSupplierReturnController extends Controller
{
    private function can(string $action): bool
    {
        return auth()->user()->hasPermission('supplier_returns.'.$action);
    }

    private function canView(ErpSupplierReturn $return): bool
    {
        return $this->can('view') || $this->can('create') || SupplierReturns::canApprove(auth()->user())
            || (int) $return->owner_id === (int) auth()->id();
    }

    public function index(Request $request)
    {
        abort_unless($this->can('view') || $this->can('create') || SupplierReturns::canApprove(auth()->user()), 403);

        $returns = ErpSupplierReturn::with(['supplier', 'purchaseOrder', 'goodsReceipt', 'owner'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(25)->withQueryString();

        return view('erp.supplier_returns.index', compact('returns'));
    }

    public function create(ErpGoodsReceipt $goodsReceipt)
    {
        abort_unless($this->can('create'), 403);
        if ($error = $this->grError($goodsReceipt)) {
            return redirect()->back()->with('error', $error);
        }
        $goodsReceipt->load(['items.purchaseOrderItem.requestFormItem.erpProduct.uom', 'purchaseOrder.supplier', 'warehouse']);
        $returnable = $goodsReceipt->items->mapWithKeys(fn ($i) => [$i->id => SupplierReturns::returnable($i)]);

        return view('erp.supplier_returns.create', compact('goodsReceipt', 'returnable'));
    }

    public function store(Request $request, ErpGoodsReceipt $goodsReceipt)
    {
        abort_unless($this->can('create'), 403);
        if ($error = $this->grError($goodsReceipt)) {
            return redirect()->back()->with('error', $error);
        }

        $data = $request->validate([
            'date' => 'required|date',
            'reason' => 'required|in:'.implode(',', ErpSupplierReturn::REASONS),
            'follow_up' => 'required|in:'.implode(',', array_keys(ErpSupplierReturn::FOLLOW_UPS)),
            'notes' => 'nullable|string|max:2000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            'items' => 'required|array',
            'items.*.gr_item_id' => 'required|integer',
            'items.*.qty' => 'nullable|numeric|min:0',
            'items.*.remark' => 'nullable|string|max:255',
        ]);

        $goodsReceipt->load(['items.purchaseOrderItem.requestFormItem', 'purchaseOrder']);
        $grItems = $goodsReceipt->items->keyBy('id');
        $lines = [];
        $errors = [];
        foreach ($data['items'] as $i => $row) {
            $qty = (float) ($row['qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $grItem = $grItems->get((int) $row['gr_item_id']);
            if (!$grItem) {
                $errors["items.$i.qty"] = 'Barang ini bukan dari GR ini.';
                continue;
            }
            $max = SupplierReturns::returnable($grItem);
            if ($qty > $max + 0.00001) {
                $errors["items.$i.qty"] = ($grItem->purchaseOrderItem?->requestFormItem?->product_name ?? 'Barang').' maksimal bisa diretur '.rtrim(rtrim(number_format($max, 2, ',', '.'), '0'), ',').'.';
                continue;
            }
            $rfItem = $grItem->purchaseOrderItem?->requestFormItem;
            $product = $rfItem?->erpProduct
                ?: ($rfItem?->product_id_text ? ErpProduct::where('product_code', $rfItem->product_id_text)->first() : null);
            $lines[] = [
                'erp_goods_receipt_item_id' => $grItem->id,
                'erp_purchase_order_item_id' => $grItem->erp_purchase_order_item_id,
                'erp_product_id' => $product?->id,
                'qty' => $qty,
                'remark' => $row['remark'] ?? null,
            ];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if (!$lines) {
            throw ValidationException::withMessages(['items' => 'Isi qty retur minimal satu barang.']);
        }

        $return = DB::connection('tenant')->transaction(function () use ($data, $goodsReceipt, $lines, $request) {
            $po = $goodsReceipt->purchaseOrder;
            $return = ErpSupplierReturn::create([
                'return_no' => $this->nextNo(),
                'erp_goods_receipt_id' => $goodsReceipt->id,
                'erp_purchase_order_id' => $po->id,
                'supplier_id' => $po->supplier_id,
                'erp_warehouse_id' => $goodsReceipt->warehouse_id ?: $po->erp_warehouse_id,
                'date' => $data['date'],
                'reason' => $data['reason'],
                'follow_up' => $data['follow_up'],
                'notes' => $data['notes'] ?? null,
                'attachment' => $request->hasFile('attachment') ? $request->file('attachment')->store('erp/supplier-returns', 'public') : null,
                'status' => 'Recorded',
                'owner_id' => auth()->id(),
            ]);
            foreach ($lines as $line) {
                $return->items()->create($line);
            }

            return $return;
        });

        return redirect()->route('erp.supplier-returns.show', $return)
            ->with('success', "Retur {$return->return_no} dicatat. Menunggu approval ".SupplierReturns::approverName().'.');
    }

    public function show(ErpSupplierReturn $supplierReturn)
    {
        abort_unless($this->canView($supplierReturn), 403);
        $supplierReturn->load(['items.purchaseOrderItem.requestFormItem.erpProduct.uom', 'items.goodsReceiptItem', 'supplier', 'purchaseOrder', 'goodsReceipt', 'warehouse', 'owner', 'approvedBy']);
        $canApprove = $supplierReturn->status === 'Recorded' && SupplierReturns::canApprove(auth()->user());
        $canDelete = $supplierReturn->status === 'Recorded' && ($this->can('delete') || (int) $supplierReturn->owner_id === (int) auth()->id());

        return view('erp.supplier_returns.show', ['return' => $supplierReturn, 'canApprove' => $canApprove, 'canDelete' => $canDelete]);
    }

    public function approve(Request $request, ErpSupplierReturn $supplierReturn)
    {
        if (!SupplierReturns::canApprove(auth()->user())) {
            return redirect()->back()->with('error', 'Hanya '.SupplierReturns::approverName().' atau Superadmin yang bisa approve retur.');
        }
        $request->validate(['note' => 'nullable|string|max:1000']);

        DB::connection('tenant')->transaction(function () use ($request, $supplierReturn) {
            $return = ErpSupplierReturn::whereKey($supplierReturn->id)->lockForUpdate()->firstOrFail();
            if ($return->status !== 'Recorded') {
                throw ValidationException::withMessages(['items' => 'Retur ini sudah diproses.']);
            }
            SupplierReturns::approve($return, $request->input('note'));
        });

        $message = "Retur {$supplierReturn->return_no} di-approve: stok berkurang dan qty diterima di PO turun.";
        if ($supplierReturn->follow_up === 'reduce_po') {
            $message .= ' Qty dan nilai PO ikut dikurangi (tercatat sebagai revisi PO).';
        } else {
            $message .= ' Barang pengganti dicatat di GR asal lewat "Catat Barang Pengganti".';
        }

        return redirect()->route('erp.supplier-returns.show', $supplierReturn)->with('success', $message);
    }

    public function reject(Request $request, ErpSupplierReturn $supplierReturn)
    {
        if (!SupplierReturns::canApprove(auth()->user())) {
            return redirect()->back()->with('error', 'Hanya '.SupplierReturns::approverName().' atau Superadmin yang bisa menolak retur.');
        }
        $data = $request->validate(['note' => 'required|string|max:1000']);
        if ($supplierReturn->status !== 'Recorded') {
            return redirect()->back()->with('error', 'Retur ini sudah diproses.');
        }
        $supplierReturn->update(['status' => 'Rejected', 'approved_by_id' => auth()->id(), 'approved_at' => now(), 'approval_note' => $data['note']]);

        return redirect()->route('erp.supplier-returns.show', $supplierReturn)->with('success', "Retur {$supplierReturn->return_no} ditolak.");
    }

    public function destroy(ErpSupplierReturn $supplierReturn)
    {
        abort_unless($this->can('delete') || (int) $supplierReturn->owner_id === (int) auth()->id(), 403);
        if ($supplierReturn->status !== 'Recorded') {
            return redirect()->back()->with('error', 'Hanya retur yang belum di-approve yang bisa dihapus.');
        }
        $grId = $supplierReturn->erp_goods_receipt_id;
        $supplierReturn->items()->delete();
        $supplierReturn->delete();

        return redirect()->route('erp.goods-receipts.show', $grId)->with('success', 'Retur dihapus.');
    }

    private function grError(ErpGoodsReceipt $gr): ?string
    {
        if ($gr->parent_gr_id) {
            return 'Ini penerimaan barang pengganti. Retur dibuat dari GR asal ('.($gr->parentGr?->do_no ?? '-').'): barang pengganti yang sudah diterima ikut bisa diretur di sana.';
        }
        if ($gr->status !== 'Received') {
            return 'Retur hanya bisa dibuat dari GR yang sudah diterima (Received).';
        }
        if (!$gr->purchaseOrder || $gr->purchaseOrder->status === 'Cancelled') {
            return 'PO dari GR ini tidak aktif.';
        }

        return null;
    }

    private function nextNo(): string
    {
        $prefix = 'RS-'.now()->format('Y-m').'-';
        $last = ErpSupplierReturn::where('return_no', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('return_no')->value('return_no');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}

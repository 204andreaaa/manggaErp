<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\ErpGoodsReceipt;
use App\Models\Erp\ErpGoodsReceiptItem;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpSupplierReturn;
use App\Services\SupplierReturns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ErpGoodsReceiptController extends Controller
{
    public function create(ErpPurchaseOrder $purchaseOrder)
    {
        abort_unless(
            auth()->user()->hasPermission('goods_receipts.create'),
            403,
            'Hanya divisi GA, Logistik, Warehouse atau user dengan izin goods_receipts.create yang dapat membuat Goods Receipt (GR).'
        );

        $purchaseOrder->load(['items.requestFormItem.erpProduct.uom', 'supplier', 'warehouse', 'goodsReceipts.items']);

        if ($purchaseOrder->is_gr_completed) {
            return redirect()->back()->with('error', 'Semua barang dalam PO ini sudah diterima lengkap (100% GR Completed).');
        }

        if ($purchaseOrder->status !== 'Approved' && $purchaseOrder->status !== 'Completed') {
            return redirect()->back()->with('error', 'Hanya PO dengan status Approved yang dapat dibuatkan Goods Receipt.');
        }

        // what is left may be only replacement goods, which are received inside the original GR
        $newDelivery = $purchaseOrder->items->mapWithKeys(fn ($i) => [$i->id => SupplierReturns::newDeliveryQty($i)]);
        $replacementOwed = $purchaseOrder->items->mapWithKeys(fn ($i) => [$i->id => SupplierReturns::replacementOwedOfPoItem((int) $i->id)]);
        if ($newDelivery->sum() <= 0 && $replacementOwed->sum() > 0) {
            return redirect()->back()->with('error', 'Sisa barang PO ini adalah barang pengganti retur. Catat lewat tombol "Catat Barang Pengganti" di GR asal (bagian Retur & Barang Pengganti).');
        }

        return view('erp.goods_receipts.create', compact('purchaseOrder', 'newDelivery', 'replacementOwed'));
    }

    public function store(Request $request, ErpPurchaseOrder $purchaseOrder)
    {
        abort_unless(
            auth()->user()->hasPermission('goods_receipts.create'),
            403,
            'Hanya divisi GA, Logistik, Warehouse atau user dengan izin goods_receipts.create yang dapat membuat Goods Receipt (GR).'
        );

        $purchaseOrder->load(['items.requestFormItem.erpProduct', 'goodsReceipts.items']);

        if ($purchaseOrder->is_gr_completed) {
            return redirect()->back()->with('error', 'Semua barang dalam PO ini sudah diterima lengkap (100% GR Completed).');
        }

        if ($purchaseOrder->status !== 'Approved' && $purchaseOrder->status !== 'Completed') {
            return redirect()->back()->with('error', 'Hanya PO dengan status Approved yang dapat dibuatkan Goods Receipt.');
        }

        $data = $request->validate([
            'date' => 'required|date',
            'supplier_do_no' => 'nullable|string|max:100',
            'sending_contact' => 'nullable|string|max:150',
            'receiving_contact' => 'nullable|string|max:150',
            'remarks' => 'nullable|string',
            'items' => 'required|array',
            'items.*.po_item_id' => 'required|exists:erp_purchase_order_items,id',
            'items.*.delivered_qty' => 'required|numeric|min:0',
            'items.*.received_qty' => 'required|numeric|min:0',
            'items.*.remark' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $gr = new ErpGoodsReceipt();
            $gr->do_no = $this->generateGrNo();
            $gr->erp_purchase_order_id = $purchaseOrder->id;
            $gr->supplier_id = $purchaseOrder->supplier_id;
            $gr->warehouse_id = $purchaseOrder->erp_warehouse_id;
            $gr->date = $data['date'];
            $gr->sending_contact = $data['sending_contact'] ?? ($purchaseOrder->contact_person ?: ($purchaseOrder->supplier?->contact_person ?: 'Vendor Courier'));
            $gr->receiving_contact = $data['receiving_contact'] ?? (auth()->user()->name ?: ($purchaseOrder->warehouse?->pic ?: 'Staff Penerima Gudang'));
            if (\Illuminate\Support\Facades\Schema::hasColumn('erp_goods_receipts', 'supplier_do_no')) {
                $gr->supplier_do_no = $data['supplier_do_no'] ?? null;
            }
            $gr->remarks = $data['remarks'] ?? null;
            $gr->owner_id = auth()->id();
            $gr->status = 'Recorded';
            $gr->save();

            $totalDelivered = 0;
            $totalReceived = 0;
            $linesCreated = 0;

            foreach ($data['items'] as $item) {
                $poItem = \App\Models\Erp\ErpPurchaseOrderItem::find($item['po_item_id']);
                if (!$poItem) continue;

                $delQty = floatval($item['delivered_qty']);
                $recQty = floatval($item['received_qty']);

                // 0/0 berarti baris ini tidak ikut di GR ini (mis. sudah diterima penuh di GR sebelumnya) -> lewati
                if ($delQty <= 0 && $recQty <= 0) {
                    continue;
                }

                // replacement goods of a return are not received here but inside the original GR
                $maxRemaining = SupplierReturns::newDeliveryQty($poItem);
                if ($delQty > $maxRemaining + 0.00001 || $recQty > $maxRemaining + 0.00001) {
                    DB::rollBack();
                    $prodName = $poItem->requestFormItem?->product_name ?: 'Barang';
                    $owed = SupplierReturns::replacementOwedOfPoItem((int) $poItem->id);
                    $hint = $owed > 0 ? ' Sisa '.$this->qty($owed).' adalah barang pengganti retur: catat di GR asal lewat "Catat Barang Pengganti".' : '';
                    return redirect()->back()->withInput()->with('error', "Kuantitas penerimaan untuk {$prodName} ({$this->qty($recQty)}) melebihi sisa PO yang bisa diterima di GR baru ({$this->qty($maxRemaining)}). Tidak dapat disimpan.".$hint);
                }

                $gr->items()->create([
                    'do_detail_no' => $this->generateDoDetailNo(),
                    'erp_purchase_order_item_id' => $poItem->id,
                    'request_form_item_id' => $poItem->request_form_item_id,
                    'delivered_qty' => $delQty,
                    'received_qty' => $recQty,
                    'remark' => $item['remark'] ?? $poItem->remarks,
                ]);

                $totalDelivered += $delQty;
                $totalReceived += $recQty;
                $linesCreated++;
            }

            if ($linesCreated === 0) {
                DB::rollBack();
                return redirect()->back()->withInput()->with('error', 'Tidak ada kuantitas yang diterima. Isi minimal satu baris dengan qty lebih dari 0.');
            }

            $gr->update([
                'total_delivered_qty' => $totalDelivered,
                'total_received_qty' => $totalReceived,
            ]);

            DB::commit();
            return redirect()->route('erp.goods-receipts.show', $gr)->with('success', 'Goods Receipt (DO) berhasil dibuat dan tercatat (Recorded).');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to create Goods Receipt: ' . $e->getMessage());
        }
    }

    /** GR viewers, plus its owner and the GR verifier (Approval Config or `goods_receipts.verify`). */
    private function canViewGr(ErpGoodsReceipt $gr, string ...$alsoPermissions): bool
    {
        foreach (['goods_receipts.view', 'goods_receipts.verify', ...$alsoPermissions] as $permission) {
            if (auth()->user()->hasPermission($permission)) {
                return true;
            }
        }

        return $this->isInvolvedIn([], $gr->owner_id) || $this->isConfiguredVerifier('gr_verification');
    }

    public function show(ErpGoodsReceipt $goodsReceipt)
    {
        abort_unless($this->canViewGr($goodsReceipt), 403);

        $goodsReceipt->load([
            'purchaseOrder',
            'supplier',
            'warehouse',
            'owner',
            'verifiedBy',
            'items.purchaseOrderItem',
            'items.requestFormItem.erpProduct.brand',
            'items.requestFormItem.erpProduct.productModel',
            'items.requestFormItem.erpProduct.uom'
        ]);

        $users = \App\Models\User::all();

        // Retur & Barang Pengganti: returns made from this GR and the replacement receipts inside it
        $goodsReceipt->load(['parentGr', 'supplierReturn']);
        $returns = ErpSupplierReturn::where('erp_goods_receipt_id', $goodsReceipt->id)
            ->with(['items.purchaseOrderItem.requestFormItem', 'replacementReceipts.items', 'replacementReceipts.verifiedBy', 'replacementReceipts.owner'])
            ->orderBy('id')->get();
        $replacementOwed = $returns->mapWithKeys(fn ($r) => [$r->id => SupplierReturns::replacementOwed($r)]);
        // replacement received back per line of this GR (verified receipts only), for the "bersih" figure
        $replacedPerPoItem = [];
        foreach ($returns as $r) {
            foreach (SupplierReturns::replacedByPoItem($r, true) as $poItemId => $qty) {
                $replacedPerPoItem[$poItemId] = ($replacedPerPoItem[$poItemId] ?? 0) + $qty;
            }
        }

        return view('erp.goods_receipts.show', compact('goodsReceipt', 'users', 'returns', 'replacementOwed', 'replacedPerPoItem'));
    }

    public function print(ErpGoodsReceipt $goodsReceipt)
    {
        abort_unless($this->canViewGr($goodsReceipt, 'goods_receipts.print'), 403);

        $goodsReceipt->load([
            'purchaseOrder.warehouse',
            'supplier',
            'warehouse',
            'verifiedBy',
            'owner',
            'items.requestFormItem.erpProduct.productModel',
            'items.purchaseOrderItem'
        ]);

        return view('erp.goods_receipts.print', compact('goodsReceipt'));
    }

    public function receive(Request $request, ErpGoodsReceipt $goodsReceipt)
    {
        $user = auth()->user();
        $grVerifConfig = \App\Models\Erp\ErpApprovalConfig::where('record_type', 'gr_verification')->first();
        
        $isAuthorized = false;
        if ($user->hasRole('superadmin')) {
            $isAuthorized = true;
        } elseif ($grVerifConfig) {
            if ($grVerifConfig->user_id && $user->id == $grVerifConfig->user_id) {
                $isAuthorized = true;
            } elseif ($grVerifConfig->role_id && $grVerifConfig->role && $user->hasRole($grVerifConfig->role->slug)) {
                $isAuthorized = true;
            }
        } else {
            $isAuthorized = $user->hasPermission('goods_receipts.verify');
        }

        abort_unless($isAuthorized, 403, 'Anda tidak memiliki hak akses untuk memverifikasi penerimaan fisik barang (GR) ini.');

        if ($goodsReceipt->status === 'Received') {
            return redirect()->back()->with('error', 'Goods Receipt is already received.');
        }

        // Verifikator selalu user yang sedang login (tidak boleh diisi dari request)
        $verifiedById = $user->id;

        $goodsReceipt->update([
            'status' => 'Received',
            'status_receive_date' => now(),
            'document_complete_date' => now(),
            'verified_by_id' => $verifiedById,
            'verification_timestamp' => now(),
            'remarks' => $request->input('remarks', $goodsReceipt->remarks),
        ]);

        $po = $goodsReceipt->purchaseOrder;
        if ($po) {
            $po->load('items');
            $po->update(['gr' => $po->is_gr_completed]);
            // Completed bila barang lengkap DAN pembayaran sudah lunas (urutan bebas)
            $po->markCompletedIfDone();
        }

        $warehouseId = $goodsReceipt->warehouse_id 
            ?: ($po?->erp_warehouse_id 
                ?: \Illuminate\Support\Facades\DB::table('erp_warehouses')->value('id'));
        $supplierId = $po?->supplier_id;

        foreach ($goodsReceipt->items as $grItem) {
            $rfItem = $grItem->requestFormItem;
            if ($rfItem) {
                $poItem = $grItem->purchaseOrderItem;
                if ($poItem && $poItem->remaining_qty <= 0) {
                    $rfItem->update(['status' => 'Completed']);
                    foreach ($rfItem->purchaseRequestItems as $prItem) {
                        $prItem->update(['status' => 'Completed']);
                    }
                }

                $product = $rfItem->erpProduct;
                $receivedQty = $grItem->received_qty > 0 ? $grItem->received_qty : $grItem->delivered_qty;
                if ($product && ($product->is_physical ?? true) && $warehouseId && $receivedQty > 0) {
                    $stock = \App\Models\Erp\ErpStock::firstOrCreate(
                        [
                            'erp_product_id' => $product->id,
                            'erp_warehouse_id' => $warehouseId,
                            'erp_supplier_id' => $supplierId,
                        ],
                        ['qty_on_hand' => 0]
                    );
                    $stock->increment('qty_on_hand', $receivedQty);
                }
            }
        }

        return redirect()->back()->with('success', 'Goods Receipt / DO successfully verified and marked as Received. Physical inventory stock updated.');
    }

    public function destroy(ErpGoodsReceipt $goodsReceipt)
    {
        if (!auth()->user()->hasRole('superadmin')) {
            return redirect()->back()->with('error', 'Hanya Superadmin yang berhak menghapus Goods Receipt (DO).');
        }

        // Goods that were verified as received stay on record (they are in stock and may
        // already be paid for); only a receipt still waiting for verification can be removed.
        if ($goodsReceipt->status === 'Received') {
            return redirect()->back()->with('error', 'Goods Receipt yang sudah diverifikasi (Received) tidak dapat dihapus. Hanya GR yang masih Recorded yang bisa dihapus.');
        }

        DB::beginTransaction();
        try {
            $po = $goodsReceipt->purchaseOrder;

            $grItems = $goodsReceipt->items()->with(['requestFormItem', 'purchaseOrderItem'])->get();

            $goodsReceipt->items()->delete();
            $goodsReceipt->delete();

            // Baris RF yang sempat 'Completed' oleh GR ini dan kini belum diterima penuh
            // kembali ke 'Ordered' (masih ada di PO, menunggu GR berikutnya)
            foreach ($grItems as $grItem) {
                $rfItem = $grItem->requestFormItem;
                $poItem = $grItem->purchaseOrderItem;
                if ($rfItem && $poItem && $rfItem->status === 'Completed' && $poItem->remaining_qty > 0) {
                    $rfItem->update(['status' => 'Ordered']);
                }
            }

            if ($po) {
                $po->load('items');
                $fullyReceived = $po->is_gr_completed;
                $changes = ['gr' => $fullyReceived];
                // a Completed PO only steps back when it is no longer fully received and paid
                if ($po->status === 'Completed' && !($fullyReceived && $po->payment_closed)) {
                    $changes['status'] = 'Approved';
                }
                $po->update($changes);
            }

            DB::commit();

            $redirectUrl = $po ? route('erp.purchase-orders.show', $po) : route('erp.procurement.dashboard');
            return redirect($redirectUrl)->with('success', 'Goods Receipt (DO) yang belum diverifikasi berhasil dihapus.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Gagal menghapus Goods Receipt: ' . $e->getMessage());
        }
    }

    /**
     * Barang pengganti of an approved "Ganti barang" return, recorded inside the GR the goods
     * were returned from. It is its own receipt (date, surat jalan, qty) linked to the return
     * and the original GR, and goes through the same "Terima Barang" step before stock moves.
     */
    public function storeReplacement(Request $request, ErpSupplierReturn $supplierReturn)
    {
        abort_unless(auth()->user()->hasPermission('goods_receipts.create'), 403);

        $parent = $supplierReturn->goodsReceipt;
        $po = $supplierReturn->purchaseOrder;
        if (!$parent || !$po || !in_array($po->status, ['Approved', 'Completed'], true)) {
            return redirect()->back()->with('error', 'PO dari retur ini tidak aktif, barang pengganti tidak bisa dicatat.');
        }

        $data = $request->validate([
            'date' => 'required|date',
            'supplier_do_no' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:2000',
            'items' => 'required|array',
            'items.*.po_item_id' => 'required|integer',
            'items.*.qty' => 'nullable|numeric|min:0',
        ]);

        return DB::connection('tenant')->transaction(function () use ($data, $supplierReturn, $parent, $po) {
            $return = ErpSupplierReturn::whereKey($supplierReturn->id)->lockForUpdate()->firstOrFail();
            $owed = SupplierReturns::replacementOwed($return);
            if (!$owed) {
                return redirect()->back()->with('error', "Retur {$return->return_no} tidak punya barang pengganti yang masih ditunggu.");
            }

            $lines = [];
            $errors = [];
            foreach ($data['items'] as $i => $row) {
                $qty = (float) ($row['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                $poItemId = (int) $row['po_item_id'];
                $poItem = $po->items()->whereKey($poItemId)->first();
                $max = $owed[$poItemId] ?? 0;
                if (!$poItem || $max <= 0) {
                    $errors["items.$i.qty"] = 'Barang ini tidak ada di retur '.$return->return_no.'.';
                    continue;
                }
                if ($qty > $max + 0.00001) {
                    $errors["items.$i.qty"] = ($poItem->requestFormItem?->product_name ?? 'Barang').' pengganti maksimal '.$this->qty($max).'.';
                    continue;
                }
                $lines[] = [$poItem, $qty];
            }
            if ($errors) {
                throw \Illuminate\Validation\ValidationException::withMessages($errors);
            }
            if (!$lines) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Isi qty barang pengganti minimal satu barang.']);
            }

            $gr = new ErpGoodsReceipt();
            $gr->do_no = $this->generateGrNo();
            $gr->erp_purchase_order_id = $po->id;
            $gr->parent_gr_id = $parent->id;
            $gr->erp_supplier_return_id = $return->id;
            $gr->supplier_id = $po->supplier_id;
            $gr->warehouse_id = $parent->warehouse_id ?: $po->erp_warehouse_id;
            $gr->date = $data['date'];
            $gr->sending_contact = $parent->sending_contact;
            $gr->receiving_contact = auth()->user()->name;
            $gr->supplier_do_no = $data['supplier_do_no'] ?? null;
            $gr->remarks = $data['remarks'] ?? "Barang pengganti retur {$return->return_no}";
            $gr->owner_id = auth()->id();
            $gr->status = 'Recorded';
            $gr->save();

            foreach ($lines as [$poItem, $qty]) {
                $gr->items()->create([
                    'do_detail_no' => $this->generateDoDetailNo(),
                    'erp_purchase_order_item_id' => $poItem->id,
                    'request_form_item_id' => $poItem->request_form_item_id,
                    'delivered_qty' => $qty,
                    'received_qty' => $qty,
                    'remark' => "Pengganti retur {$return->return_no}",
                ]);
            }
            $gr->update(['total_delivered_qty' => collect($lines)->sum(1), 'total_received_qty' => collect($lines)->sum(1)]);

            return redirect()->route('erp.goods-receipts.show', $parent)
                ->with('success', "Barang pengganti retur {$return->return_no} dicatat ({$gr->do_no}). Stok bertambah setelah diklik \"Terima Barang\".");
        });
    }

    private function qty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
    }

    private function generateGrNo()
    {
        $prefix = 'GR-' . now()->format('Y-m') . '-';
        $latest = \App\Models\Erp\ErpGoodsReceipt::where('do_no', 'like', $prefix . '%')
            ->orderBy('do_no', 'desc')
            ->first();
        
        if ($latest) {
            $number = intval(substr($latest->do_no, -5));
            return $prefix . str_pad($number + 1, 5, '0', STR_PAD_LEFT);
        }
        
        return $prefix . '35150';
    }

    private function generateDoDetailNo()
    {
        $prefix = 'DOIN-' . now()->format('Y-m') . '-';
        $latest = \App\Models\Erp\ErpGoodsReceiptItem::where('do_detail_no', 'like', $prefix . '%')
            ->orderBy('do_detail_no', 'desc')
            ->first();
        
        if ($latest) {
            $number = intval(substr($latest->do_detail_no, -6));
            return $prefix . str_pad($number + 1, 6, '0', STR_PAD_LEFT);
        }

        return $prefix . '137041';
    }
}

<?php

namespace App\Services;

use App\Models\Erp\ErpApprovalConfig;
use App\Models\Erp\ErpGoodsReceiptItem;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\ErpPurchaseOrderItem;
use App\Models\Erp\ErpPurchaseOrderRevision;
use App\Models\Erp\ErpSupplierReturn;
use App\Models\Erp\ErpSupplierReturnItem;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Retur ke Supplier. A return is recorded by the warehouse and needs one approval
 * (the user / role set as "supplier_return_approval" in Approval Config, otherwise
 * supplier_returns.approve; superadmin always). Approving it:
 * - takes the goods out of stock (same product + warehouse + supplier row the GR filled),
 * - lowers the received qty of the PO line; with "Ganti barang" the replacement is then
 *   received inside the original GR (a replacement receipt linked to the return),
 * - with "Kurangi PO", also lowers the PO line qty and the PO value (logged as a PO revision;
 *   termins follow and over-payment becomes Saldo Supplier).
 */
class SupplierReturns
{
    public const CONFIG_TYPE = 'supplier_return_approval';

    /**
     * What can still be returned from a GR line: received on it, plus replacement goods
     * received inside that GR (verified replacement receipts of the same PO line), less
     * returns already made (approved or waiting for approval). Returns are made from the
     * original GR only, so a line of a replacement receipt itself returns 0.
     */
    public static function returnable(ErpGoodsReceiptItem $grItem, ?int $exceptReturnId = null): float
    {
        $gr = $grItem->goodsReceipt;
        if ($gr?->parent_gr_id) {
            return 0;
        }
        $lines = self::replacementLines($grItem);
        $replaced = (float) $lines->filter(fn ($line) => $line->goodsReceipt?->status === 'Received')->sum('received_qty');

        $taken = (float) ErpSupplierReturnItem::whereIn('erp_goods_receipt_item_id', $lines->pluck('id')->push($grItem->id))
            ->whereHas('supplierReturn', fn ($q) => $q->whereIn('status', ['Returned', 'Recorded'])
                ->when($exceptReturnId, fn ($q) => $q->where('id', '!=', $exceptReturnId)))
            ->sum('qty');

        return max(0, round((float) $grItem->received_qty + $replaced - $taken, 4));
    }

    /** Verified replacement goods received inside the GR of this line (same PO line). */
    public static function replacementReceivedOfGrItem(ErpGoodsReceiptItem $grItem): float
    {
        return (float) self::replacementLines($grItem)
            ->filter(fn ($line) => $line->goodsReceipt?->status === 'Received')->sum('received_qty');
    }

    /** Lines of the replacement receipts recorded inside the GR of this line, for the same PO line. */
    private static function replacementLines(ErpGoodsReceiptItem $grItem)
    {
        return ErpGoodsReceiptItem::with('goodsReceipt')
            ->where('erp_purchase_order_item_id', $grItem->erp_purchase_order_item_id)
            ->whereHas('goodsReceipt', fn ($q) => $q->where('parent_gr_id', $grItem->erp_goods_receipt_id))
            ->get();
    }

    /**
     * Replacement still owed by the supplier on an approved "Ganti barang" return, per PO line:
     * [po_item_id => qty]. Replacement receipts recorded but not yet verified already count,
     * so the same goods cannot be recorded twice. Returns approved before replacement receipts
     * existed (replacement_legacy) were replaced through ordinary GRs and owe nothing here.
     */
    public static function replacementOwed(ErpSupplierReturn $return): array
    {
        if ($return->follow_up !== 'replace' || $return->status !== 'Returned' || $return->replacement_legacy) {
            return [];
        }
        $returned = $return->items()->get()->groupBy('erp_purchase_order_item_id')->map(fn ($lines) => (float) $lines->sum('qty'));
        $replaced = self::replacedByPoItem($return);

        $owed = [];
        foreach ($returned as $poItemId => $qty) {
            $left = round($qty - ($replaced[$poItemId] ?? 0), 4);
            if ($left > 0.00001) {
                $owed[(int) $poItemId] = $left;
            }
        }

        return $owed;
    }

    /** Replacement qty recorded for a return per PO line (optionally only verified receipts). */
    public static function replacedByPoItem(ErpSupplierReturn $return, bool $receivedOnly = false): array
    {
        return ErpGoodsReceiptItem::whereHas('goodsReceipt', fn ($q) => $q->where('erp_supplier_return_id', $return->id)
                ->when($receivedOnly, fn ($q) => $q->where('status', 'Received')))
            ->get()->groupBy('erp_purchase_order_item_id')
            ->map(fn ($lines) => (float) $lines->sum('received_qty'))->all();
    }

    /**
     * Returns still owed a replacement on one PO line, oldest first: [[return, qty], ...].
     * A delivery that brings replacement and new goods together fills these first.
     */
    public static function owedReturnsOfPoItem(int $poItemId): array
    {
        $owed = [];
        $returns = ErpSupplierReturn::where('follow_up', 'replace')->where('status', 'Returned')->where('replacement_legacy', false)
            ->whereHas('items', fn ($q) => $q->where('erp_purchase_order_item_id', $poItemId))
            ->orderBy('approved_at')->orderBy('id')->get();
        foreach ($returns as $return) {
            $qty = self::replacementOwed($return)[$poItemId] ?? 0;
            if ($qty > 0) {
                $owed[] = [$return, $qty];
            }
        }

        return $owed;
    }

    /** Replacement owed on one PO line across its approved "Ganti barang" returns. */
    public static function replacementOwedOfPoItem(int $poItemId): float
    {
        return (float) ErpSupplierReturn::where('follow_up', 'replace')->where('status', 'Returned')->where('replacement_legacy', false)
            ->whereHas('items', fn ($q) => $q->where('erp_purchase_order_item_id', $poItemId))
            ->get()->sum(fn ($return) => self::replacementOwed($return)[$poItemId] ?? 0);
    }

    /**
     * What an ordinary new GR may still receive on a PO line: the remaining qty less the
     * replacement owed, because replacement goods are received inside the original GR.
     */
    public static function newDeliveryQty(ErpPurchaseOrderItem $poItem): float
    {
        $remaining = (float) $poItem->remaining_qty;

        return max(0, round($remaining - min($remaining, self::replacementOwedOfPoItem((int) $poItem->id)), 4));
    }

    public static function canApprove(User $user): bool
    {
        if ($user->hasRole('superadmin')) {
            return true;
        }
        $config = ErpApprovalConfig::where('record_type', self::CONFIG_TYPE)->first();
        if ($config) {
            return ($config->user_id && (int) $config->user_id === (int) $user->id)
                || ($config->role_id && $config->role && $user->hasRole($config->role->slug));
        }

        return $user->hasPermission('supplier_returns.approve');
    }

    /** Name of who approves returns, for messages. */
    public static function approverName(): string
    {
        $config = ErpApprovalConfig::where('record_type', self::CONFIG_TYPE)->first();

        return $config?->user?->name ?? ($config?->role?->name ?? 'Head of Logistic');
    }

    /** Approve: stock out, PO received qty down, PO reduced when chosen. Call inside a transaction. */
    public static function approve(ErpSupplierReturn $return, ?string $note): void
    {
        $return->load(['items.goodsReceiptItem', 'items.purchaseOrderItem.requestFormItem', 'purchaseOrder']);
        $po = ErpPurchaseOrder::whereKey($return->erp_purchase_order_id)->lockForUpdate()->firstOrFail();

        foreach ($return->items as $item) {
            if ($item->qty > self::returnable($item->goodsReceiptItem, $return->id) + 0.00001) {
                throw ValidationException::withMessages(['items' => ($item->purchaseOrderItem?->requestFormItem?->product_name ?? 'Barang').': qty retur melebihi yang bisa diretur.']);
            }
        }

        // stock out (physical products only, like the GR that put them in)
        foreach ($return->items->groupBy('erp_product_id') as $productId => $lines) {
            $product = $productId ? \App\Models\Erp\ErpProduct::find($productId) : null;
            if (!$product || !($product->is_physical ?? true) || !$return->erp_warehouse_id) {
                continue;
            }
            $qty = (float) $lines->sum('qty');
            $stock = GoodsIssueStock::row($product->id, $return->erp_warehouse_id, $return->supplier_id)->lockForUpdate()->first();
            $onHand = (float) ($stock?->qty_on_hand ?? 0);
            if (!$stock || $onHand + 0.00001 < $qty) {
                throw ValidationException::withMessages(['items' => "Stok {$product->name} di gudang ini tinggal ".self::fmt($onHand).', tidak cukup untuk diretur '.self::fmt($qty).'. Cek apakah barangnya sudah dikeluarkan (Barang Keluar).']);
            }
            $stock->decrement('qty_on_hand', $qty);
        }

        $return->update([
            'status' => 'Returned',
            'approved_by_id' => auth()->id(),
            'approved_at' => now(),
            'approval_note' => $note,
        ]);

        if ($return->follow_up === 'reduce_po') {
            self::reducePo($po, $return);
        }

        // received qty went down: the PO is no longer fully received
        $po->refresh()->load('items');
        foreach ($return->items as $item) {
            if ($item->purchaseOrderItem && $item->purchaseOrderItem->fresh()->remaining_qty > 0) {
                $item->purchaseOrderItem->requestFormItem?->update(['status' => 'Ordered']);
            }
        }
        $po->update(['gr' => $po->is_gr_completed]);
        if ($po->status === 'Completed' && !$po->is_gr_completed) {
            $po->update(['status' => 'Approved']);
        }
        $po->markCompletedIfDone();
    }

    /** "Kurangi PO": the returned qty comes off the PO lines and the PO value; logged as a revision. */
    private static function reducePo(ErpPurchaseOrder $po, ErpSupplierReturn $return): void
    {
        $totalBefore = (float) $po->total_po_amount_with_tax;
        $changed = [];
        foreach ($return->items->groupBy('erp_purchase_order_item_id') as $poItemId => $lines) {
            $poItem = $po->items()->whereKey($poItemId)->first();
            if (!$poItem) {
                continue;
            }
            $oldQty = (float) $poItem->qty;
            $newQty = max(0, round($oldQty - (float) $lines->sum('qty'), 2));
            $base = $newQty * (float) $poItem->unit_cost;
            $tax = $poItem->tax_percent !== null
                ? round($base * (float) $poItem->tax_percent / 100)
                : ($oldQty > 0 ? round((float) $poItem->tax * $newQty / $oldQty) : 0);
            $changed[] = ['name' => $poItem->requestFormItem?->product_name ?? '#'.$poItem->id, 'before' => ['qty' => $oldQty, 'tax' => (float) $poItem->tax], 'after' => ['qty' => $newQty, 'tax' => $tax]];
            $poItem->update(['qty' => $newQty, 'tax' => $tax, 'total_cost' => $base + $tax]);
        }

        $items = $po->items()->get();
        $subtotal = (float) $items->sum(fn ($i) => (float) $i->qty * (float) $i->unit_cost);
        $tax = (float) $items->sum('tax');
        $po->update(['total_po_amount' => $subtotal, 'tax' => $tax, 'total_po_amount_with_tax' => $subtotal + $tax]);
        $po->refresh();

        // budget: the lines hold less now
        $plan = PurchaseOrderBudget::plan($po);
        if ($plan['applies'] && !$plan['errors']) {
            PurchaseOrderBudget::book($po, $plan);
        } else {
            PurchaseOrderBudget::recalculate($po);
        }

        $revisionNo = (int) $po->revision_no + 1;
        if (in_array($po->status, ['Approved', 'Completed'], true)) {
            PurchaseOrderPayments::sync($po, "Rev {$revisionNo}");
        }
        $po->update(['revision_no' => $revisionNo]);
        ErpPurchaseOrderRevision::create([
            'purchase_order_id' => $po->id,
            'revision_no' => $revisionNo,
            'user_id' => auth()->id(),
            'status_before' => $po->status,
            'status_after' => $po->status,
            'total_before' => $totalBefore,
            'total_after' => (float) $po->total_po_amount_with_tax,
            'basis_total' => $po->approved_total,
            'needs_reapproval' => false,
            'changes' => ['header' => [], 'added' => [], 'removed' => [], 'changed' => $changed, 'source' => "Retur {$return->return_no}"],
        ]);
    }

    private static function fmt(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
    }
}

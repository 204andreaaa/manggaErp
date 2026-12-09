<?php

namespace App\Services;

use App\Models\Erp\ErpGoodsIssueItem;
use App\Models\Erp\ErpGoodsReturnItem;
use App\Models\Erp\ErpStock;
use Illuminate\Database\Eloquent\Builder;

/**
 * Stock rows are product + warehouse + supplier. Barang Keluar takes from one row
 * and Pengembalian puts back into the same row.
 */
class GoodsIssueStock
{
    public static function row(int $productId, int $warehouseId, ?int $supplierId): Builder
    {
        return ErpStock::query()
            ->where('erp_product_id', $productId)
            ->where('erp_warehouse_id', $warehouseId)
            ->when($supplierId, fn ($q) => $q->where('erp_supplier_id', $supplierId), fn ($q) => $q->whereNull('erp_supplier_id'));
    }

    /** Qty already promised to Barang Keluar that is recorded but not verified yet. */
    public static function reserved(int $productId, int $warehouseId, ?int $supplierId, ?int $exceptIssueId = null): float
    {
        return (float) ErpGoodsIssueItem::query()
            ->where('erp_product_id', $productId)
            ->when($supplierId, fn ($q) => $q->where('erp_supplier_id', $supplierId), fn ($q) => $q->whereNull('erp_supplier_id'))
            ->whereHas('goodsIssue', fn ($q) => $q->where('status', 'Recorded')
                ->where('erp_warehouse_id', $warehouseId)
                ->when($exceptIssueId, fn ($q) => $q->where('id', '!=', $exceptIssueId)))
            ->sum('qty');
    }

    public static function available(int $productId, int $warehouseId, ?int $supplierId, ?int $exceptIssueId = null): float
    {
        $onHand = (float) (self::row($productId, $warehouseId, $supplierId)->value('qty_on_hand') ?? 0);

        return $onHand - self::reserved($productId, $warehouseId, $supplierId, $exceptIssueId);
    }

    public static function add(int $productId, int $warehouseId, ?int $supplierId, float $qty): void
    {
        $stock = self::row($productId, $warehouseId, $supplierId)->first()
            ?? ErpStock::create([
                'erp_product_id' => $productId,
                'erp_warehouse_id' => $warehouseId,
                'erp_supplier_id' => $supplierId,
                'qty_on_hand' => 0,
            ]);
        $stock->increment('qty_on_hand', $qty);
    }

    /**
     * Replays verified Barang Keluar and Pengembalian on top of stock rebuilt from GRs
     * (erp:sync-stocks). Returns the number of lines applied.
     */
    public static function replay(): int
    {
        $lines = 0;
        ErpGoodsIssueItem::with('goodsIssue')->whereHas('goodsIssue', fn ($q) => $q->where('status', 'Issued'))
            ->each(function (ErpGoodsIssueItem $item) use (&$lines) {
                self::add($item->erp_product_id, $item->goodsIssue->erp_warehouse_id, $item->erp_supplier_id, -$item->qty);
                $lines++;
            });
        ErpGoodsReturnItem::with('issueItem.goodsIssue')->whereHas('goodsReturn', fn ($q) => $q->where('status', 'Received'))
            ->each(function (ErpGoodsReturnItem $item) use (&$lines) {
                $issueItem = $item->issueItem;
                self::add($issueItem->erp_product_id, $issueItem->goodsIssue->erp_warehouse_id, $issueItem->erp_supplier_id, $item->qty);
                $lines++;
            });
        // Retur ke Supplier that were approved took goods out of the GR's stock row
        \App\Models\Erp\ErpSupplierReturnItem::with(['supplierReturn', 'product'])
            ->whereHas('supplierReturn', fn ($q) => $q->where('status', 'Returned'))
            ->whereNotNull('erp_product_id')
            ->each(function (\App\Models\Erp\ErpSupplierReturnItem $item) use (&$lines) {
                $return = $item->supplierReturn;
                if (!$return->erp_warehouse_id || !($item->product?->is_physical ?? true)) {
                    return;
                }
                self::add($item->erp_product_id, $return->erp_warehouse_id, $return->supplier_id, -$item->qty);
                $lines++;
            });

        return $lines;
    }
}

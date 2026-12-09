<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;

class ErpSupplierReturnItem extends Model
{
    protected $connection = 'tenant';
    protected $table = 'erp_supplier_return_items';

    protected $fillable = ['erp_supplier_return_id', 'erp_goods_receipt_item_id', 'erp_purchase_order_item_id', 'erp_product_id', 'qty', 'remark'];

    protected $casts = ['qty' => 'float'];

    public function supplierReturn()
    {
        return $this->belongsTo(ErpSupplierReturn::class, 'erp_supplier_return_id');
    }

    public function goodsReceiptItem()
    {
        return $this->belongsTo(ErpGoodsReceiptItem::class, 'erp_goods_receipt_item_id');
    }

    public function purchaseOrderItem()
    {
        return $this->belongsTo(ErpPurchaseOrderItem::class, 'erp_purchase_order_item_id');
    }

    public function product()
    {
        return $this->belongsTo(ErpProduct::class, 'erp_product_id');
    }

    /** Qty of a GR line sent back (approved returns), optionally also counting returns still waiting for approval. */
    public static function returnedOfGrItem(int $grItemId, bool $includePending = false): float
    {
        return (float) self::where('erp_goods_receipt_item_id', $grItemId)
            ->whereHas('supplierReturn', fn ($q) => $q->whereIn('status', $includePending ? ['Returned', 'Recorded'] : ['Returned']))
            ->sum('qty');
    }

    /** Qty of a PO line sent back (approved returns). */
    public static function returnedOfPoItem(int $poItemId): float
    {
        return (float) self::where('erp_purchase_order_item_id', $poItemId)
            ->whereHas('supplierReturn', fn ($q) => $q->where('status', 'Returned'))
            ->sum('qty');
    }
}

<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;

/** One product line of a Barang Keluar, taken from the stock row of its supplier. */
class ErpGoodsIssueItem extends Model
{
    protected $connection = 'tenant';

    protected $guarded = [];

    protected $casts = ['qty' => 'float'];

    public function goodsIssue()
    {
        return $this->belongsTo(ErpGoodsIssue::class, 'erp_goods_issue_id');
    }

    public function product()
    {
        return $this->belongsTo(ErpProduct::class, 'erp_product_id');
    }

    public function supplier()
    {
        return $this->belongsTo(ErpSupplier::class, 'erp_supplier_id');
    }

    public function returnItems()
    {
        return $this->hasMany(ErpGoodsReturnItem::class, 'erp_goods_issue_item_id');
    }

    /** Returned so far, counting returns not yet verified (they are already promised back). */
    public function returnedQty(bool $receivedOnly = false): float
    {
        return (float) $this->returnItems()
            ->whereHas('goodsReturn', fn ($q) => $receivedOnly ? $q->where('status', 'Received') : $q)
            ->sum('qty');
    }
}

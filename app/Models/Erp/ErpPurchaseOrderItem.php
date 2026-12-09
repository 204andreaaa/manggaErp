<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;

class ErpPurchaseOrderItem extends Model
{
    protected $connection = 'tenant';
    protected $table = 'erp_purchase_order_items';

    protected $fillable = [
        'purchase_order_id',
        'request_form_item_id',
        'budget_plan_detail_id',
        'qty',
        'unit_cost',
        'tax_percent',
        'tax',
        'total_cost',
        'remarks',
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(ErpPurchaseOrder::class, 'purchase_order_id');
    }

    public function requestFormItem()
    {
        return $this->belongsTo(RequestFormItem::class, 'request_form_item_id');
    }

    /** The Budget Plan Detail this line books (set when the PO is submitted, project RF only). */
    public function budgetPlanDetail()
    {
        return $this->belongsTo(BudgetPlanDetail::class, 'budget_plan_detail_id')->withTrashed();
    }

    public function goodsReceiptItems()
    {
        return $this->hasMany(ErpGoodsReceiptItem::class, 'erp_purchase_order_item_id');
    }

    public function getPoDetailNoAttribute()
    {
        $dateStr = $this->created_at ? $this->created_at->format('Y-m') : now()->format('Y-m');
        return 'POIN-' . $dateStr . '-' . str_pad($this->id, 6, '0', STR_PAD_LEFT);
    }

    public function getReceivedQtyAttribute()
    {
        return (float) ErpGoodsReceiptItem::where('erp_purchase_order_item_id', $this->id)
            ->whereHas('goodsReceipt', function($q) {
                $q->whereIn('status', ['Received', 'Recorded', 'Draft', 'received', 'recorded', 'draft']);
            })
            ->sum('received_qty');
    }

    /** Received on goods receipts minus what was returned to the supplier. */
    public function getNetReceivedQtyAttribute(): float
    {
        return max(0, $this->received_qty - ErpSupplierReturnItem::returnedOfPoItem((int) $this->id));
    }

    public function getRemainingQtyAttribute()
    {
        return max(0, (float) $this->qty - $this->net_received_qty);
    }
}


<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;

class RequestFormItem extends Model
{
    protected $connection = 'tenant';
    protected $fillable = [
        'request_form_id',
        'rf_detail_no',
        'wid',
        'area',
        'work_type',
        'work_subtype',
        'vehicle_id',
        'vehicle_cost_type',
        'rental_start_date',
        'rental_end_date',
        'product_id_text',
        'product_name',
        'model',
        'product_description',
        'currency',
        'original_total_cost',
        'actual_cost',
        'remark',
        'qty',
        'qty_fulfilled',
        'date_required',
        'pic',
        'within_budget',
        'unit_cost',
        'status',
    ];

    protected $casts = [
        'qty' => 'decimal:2',
        'qty_fulfilled' => 'decimal:2',
        'date_required' => 'date',
        'rental_start_date' => 'date',
        'rental_end_date' => 'date',
        'within_budget' => 'boolean',
        'original_total_cost' => 'integer',
        'actual_cost' => 'integer',
        'unit_cost' => 'integer',
    ];

    public function requestForm()
    {
        return $this->belongsTo(RequestForm::class);
    }

    public function purchaseRequestItems()
    {
        return $this->hasMany(PurchaseRequestItem::class, 'request_form_item_id');
    }

    /**
     * Qty of this line put on a PR (deleted and cancelled PRs not counted). An RF has one PR; older RFs may
     * have several, so this is the total. A PO line may order up to this much.
     */
    public function prQty(): float
    {
        return (float) $this->purchaseRequestItems()->whereHas('purchaseRequest', fn ($q) => $q->active())->sum('pr_requested_qty');
    }

    /** Qty of this line on POs that are not cancelled. */
    public function activePoQty(): float
    {
        return (float) $this->purchaseOrderItems()->whereHas('purchaseOrder', fn ($q) => $q->where('status', '!=', 'Cancelled'))->sum('qty');
    }

    public function purchaseOrderItems()
    {
        return $this->hasMany(ErpPurchaseOrderItem::class, 'request_form_item_id');
    }

    public function vehicle()
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function erpProduct()
    {
        return $this->belongsTo(ErpProduct::class, 'product_id_text', 'product_code');
    }
}

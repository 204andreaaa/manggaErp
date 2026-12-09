<?php

namespace App\Models\Erp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Saldo Supplier: money paid to a supplier above what its PO now costs. */
class ErpSupplierCredit extends Model
{
    protected $connection = 'tenant';
    protected $table = 'erp_supplier_credits';

    protected $fillable = ['supplier_id', 'erp_purchase_order_id', 'source', 'amount', 'remaining', 'status', 'created_by_id'];

    protected $casts = ['amount' => 'float', 'remaining' => 'float'];

    public function supplier()
    {
        return $this->belongsTo(ErpSupplier::class, 'supplier_id');
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(ErpPurchaseOrder::class, 'erp_purchase_order_id');
    }

    public function settlements()
    {
        return $this->hasMany(ErpSupplierCreditSettlement::class, 'erp_supplier_credit_id')->orderBy('id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /** Open credit of a supplier, in total. */
    public static function openFor(int $supplierId): float
    {
        return (float) self::where('supplier_id', $supplierId)->where('status', 'Open')->sum('remaining');
    }

    /** Take $amount off the credit (refund or offset). */
    public function settle(float $amount): void
    {
        $remaining = round((float) $this->remaining - $amount, 2);
        $this->update(['remaining' => max(0, $remaining), 'status' => $remaining <= 0.005 ? 'Closed' : 'Open']);
    }
}

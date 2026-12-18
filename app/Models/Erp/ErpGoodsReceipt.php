<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class ErpGoodsReceipt extends Model
{
    protected $connection = 'tenant';
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'date' => 'date',
        'document_complete_date' => 'date',
        'status_receive_date' => 'date',
        'verification_timestamp' => 'datetime',
        'bypass_verification' => 'boolean',
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(ErpPurchaseOrder::class, 'erp_purchase_order_id');
    }

    public function supplier()
    {
        return $this->belongsTo(ErpSupplier::class, 'supplier_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(ErpWarehouse::class, 'warehouse_id');
    }

    public function items()
    {
        return $this->hasMany(ErpGoodsReceiptItem::class, 'erp_goods_receipt_id');
    }

    public function verifiedBy()
    {
        return $this->belongsTo(User::class, 'verified_by_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** The GR a replacement receipt (barang pengganti retur) belongs under. */
    public function parentGr()
    {
        return $this->belongsTo(ErpGoodsReceipt::class, 'parent_gr_id');
    }

    /** Replacement receipts recorded inside this GR. */
    public function replacements()
    {
        return $this->hasMany(ErpGoodsReceipt::class, 'parent_gr_id');
    }

    /** The "Ganti barang" return a replacement receipt answers. */
    public function supplierReturn()
    {
        return $this->belongsTo(ErpSupplierReturn::class, 'erp_supplier_return_id');
    }

    public function isReplacement(): bool
    {
        return (bool) $this->erp_supplier_return_id;
    }

    public function getStatusAttribute($value)
    {
        if (empty($value) || strtolower($value) === 'draft') {
            return 'Recorded';
        }
        return $value;
    }
}

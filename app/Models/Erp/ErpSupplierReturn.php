<?php

namespace App\Models\Erp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Retur ke Supplier (RS-): goods of a received GR sent back to the supplier. */
class ErpSupplierReturn extends Model
{
    protected $connection = 'tenant';
    protected $table = 'erp_supplier_returns';

    public const REASONS = ['Rusak', 'Salah spesifikasi', 'Kelebihan kirim', 'Kualitas tidak sesuai', 'Lainnya'];

    public const FOLLOW_UPS = [
        'replace' => 'Ganti barang (supplier kirim pengganti, qty PO tetap)',
        'reduce_po' => 'Kurangi PO (qty dan nilai PO turun)',
    ];

    protected $fillable = [
        'return_no', 'erp_goods_receipt_id', 'erp_purchase_order_id', 'supplier_id', 'erp_warehouse_id', 'date',
        'reason', 'follow_up', 'notes', 'attachment', 'status', 'owner_id', 'approved_by_id', 'approved_at', 'approval_note',
        'replacement_legacy',
    ];

    protected $casts = [
        'date' => 'date',
        'approved_at' => 'datetime',
        'replacement_legacy' => 'boolean',
    ];

    public function items()
    {
        return $this->hasMany(ErpSupplierReturnItem::class, 'erp_supplier_return_id');
    }

    public function goodsReceipt()
    {
        return $this->belongsTo(ErpGoodsReceipt::class, 'erp_goods_receipt_id');
    }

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
        return $this->belongsTo(ErpWarehouse::class, 'erp_warehouse_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    /** Receipts of the replacement goods ("Ganti barang"), recorded inside the original GR. */
    public function replacementReceipts()
    {
        return $this->hasMany(ErpGoodsReceipt::class, 'erp_supplier_return_id');
    }

    public function followUpLabel(): string
    {
        return self::FOLLOW_UPS[$this->follow_up] ?? $this->follow_up;
    }
}

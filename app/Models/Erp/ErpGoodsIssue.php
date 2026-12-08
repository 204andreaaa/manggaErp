<?php

namespace App\Models\Erp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Barang Keluar: goods leave a warehouse for a WID at a location. Stock goes down
 * when it is verified (Recorded -> Issued). What is left comes back as ErpGoodsReturn.
 */
class ErpGoodsIssue extends Model
{
    protected $connection = 'tenant';

    protected $guarded = [];

    protected $casts = [
        'date' => 'date',
        'verified_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(ErpGoodsIssueItem::class, 'erp_goods_issue_id');
    }

    public function returns()
    {
        return $this->hasMany(ErpGoodsReturn::class, 'erp_goods_issue_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(ErpWarehouse::class, 'erp_warehouse_id');
    }

    public function workItem()
    {
        return $this->belongsTo(ErpWorkItem::class, 'work_item_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isIssued(): bool
    {
        return $this->status === 'Issued';
    }
}

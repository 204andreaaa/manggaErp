<?php

namespace App\Models\Erp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Pengembalian: leftover from a Barang Keluar goes back to the same stock row when verified. */
class ErpGoodsReturn extends Model
{
    protected $connection = 'tenant';

    protected $guarded = [];

    protected $casts = [
        'date' => 'date',
        'verified_at' => 'datetime',
    ];

    public function goodsIssue()
    {
        return $this->belongsTo(ErpGoodsIssue::class, 'erp_goods_issue_id');
    }

    public function items()
    {
        return $this->hasMany(ErpGoodsReturnItem::class, 'erp_goods_return_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}

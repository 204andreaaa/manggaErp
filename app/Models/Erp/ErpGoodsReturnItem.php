<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;

class ErpGoodsReturnItem extends Model
{
    protected $connection = 'tenant';

    protected $guarded = [];

    protected $casts = ['qty' => 'float'];

    public function goodsReturn()
    {
        return $this->belongsTo(ErpGoodsReturn::class, 'erp_goods_return_id');
    }

    public function issueItem()
    {
        return $this->belongsTo(ErpGoodsIssueItem::class, 'erp_goods_issue_item_id');
    }
}

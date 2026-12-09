<?php

namespace App\Models\Erp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One edit of a PO made after it went to approval (Rev 1, Rev 2, ...). */
class ErpPurchaseOrderRevision extends Model
{
    protected $connection = 'tenant';
    protected $table = 'erp_purchase_order_revisions';

    protected $fillable = [
        'purchase_order_id', 'revision_no', 'user_id', 'status_before', 'status_after',
        'total_before', 'total_after', 'basis_total', 'needs_reapproval', 'changes',
    ];

    protected $casts = [
        'changes' => 'array',
        'needs_reapproval' => 'boolean',
        'total_before' => 'float',
        'total_after' => 'float',
        'basis_total' => 'float',
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(ErpPurchaseOrder::class, 'purchase_order_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

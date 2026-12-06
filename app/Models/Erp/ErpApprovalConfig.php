<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Role;

class ErpApprovalConfig extends Model
{
    protected $connection = 'tenant';

    protected $table = 'erp_approval_configs';

    /** Workflows whose documents have a customer, so a step may go to that customer's KAM. */
    public const KAM_TYPES = ['request_form', 'purchase_order', 'advance_request', 'expense_declaration'];

    protected $fillable = [
        'record_type',
        'level',
        'name',
        'role_id',
        'user_id',
        'use_customer_kam',
        'min_amount',
        'max_amount',
        'is_project'
    ];

    protected $casts = [
        'use_customer_kam' => 'boolean',
    ];

    /** Steps whose amount range (each end optional) contains $amount. */
    public function scopeForAmount($query, float $amount)
    {
        return $query
            ->where(fn ($q) => $q->whereNull('min_amount')->orWhere('min_amount', '<=', $amount))
            ->where(fn ($q) => $q->whereNull('max_amount')->orWhere('max_amount', '>=', $amount));
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

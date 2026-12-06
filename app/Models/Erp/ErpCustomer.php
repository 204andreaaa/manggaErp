<?php

namespace App\Models\Erp;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A paying customer of this company (PT), with its KAM (Key Account Manager).
 * A customer in use is never deleted, only deactivated.
 */
class ErpCustomer extends Model
{
    protected $connection = 'tenant';

    protected $table = 'erp_customers';

    public const STATUSES = ['active', 'inactive'];

    /**
     * Tenant tables that point at a customer through `customer_id`: table => label.
     * Invoices join this list when they start using customers.
     */
    public const USED_IN = [
        'erp_budget_customers' => 'Budget Customer',
    ];

    public function budgets()
    {
        return $this->hasMany(ErpBudgetCustomer::class, 'customer_id');
    }

    protected $fillable = [
        'customer_code',
        'name',
        'npwp',
        'address',
        'contact_name',
        'contact_phone',
        'contact_email',
        'kam_user_id',
        'status',
    ];

    public function kam()
    {
        return $this->belongsTo(User::class, 'kam_user_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Where this customer is used, e.g. ["Invoice: 3"]; empty when it can be deleted. */
    public function usage(): array
    {
        $found = [];
        foreach (static::USED_IN as $table => $label) {
            if (!Schema::connection('tenant')->hasColumn($table, 'customer_id')) {
                continue;
            }
            $count = DB::connection('tenant')->table($table)->where('customer_id', $this->id)->count();
            if ($count > 0) {
                $found[] = "{$label}: {$count}";
            }
        }

        return $found;
    }
}

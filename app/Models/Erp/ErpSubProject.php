<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A code project (e.g. IFT1). It belongs to one customer's share of a yearly
 * budget (Budget Customer); budget_parent_id follows that share. Older code
 * projects without a customer hang straight off the Budget Parent.
 */
class ErpSubProject extends Model
{
    use SoftDeletes;

    protected $connection = 'tenant';

    protected $fillable = [
        'budget_parent_id',
        'budget_customer_id',
        'sub_project_code',
        'name',
    ];

    public function budgetParent()
    {
        return $this->belongsTo(ErpBudgetParent::class, 'budget_parent_id');
    }

    public function budgetCustomer()
    {
        return $this->belongsTo(ErpBudgetCustomer::class, 'budget_customer_id');
    }

    public function workItems()
    {
        return $this->hasMany(ErpWorkItem::class, 'sub_project_id');
    }

    /**
     * The budget its WIDs draw from: the customer share, or for an older code
     * project without customer, the Budget Parent itself. `available` leaves out
     * `$exceptWorkItemId` (the WID being edited).
     *
     * @return array{label: string, cap: float, used: float, available: float}
     */
    public function budgetPool(?int $exceptWorkItemId = null): array
    {
        if ($budget = $this->budgetCustomer) {
            $cap = (float) $budget->allocated_budget;
            $used = $budget->allocatedToWorkItems($exceptWorkItemId);
            $label = 'Budget Customer '.$budget->label;
        } elseif ($parent = $this->budgetParent) {
            $cap = (float) $parent->total_budget - (float) $parent->budgetCustomers()->sum('allocated_budget');
            $used = $parent->allocatedOut(null, $exceptWorkItemId) - (float) $parent->budgetCustomers()->sum('allocated_budget');
            $label = 'Budget Parent '.$parent->name.' ('.$parent->budget_code.')';
        } else {
            return ['label' => '-', 'cap' => 0.0, 'used' => 0.0, 'available' => 0.0];
        }

        return ['label' => $label, 'cap' => $cap, 'used' => $used, 'available' => max(0, $cap - $used)];
    }

    /** The customer of this code project (through its Budget Customer), if any. */
    public function getCustomerAttribute(): ?ErpCustomer
    {
        return $this->budgetCustomer?->customer;
    }
}

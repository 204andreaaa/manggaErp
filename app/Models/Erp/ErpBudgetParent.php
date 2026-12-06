<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The yearly project budget (e.g. "Budget 2027"). It is shared out to customers
 * (Budget Customer); their code projects and WIDs draw from that share.
 */
class ErpBudgetParent extends Model
{
    use SoftDeletes;

    protected $connection = 'tenant';

    protected $fillable = [
        'budget_code',
        'name',
        'year',
        'total_budget',
        'remaining_budget',
        'status',
    ];

    public function subProjects()
    {
        return $this->hasMany(ErpSubProject::class, 'budget_parent_id');
    }

    public function budgetCustomers()
    {
        return $this->hasMany(ErpBudgetCustomer::class, 'budget_parent_id');
    }

    public function annualBudgetPlans()
    {
        return $this->hasMany(AnnualBudgetPlan::class, 'budget_parent_id');
    }

    /**
     * What has left the yearly budget: the customer shares, plus WIDs of older
     * code projects that have no customer yet (those still draw straight from here).
     */
    public function allocatedOut(?int $exceptBudgetCustomerId = null, ?int $exceptWorkItemId = null): float
    {
        $customers = (float) $this->budgetCustomers()
            ->when($exceptBudgetCustomerId, fn ($q) => $q->where('id', '!=', $exceptBudgetCustomerId))
            ->sum('allocated_budget');

        $legacyWids = (float) ErpWorkItem::whereHas('subProject', fn ($q) => $q->where('budget_parent_id', $this->id)->whereNull('budget_customer_id'))
            ->when($exceptWorkItemId, fn ($q) => $q->where('id', '!=', $exceptWorkItemId))
            ->sum('allocated_budget');

        return $customers + $legacyWids;
    }

    public static function recalculateRemaining(...$ids): void
    {
        foreach (static::whereIn('id', array_filter($ids))->get() as $parent) {
            $parent->update(['remaining_budget' => $parent->total_budget - $parent->allocatedOut()]);
            \App\Helpers\NotificationHelper::pushLive('budget_parent', $parent->id, 'updated');
        }
    }
}

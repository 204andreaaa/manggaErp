<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;

/**
 * One customer's share of a Budget Parent (the yearly budget), e.g. "IFT in
 * Budget 2027". Its code projects (Sub Projects) and their WIDs draw from it:
 * remaining = allocated - what its WIDs got.
 */
class ErpBudgetCustomer extends Model
{
    protected $connection = 'tenant';

    protected $table = 'erp_budget_customers';

    protected $fillable = [
        'budget_parent_id',
        'customer_id',
        'allocated_budget',
        'remaining_budget',
    ];

    protected $casts = [
        'allocated_budget' => 'decimal:2',
        'remaining_budget' => 'decimal:2',
    ];

    public function budgetParent()
    {
        return $this->belongsTo(ErpBudgetParent::class, 'budget_parent_id');
    }

    public function customer()
    {
        return $this->belongsTo(ErpCustomer::class, 'customer_id');
    }

    public function subProjects()
    {
        return $this->hasMany(ErpSubProject::class, 'budget_customer_id');
    }

    /** "Budget 2027 / IFT - PT IFT Indonesia" */
    public function getLabelAttribute(): string
    {
        $parent = $this->budgetParent;
        $customer = $this->customer;

        return trim(($parent?->name ?? '-').' / '.($customer ? $customer->customer_code.' - '.$customer->name : '-'));
    }

    /** What the WIDs under this customer's code projects were given. */
    public function allocatedToWorkItems(?int $exceptWorkItemId = null): float
    {
        return (float) ErpWorkItem::whereHas('subProject', fn ($q) => $q->where('budget_customer_id', $this->id))
            ->when($exceptWorkItemId, fn ($q) => $q->where('id', '!=', $exceptWorkItemId))
            ->sum('allocated_budget');
    }

    public static function recalculateRemaining(...$ids): void
    {
        foreach (static::whereIn('id', array_filter($ids))->get() as $budget) {
            $budget->update(['remaining_budget' => (float) $budget->allocated_budget - $budget->allocatedToWorkItems()]);
        }
    }
}

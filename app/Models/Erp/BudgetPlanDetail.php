<?php

namespace App\Models\Erp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BudgetPlanDetail extends Model
{
    use SoftDeletes;

    protected $connection = 'tenant';
    protected $table = 'erp_budget_plan_details';

    protected $fillable = [
        'code',
        'monthly_budget_plan_id',
        'expense_type_id',
        'is_indirect',
        'amount',
        'total_expense_plan',
        'actual_advance_request',
        'actual_expense_with_advance',
        'actual_expense_without_advance',
        'actual_purchase_order',
        'actual_expense_amount',
        'remaining_budget',
        'description',
    ];

    protected $casts = [
        'is_indirect' => 'boolean',
        'amount' => 'decimal:2',
        'total_expense_plan' => 'decimal:2',
        'actual_advance_request' => 'decimal:2',
        'actual_expense_with_advance' => 'decimal:2',
        'actual_expense_without_advance' => 'decimal:2',
        'actual_purchase_order' => 'decimal:2',
        'actual_expense_amount' => 'decimal:2',
        'remaining_budget' => 'decimal:2',
    ];

    /** Name of the master expense type (jenis biaya). */
    public function getExpenseTypeAttribute(): ?string
    {
        return \App\Models\ExpenseType::nameOf($this->expense_type_id);
    }

    public function monthlyBudgetPlan()
    {
        return $this->belongsTo(MonthlyBudgetPlan::class, 'monthly_budget_plan_id');
    }

    public function advanceRequests()
    {
        return $this->hasMany(AdvanceRequest::class, 'budget_plan_detail_id');
    }

    public function expenseDeclarations()
    {
        return $this->hasMany(ExpenseDeclaration::class, 'budget_plan_detail_id');
    }

    /** PO lines booked on this detail (any PO status; filter by the PO's status). */
    public function purchaseOrderItems()
    {
        return $this->hasMany(ErpPurchaseOrderItem::class, 'budget_plan_detail_id');
    }
}

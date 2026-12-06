<?php

namespace App\Models\Erp;

use App\Models\Department;
use App\Models\ExpenseType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** One department's budget for one expense type in one year (Anggaran Departemen). */
class ErpDepartmentBudget extends Model
{
    protected $connection = 'tenant';

    protected $table = 'erp_department_budgets';

    protected $fillable = ['department_id', 'year', 'expense_type_id', 'amount', 'updated_by_id'];

    protected $casts = ['amount' => 'decimal:2'];

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function expenseType()
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }
}

<?php

namespace App\Services;

use App\Http\Controllers\Erp\DepartmentSpendingController;
use App\Models\Department;
use App\Models\Erp\ErpDepartmentBudget;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\RequestForm;
use App\Models\ExpenseType;
use App\Models\User;

/**
 * Anggaran Departemen: budget per department / year / expense type, against what
 * the department's non project POs (Approved / Completed, by PO date, expense
 * type of their RF) spent. Only ever a warning on the RF, never a block.
 */
class DepartmentBudget
{
    public const PERMISSION = 'department_budgets.manage';

    /** Departments this user may enter a budget for: all for superadmin/admin, else their own. */
    public static function manageableDepartments(User $user)
    {
        if ($user->hasRole(['superadmin', 'admin'])) {
            return Department::where('status', 'active')->orderBy('name')->get();
        }
        if (!$user->hasPermission(self::PERMISSION)) {
            return collect();
        }
        $own = Department::forUser($user);

        return $own ? collect([$own]) : collect();
    }

    public static function canManage(User $user, int $departmentId): bool
    {
        return self::manageableDepartments($user)->contains('id', $departmentId);
    }

    /** Spent per expense type id for a department in a year: [typeId => amount]. */
    public static function spentByType(int $departmentId, int $year): array
    {
        return ErpPurchaseOrder::query()
            ->join('request_forms', 'request_forms.id', '=', 'erp_purchase_orders.request_form_id')
            ->where('request_forms.record_type', 'non_project')
            ->where('request_forms.department_id', $departmentId)
            ->whereIn('erp_purchase_orders.status', DepartmentSpendingController::SPENT_PO_STATUSES)
            ->whereYear('erp_purchase_orders.date', $year)
            ->groupBy('request_forms.expense_type_id')
            ->selectRaw('request_forms.expense_type_id as type_id, SUM(erp_purchase_orders.total_po_amount_with_tax) as spent')
            ->pluck('spent', 'type_id')->map(fn ($v) => (float) $v)->all();
    }

    /** Budget per expense type id for a department in a year: [typeId => amount]. */
    public static function budgetByType(int $departmentId, int $year): array
    {
        return ErpDepartmentBudget::where('department_id', $departmentId)->where('year', $year)
            ->pluck('amount', 'expense_type_id')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * The warning for a non project RF, or null when there is nothing to say (project
     * RF, no department or expense type, or the RF fits):
     * ['type' => name, 'department' => name, 'year' => int, 'budget' => ?float, 'spent' => float, 'remaining' => ?float, 'amount' => float]
     * (budget null = no budget entered for that type).
     */
    public static function warningFor(RequestForm $rf): ?array
    {
        if ($rf->record_type !== 'non_project' || !$rf->department_id || !$rf->expense_type_id || in_array($rf->status, ['Cancelled', 'Completed'], true)) {
            return null;
        }
        $year = (int) ($rf->rf_date?->format('Y') ?? now()->year);
        $budget = self::budgetByType($rf->department_id, $year)[$rf->expense_type_id] ?? null;
        $spent = self::spentByType($rf->department_id, $year)[$rf->expense_type_id] ?? 0.0;
        $amount = (float) $rf->total_amount;
        if ($budget !== null && $spent + $amount <= $budget + 0.005) {
            return null;
        }

        return [
            'type' => ExpenseType::nameOf($rf->expense_type_id) ?? '-',
            'department' => Department::find($rf->department_id)?->name ?? $rf->department_name ?? '-',
            'year' => $year,
            'budget' => $budget,
            'spent' => $spent,
            'remaining' => $budget === null ? null : $budget - $spent,
            'amount' => $amount,
        ];
    }

    /** The warning as one sentence. */
    public static function message(array $w): string
    {
        $money = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
        if ($w['budget'] === null) {
            return "Departemen {$w['department']} belum punya anggaran {$w['type']} {$w['year']}. RF tetap bisa diproses.";
        }

        return "Anggaran {$w['type']} {$w['department']} {$w['year']}: {$money($w['budget'])}, terpakai {$money($w['spent'])}, sisa {$money($w['remaining'])}; RF ini {$money($w['amount'])} sehingga melebihi anggaran. RF tetap bisa diproses.";
    }
}

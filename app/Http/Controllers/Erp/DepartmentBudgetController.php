<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Erp\ErpDepartmentBudget;
use App\Models\ExpenseType;
use App\Services\DepartmentBudget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Anggaran Departemen. A division head (department_budgets.manage) enters the
 * budget of their own department per year and expense type; superadmin/admin
 * any department. Holders of department_spending.view (Finance, CEO) look.
 */
class DepartmentBudgetController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $manageable = DepartmentBudget::manageableDepartments($user);
        $canViewAll = $user->hasPermission('department_spending.view');
        abort_unless($manageable->isNotEmpty() || $canViewAll, 403, 'Halaman ini untuk head divisi (departemen sendiri) atau pemegang akses Pengeluaran Departemen. Pastikan departemen Anda terisi di data karyawan.');

        $departments = $canViewAll ? Department::where('status', 'active')->orderBy('name')->get()->merge($manageable)->unique('id')->sortBy('name')->values() : $manageable;
        $department = $departments->firstWhere('id', (int) $request->query('department_id')) ?? $departments->first();
        $year = preg_match('/^\d{4}$/', (string) $request->query('year')) ? (int) $request->query('year') : now()->year;

        $budget = $department ? DepartmentBudget::budgetByType($department->id, $year) : [];
        $spent = $department ? DepartmentBudget::spentByType($department->id, $year) : [];
        // active types, plus inactive ones that still have a budget or spending this year
        $types = ExpenseType::orderBy('id')->get()
            ->filter(fn ($t) => $t->status === 'active' || isset($budget[$t->id]) || isset($spent[$t->id]))->values();

        return view('erp.department_budgets.index', [
            'departments' => $departments,
            'department' => $department,
            'year' => $year,
            'types' => $types,
            'budget' => $budget,
            'spent' => $spent,
            'canEdit' => $department && DepartmentBudget::canManage($user, $department->id),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'department_id' => ['required', 'integer'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'amounts' => ['array'],
            'amounts.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ], ['amounts.*.numeric' => 'Anggaran harus angka.', 'amounts.*.min' => 'Anggaran tidak boleh minus.']);
        abort_unless(DepartmentBudget::canManage($request->user(), (int) $data['department_id']), 403, 'Anda hanya bisa mengisi anggaran departemen Anda sendiri.');

        $typeIds = ExpenseType::pluck('id')->all();
        DB::connection('tenant')->transaction(function () use ($data, $typeIds, $request) {
            foreach ($data['amounts'] ?? [] as $typeId => $amount) {
                if (!in_array((int) $typeId, $typeIds, true)) {
                    continue;
                }
                $keys = ['department_id' => (int) $data['department_id'], 'year' => (int) $data['year'], 'expense_type_id' => (int) $typeId];
                if ($amount === null || $amount === '') {
                    ErpDepartmentBudget::where($keys)->delete();
                } else {
                    ErpDepartmentBudget::updateOrCreate($keys, ['amount' => $amount, 'updated_by_id' => $request->user()->id]);
                }
            }
        });

        return redirect()->route('erp.department-budgets.index', ['department_id' => $data['department_id'], 'year' => $data['year']])
            ->with('success', 'Anggaran departemen disimpan.');
    }
}

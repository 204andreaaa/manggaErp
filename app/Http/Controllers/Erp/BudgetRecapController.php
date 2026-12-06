<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\ErpBudgetParent;
use App\Models\ExpenseType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Finance's budget tree on one page: Budget Parent (yearly) -> customer share ->
 * code project (Sub Project) -> WID -> expense type, with plan / used / left.
 * Display only; every number comes from the stored budget figures.
 */
class BudgetRecapController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('budget_parents.view'), 403);

        $years = ErpBudgetParent::whereNotNull('year')->distinct()->orderByDesc('year')->pluck('year');
        $year = $request->filled('year') ? (int) $request->query('year') : ($years->first() ?? null);
        if ($request->query('year') === 'all') {
            $year = null;
        }

        $parents = ErpBudgetParent::query()
            ->when($year, fn ($q) => $q->where('year', $year))
            ->when($request->filled('budget_parent_id'), fn ($q) => $q->where('id', (int) $request->query('budget_parent_id')))
            ->with([
                'budgetCustomers.customer.kam:id,name',
                'subProjects' => fn ($q) => $q->orderBy('sub_project_code'),
                'subProjects.workItems' => fn ($q) => $q->orderBy('wid_code'),
            ])
            ->orderByDesc('year')->orderBy('name')
            ->get();

        // plan / used / left per WID and expense type, from every Budget Plan Detail under the WID
        $widIds = $parents->flatMap(fn ($p) => $p->subProjects->flatMap(fn ($sp) => $sp->workItems->pluck('id')))->all();
        $types = $widIds === [] ? collect() : DB::connection('tenant')->table('erp_budget_plan_details as d')
            ->join('erp_monthly_budget_plans as m', 'm.id', '=', 'd.monthly_budget_plan_id')
            ->join('erp_annual_budget_plans as a', 'a.id', '=', 'm.annual_budget_plan_id')
            ->whereNull('d.deleted_at')->whereNull('m.deleted_at')->whereNull('a.deleted_at')
            ->whereIn('a.work_item_id', $widIds)
            ->groupBy('a.work_item_id', 'd.expense_type_id')
            ->selectRaw('a.work_item_id, d.expense_type_id, SUM(d.total_expense_plan) plan, SUM(d.actual_expense_amount) actual, SUM(d.remaining_budget) remaining')
            ->get()
            ->groupBy('work_item_id');

        return view('erp.budget.recap', [
            'parents' => $parents,
            'types' => $types,
            'typeNames' => ExpenseType::cached()->pluck('name', 'id'),
            'years' => $years,
            'year' => $year,
            'allParents' => ErpBudgetParent::orderByDesc('year')->orderBy('name')->get(['id', 'name', 'year']),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Erp;

use App\Helpers\NotificationHelper;
use App\Http\Controllers\Controller;
use App\Models\Erp\ErpBudgetCustomer;
use App\Models\Erp\ErpBudgetParent;
use App\Models\Erp\ErpCustomer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * A customer's share of a Budget Parent (yearly budget), managed from the Budget
 * Parent page or from the Budget Customer list, with the budget_parents.* permissions. The shares together may not
 * exceed the yearly total, and a share may not drop below what its WIDs got.
 */
class BudgetCustomerController extends Controller
{
    private function authorizeTo(string $action): void
    {
        abort_unless(auth()->user()->hasPermission("budget_parents.{$action}") || auth()->user()->hasPermission("budgets.{$action}"), 403);
    }

    /** Every customer share of every Budget Parent, with a form that picks the Budget Parent itself. */
    public function index(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('budget_parents.view') || auth()->user()->hasPermission('budgets.view'), 403);

        $shares = ErpBudgetCustomer::query()
            ->with(['budgetParent:id,name,budget_code,year', 'customer.kam:id,name'])
            ->withCount('subProjects')
            ->when($request->filled('budget_parent_id'), fn ($q) => $q->where('budget_parent_id', (int) $request->query('budget_parent_id')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', (int) $request->query('customer_id')))
            ->get()
            ->sortBy([fn ($a, $b) => ($b->budgetParent?->year ?? 0) <=> ($a->budgetParent?->year ?? 0), fn ($a, $b) => strcmp((string) $a->budgetParent?->name, (string) $b->budgetParent?->name), fn ($a, $b) => strcmp((string) $a->customer?->name, (string) $b->customer?->name)])
            ->values();

        return view('erp.budget_customers.index', [
            'shares' => $shares,
            'parents' => ErpBudgetParent::orderByDesc('year')->orderBy('name')->get(['id', 'name', 'budget_code', 'year', 'status', 'total_budget', 'remaining_budget']),
            'customers' => ErpCustomer::orderBy('name')->get(['id', 'customer_code', 'name', 'status']),
            'canShare' => auth()->user()->hasPermission('budget_parents.update') || auth()->user()->hasPermission('budgets.update'),
        ]);
    }

    /** Add a share from the Budget Customer list: the Budget Parent comes from the form. */
    public function add(Request $request)
    {
        $this->authorizeTo('update');

        $request->validate(['budget_parent_id' => ['required', 'integer', Rule::exists('tenant.erp_budget_parents', 'id')]],
            ['budget_parent_id.required' => 'Pilih Budget Parent.']);

        return $this->store($request, ErpBudgetParent::findOrFail((int) $request->input('budget_parent_id')));
    }

    public function store(Request $request, ErpBudgetParent $budgetParent)
    {
        $this->authorizeTo('update');

        $data = $request->validate([
            'customer_id' => ['required', 'integer',
                Rule::exists('tenant.erp_customers', 'id')->where('status', 'active'),
                Rule::unique('tenant.erp_budget_customers', 'customer_id')->where('budget_parent_id', $budgetParent->id)],
            'allocated_budget' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ], [
            'customer_id.exists' => 'Pilih customer yang aktif.',
            'customer_id.unique' => 'Customer ini sudah punya jatah di Budget Parent ini.',
        ]);

        return DB::connection('tenant')->transaction(function () use ($budgetParent, $data) {
            $budgetParent = ErpBudgetParent::lockForUpdate()->findOrFail($budgetParent->id);
            if ($error = $this->parentShortfall($budgetParent, (float) $data['allocated_budget'])) {
                return back()->withInput()->with('error', $error);
            }

            $budget = $budgetParent->budgetCustomers()->create([
                'customer_id' => $data['customer_id'],
                'allocated_budget' => $data['allocated_budget'],
                'remaining_budget' => $data['allocated_budget'],
            ]);
            ErpBudgetParent::recalculateRemaining($budgetParent->id);
            NotificationHelper::pushLive('budget_parent', $budgetParent->id, 'updated');

            return back()->with('success', 'Jatah '.$budget->customer->name.' ditambahkan.');
        });
    }

    public function update(Request $request, ErpBudgetCustomer $budgetCustomer)
    {
        $this->authorizeTo('update');

        $data = $request->validate([
            'allocated_budget' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);
        $amount = (float) $data['allocated_budget'];

        return DB::connection('tenant')->transaction(function () use ($budgetCustomer, $amount) {
            $parent = ErpBudgetParent::lockForUpdate()->findOrFail($budgetCustomer->budget_parent_id);

            $given = $budgetCustomer->allocatedToWorkItems();
            if ($amount + 0.005 < $given) {
                return back()->with('error', 'Jatah '.$budgetCustomer->customer?->name.' tidak boleh lebih kecil dari yang sudah dialokasikan ke WID (Rp '.number_format($given, 0, ',', '.').').');
            }
            if ($error = $this->parentShortfall($parent, $amount, $budgetCustomer->id)) {
                return back()->with('error', $error);
            }

            $budgetCustomer->update(['allocated_budget' => $amount]);
            ErpBudgetCustomer::recalculateRemaining($budgetCustomer->id);
            ErpBudgetParent::recalculateRemaining($parent->id);
            NotificationHelper::pushLive('budget_parent', $parent->id, 'updated');

            return back()->with('success', 'Jatah '.$budgetCustomer->customer?->name.' diperbarui.');
        });
    }

    public function destroy(ErpBudgetCustomer $budgetCustomer)
    {
        $this->authorizeTo('update');

        if ($count = $budgetCustomer->subProjects()->count()) {
            return back()->with('error', "Jatah {$budgetCustomer->customer?->name} masih dipakai {$count} Sub Project. Pindahkan atau hapus Sub Project-nya dulu.");
        }

        $parentId = $budgetCustomer->budget_parent_id;
        $budgetCustomer->delete();
        ErpBudgetParent::recalculateRemaining($parentId);
        NotificationHelper::pushLive('budget_parent', $parentId, 'updated');

        return back()->with('success', 'Jatah customer dihapus, nilainya kembali ke Budget Parent.');
    }

    /** Message when `$amount` (for a new share or `$exceptId`) does not fit in what the yearly budget has left. */
    private function parentShortfall(ErpBudgetParent $parent, float $amount, ?int $exceptId = null): ?string
    {
        $available = (float) $parent->total_budget - $parent->allocatedOut($exceptId);
        if ($amount <= $available + 0.005) {
            return null;
        }

        return 'Jatah melebihi sisa '.$parent->name.': total Rp '.number_format((float) $parent->total_budget, 0, ',', '.')
            .', sisa yang bisa dibagi Rp '.number_format(max(0, $available), 0, ',', '.')
            .', diminta Rp '.number_format($amount, 0, ',', '.').'.';
    }
}

<?php

namespace App\Http\Controllers\Erp;

use App\Helpers\NotificationHelper;
use App\Http\Controllers\Controller;
use App\Models\Erp\ErpSubProject;
use App\Models\Erp\ErpBudgetCustomer;
use App\Models\Erp\ErpBudgetParent;
use App\Services\WorkItemUsage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ErpSubProjectController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->hasPermission('sub_projects.view') || auth()->user()->hasPermission('budgets.view'), 403);
        // every customer share (Budget Parent / customer) a code project can belong to
        $budgetCustomers = ErpBudgetCustomer::with(['budgetParent', 'customer'])->get()
            ->sortBy(fn ($b) => ($b->budgetParent?->name ?? '').'|'.($b->customer?->name ?? ''))->values();

        return view('erp.sub_projects.index', compact('budgetCustomers'));
    }

    public function datatable(Request $r)
    {
        abort_unless(auth()->user()->hasPermission('sub_projects.view') || auth()->user()->hasPermission('budgets.view'), 403);
        $columns = ['id', 'budget_parent_id', 'budget_customer_id', 'sub_project_code', 'name', 'updated_at'];

        $draw        = (int) $r->input('draw', 1);
        $start       = (int) $r->input('start', 0);
        $length      = (int) $r->input('length', 10);
        $orderColIdx = (int) $r->input('order.0.column', 0);
        $orderDir    = $r->input('order.0.dir', 'asc') === 'desc' ? 'desc' : 'asc';
        $orderCol    = $columns[$orderColIdx] ?? 'id';
        $search      = trim((string) $r->input('search.value', ''));

        $base = ErpSubProject::with(['budgetParent', 'budgetCustomer.customer']);

        $recordsTotal = (clone $base)->count();

        if ($search !== '') {
            $base->where(function($q) use ($search){
                $q->where('sub_project_code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhereHas('budgetParent', function($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('budgetCustomer.customer', function($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")->orWhere('customer_code', 'like', "%{$search}%");
                  });
            });
        }

        $recordsFiltered = (clone $base)->count();

        $rows = $base->orderBy($orderCol, $orderDir)
            ->skip($start)->take($length)->get()
            ->map(function ($c, $i) use ($start) {
                $editBtn = (auth()->user()->hasPermission('sub_projects.update') || auth()->user()->hasPermission('budgets.update'))
                    ? '<button class="btn btn-sm btn-warning text-white me-1" onclick="openEdit('.$c->id.',\''.$c->budget_customer_id.'\','.js_attr($c->sub_project_code).','.js_attr($c->name).')"><i class="bx bx-edit-alt"></i></button>'
                    : '';

                $deleteBtn = (auth()->user()->hasPermission('sub_projects.delete') || auth()->user()->hasPermission('budgets.delete'))
                    ? '<button class="btn btn-sm btn-danger" onclick="deleteItem('.$c->id.')"><i class="bx bx-trash"></i></button>'
                    : '';

                return [
                    'rownum'           => $start + $i + 1,
                    'budget_parent'    => $c->budgetParent
                        ? '<a href="'.e(route('erp.budget-parents.show', $c->budgetParent)).'">'.e($c->budgetParent->name).'</a>'
                        : '-',
                    'customer'         => $c->customer ? e($c->customer->customer_code.' - '.$c->customer->name) : '<span class="text-muted">-</span>',
                    'sub_project_code' => '<a class="fw-semibold text-nowrap" href="'.e(route('erp.sub-projects.show', $c)).'">'.e($c->sub_project_code).'</a>',
                    'name'             => e($c->name),
                    'actions'          => '<div class="text-center">'.$editBtn.$deleteBtn.'</div>',
                ];
            });

        return response()->json([
            'draw'            => $draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $rows,
        ]);
    }

    public function show(ErpSubProject $subProject)
    {
        abort_unless(auth()->user()->hasPermission('sub_projects.view') || auth()->user()->hasPermission('budgets.view'), 403);

        $subProject->load(['budgetParent', 'budgetCustomer.customer.kam']);
        $workItems = $subProject->workItems()->with('subProject')->orderBy('wid_code')->get();
        $usage = WorkItemUsage::for($workItems);

        return view('erp.sub_projects.show', compact('subProject', 'workItems', 'usage'));
    }

    public function store(Request $r)
    {
        abort_unless(auth()->user()->hasPermission('sub_projects.create') || auth()->user()->hasPermission('budgets.create'), 403);

        $data = $r->validate([
            'budget_customer_id' => ['required', 'exists:tenant.erp_budget_customers,id'],
            'sub_project_code'   => ['required', 'max:50', Rule::unique('tenant.erp_sub_projects', 'sub_project_code')],
            'name'               => ['required', 'max:255'],
        ], ['budget_customer_id.required' => 'Pilih Budget Customer (Budget Parent / customer) code project ini.']);
        $data['budget_parent_id'] = ErpBudgetCustomer::findOrFail($data['budget_customer_id'])->budget_parent_id;

        $project = ErpSubProject::create($data);

        NotificationHelper::pushLive('sub_project', $project->id, 'created');

        return response()->json(['success' => 'Sub Project created successfully']);
    }

    public function update(Request $r, $id)
    {
        abort_unless(auth()->user()->hasPermission('sub_projects.update') || auth()->user()->hasPermission('budgets.update'), 403);
        $project = ErpSubProject::findOrFail($id);

        $data = $r->validate([
            'budget_customer_id' => ['required', 'exists:tenant.erp_budget_customers,id'],
            'sub_project_code'   => ['required', 'max:50', Rule::unique('tenant.erp_sub_projects', 'sub_project_code')->ignore($project->id)],
            'name'               => ['required', 'max:255'],
        ], ['budget_customer_id.required' => 'Pilih Budget Customer (Budget Parent / customer) code project ini.']);
        $target = ErpBudgetCustomer::with(['budgetParent', 'customer'])->findOrFail($data['budget_customer_id']);
        $data['budget_parent_id'] = $target->budget_parent_id;

        // moving to another customer share: its WIDs must fit in what that share has left
        if ((int) $project->budget_customer_id !== (int) $target->id) {
            $wids = (float) $project->workItems()->sum('allocated_budget');
            $available = (float) $target->allocated_budget - $target->allocatedToWorkItems();
            if ($wids > $available + 0.005) {
                return response()->json(['message' => 'WID Sub Project ini sudah dialokasikan Rp '.number_format($wids, 0, ',', '.')
                    .', sedangkan sisa jatah '.$target->label.' hanya Rp '.number_format(max(0, $available), 0, ',', '.')
                    .'. Naikkan jatah customer itu dulu.'], 422);
            }
        }

        $oldParentId = $project->budget_parent_id;
        $oldBudgetCustomerId = $project->budget_customer_id;
        $project->update($data);
        ErpBudgetCustomer::recalculateRemaining($oldBudgetCustomerId, $project->budget_customer_id);
        ErpBudgetParent::recalculateRemaining($oldParentId, $project->budget_parent_id);

        NotificationHelper::pushLive('sub_project', $project->id, 'updated');

        return response()->json(['success' => 'Sub Project updated successfully']);
    }

    public function destroy($id)
    {
        abort_unless(auth()->user()->hasPermission('sub_projects.delete') || auth()->user()->hasPermission('budgets.delete'), 403);
        $project = ErpSubProject::findOrFail($id);
        $project->delete();
        ErpBudgetCustomer::recalculateRemaining($project->budget_customer_id);
        ErpBudgetParent::recalculateRemaining($project->budget_parent_id);

        NotificationHelper::pushLive('sub_project', $project->id, 'deleted');

        return response()->json(['success' => 'Sub Project deleted successfully']);
    }
}

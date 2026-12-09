<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\BudgetLookup;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Master Area & Work Type of the Annual Budget Plan: one list for every
 * company, managed by the superadmin. A value in use keeps its name and is
 * never deleted, only deactivated.
 */
class BudgetLookupController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeSuperadmin($request);

        $kind = array_key_exists($request->query('kind'), BudgetLookup::KINDS) ? $request->query('kind') : BudgetLookup::AREA;

        return view('erp.budget_lookups.index', [
            'kind' => $kind,
            'items' => BudgetLookup::where('kind', $kind)->orderBy('name')->get(),
            'counts' => BudgetLookup::selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeSuperadmin($request);

        $data = $this->validated($request);
        BudgetLookup::create($data);

        return redirect()->route('erp.budget-lookups.index', ['kind' => $data['kind']])
            ->with('success', BudgetLookup::KINDS[$data['kind']]." {$data['name']} ditambahkan.");
    }

    public function update(Request $request, BudgetLookup $budgetLookup)
    {
        $this->authorizeSuperadmin($request);

        $data = $this->validated($request, $budgetLookup);
        $back = redirect()->route('erp.budget-lookups.index', ['kind' => $budgetLookup->kind]);
        if ($data['name'] !== $budgetLookup->name && ($usage = $budgetLookup->usage())) {
            return $back->withInput()->with('error', "{$budgetLookup->name} sudah dipakai (".implode('; ', $usage).'), jadi namanya tidak bisa diganti. Nonaktifkan lalu tambah nama baru.');
        }

        $budgetLookup->update($data);

        return $back->with('success', BudgetLookup::KINDS[$budgetLookup->kind]." {$budgetLookup->name} diperbarui.");
    }

    public function destroy(Request $request, BudgetLookup $budgetLookup)
    {
        $this->authorizeSuperadmin($request);

        $back = redirect()->route('erp.budget-lookups.index', ['kind' => $budgetLookup->kind]);
        if ($usage = $budgetLookup->usage()) {
            return $back->with('error', "{$budgetLookup->name} sudah dipakai (".implode('; ', $usage).'), jadi tidak bisa dihapus. Nonaktifkan saja.');
        }

        $budgetLookup->delete();

        return $back->with('success', BudgetLookup::KINDS[$budgetLookup->kind]." {$budgetLookup->name} dihapus.");
    }

    private function validated(Request $request, ?BudgetLookup $item = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $kind = $item?->kind ?? $request->input('kind');

        $data = $request->validate([
            'kind' => [$item ? 'nullable' : 'required', Rule::in(array_keys(BudgetLookup::KINDS))],
            'name' => ['required', 'string', 'max:150',
                Rule::unique('master.budget_lookups', 'name')->where('kind', $kind)->ignore($item?->id)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ], [
            'name.unique' => 'Nama ini sudah ada di daftar.',
        ]);
        $data['kind'] = $kind;

        return $data;
    }

    private function authorizeSuperadmin(Request $request): void
    {
        abort_unless($request->user()?->hasRole('superadmin'), 403);
    }
}

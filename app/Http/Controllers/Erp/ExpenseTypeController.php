<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\ExpenseType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Master Jenis Biaya: one list for every company, managed by the superadmin.
 * A type in use is never deleted, only deactivated. The OTHER type ("Other
 * Expense", whose kasbon may be declared under any type) keeps its code and
 * stays active.
 */
class ExpenseTypeController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeSuperadmin($request);

        return view('erp.expense_types.index', [
            'types' => ExpenseType::orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeSuperadmin($request);

        $data = $this->validated($request);
        ExpenseType::create($data);

        return back()->with('success', "Jenis biaya {$data['name']} ditambahkan.");
    }

    public function update(Request $request, ExpenseType $expenseType)
    {
        $this->authorizeSuperadmin($request);

        $data = $this->validated($request, $expenseType);
        if ($expenseType->isOther()) {
            if ($data['code'] !== ExpenseType::OTHER || $data['status'] !== 'active') {
                return back()->withInput()->with('error', "Kode {$expenseType->code} dipakai aturan kasbon (boleh dideklarasikan ke jenis lain), jadi kodenya tidak bisa diganti dan tidak bisa dinonaktifkan. Namanya boleh diganti.");
            }
        }

        $expenseType->update($data);

        return back()->with('success', "Jenis biaya {$expenseType->name} diperbarui.");
    }

    public function destroy(Request $request, ExpenseType $expenseType)
    {
        $this->authorizeSuperadmin($request);

        if ($expenseType->isOther()) {
            return back()->with('error', "Jenis biaya {$expenseType->name} dipakai aturan kasbon, jadi tidak bisa dihapus.");
        }
        if ($usage = $expenseType->usage()) {
            return back()->with('error', "Jenis biaya {$expenseType->name} sudah dipakai (".implode('; ', $usage).'), jadi tidak bisa dihapus. Nonaktifkan saja.');
        }

        $expenseType->delete();

        return back()->with('success', "Jenis biaya {$expenseType->name} dihapus.");
    }

    private function validated(Request $request, ?ExpenseType $type = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_\-]+$/', Rule::unique('master.expense_types', 'code')->ignore($type?->id)],
            'name' => ['required', 'string', 'max:100', Rule::unique('master.expense_types', 'name')->ignore($type?->id)],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ], [
            'code.regex' => 'Kode hanya huruf, angka, garis bawah (_) atau tanda minus (-).',
            'code.unique' => 'Kode ini sudah dipakai jenis biaya lain.',
            'name.unique' => 'Nama ini sudah dipakai jenis biaya lain.',
        ]);
        $data['code'] = strtoupper(trim($data['code']));
        $data['name'] = trim($data['name']);

        return $data;
    }

    private function authorizeSuperadmin(Request $request): void
    {
        abort_unless($request->user()?->hasRole('superadmin'), 403);
    }
}

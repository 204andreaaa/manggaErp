<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\ErpCustomer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Master Customer of the open company (PT): code, name, NPWP, address, contact
 * and KAM. Permissions customers.view / create / update / delete. A customer in
 * use is never deleted, only deactivated.
 */
class CustomerController extends Controller
{
    private function authorizeTo(string $action): void
    {
        abort_unless(auth()->user()->hasPermission("customers.{$action}"), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeTo('view');

        $status = in_array($request->query('status'), ErpCustomer::STATUSES, true) ? $request->query('status') : ($request->query('status') === 'all' ? 'all' : 'active');

        $customers = ErpCustomer::with('kam:id,name')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->query('q').'%';
                $q->where(fn ($w) => $w->where('customer_code', 'like', $term)->orWhere('name', 'like', $term)
                    ->orWhere('npwp', 'like', $term)->orWhere('contact_name', 'like', $term));
            })
            ->orderBy('name')
            ->get();

        // KAM choices: active users, plus a KAM already set who has since been deactivated
        $kamIds = ErpCustomer::whereNotNull('kam_user_id')->pluck('kam_user_id')->all();
        $users = User::where(fn ($q) => $q->where('status', 'active')->orWhereIn('id', $kamIds))
            ->orderBy('name')->get(['id', 'name', 'status']);

        return view('erp.customers.index', [
            'customers' => $customers,
            'users' => $users,
            'status' => $status,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeTo('create');

        $customer = ErpCustomer::create($this->validated($request));

        // the quick add on the invoice form picks the new customer at once
        if ($request->wantsJson()) {
            return response()->json(['customer' => $customer->only(['id', 'customer_code', 'name', 'npwp', 'address'])], 201);
        }

        return back()->with('success', "Customer {$customer->name} ditambahkan.");
    }

    public function update(Request $request, ErpCustomer $customer)
    {
        $this->authorizeTo('update');

        $customer->update($this->validated($request, $customer));

        return back()->with('success', "Customer {$customer->name} diperbarui.");
    }

    public function destroy(ErpCustomer $customer)
    {
        $this->authorizeTo('delete');

        if ($usage = $customer->usage()) {
            return back()->with('error', "Customer {$customer->name} sudah dipakai (".implode('; ', $usage).'), jadi tidak bisa dihapus. Nonaktifkan saja.');
        }

        $customer->delete();

        return back()->with('success', "Customer {$customer->name} dihapus.");
    }

    private function validated(Request $request, ?ErpCustomer $customer = null): array
    {
        $data = $request->validate([
            'customer_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_\-]+$/', Rule::unique('tenant.erp_customers', 'customer_code')->ignore($customer?->id)],
            'name' => ['required', 'string', 'max:150'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'kam_user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'status' => ['required', Rule::in(ErpCustomer::STATUSES)],
        ], [
            'customer_code.regex' => 'Kode hanya huruf, angka, garis bawah (_) atau tanda minus (-).',
            'customer_code.unique' => 'Kode ini sudah dipakai customer lain.',
            'contact_email.email' => 'Email kontak tidak valid.',
            'kam_user_id.required' => 'Pilih KAM customer ini (approval KAM dokumen project dikirim ke dia).',
        ]);
        $data['customer_code'] = strtoupper(trim($data['customer_code']));
        $data['name'] = trim($data['name']);

        return $data;
    }
}

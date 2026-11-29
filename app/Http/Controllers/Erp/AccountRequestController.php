<?php

namespace App\Http\Controllers\Erp;

use App\Helpers\NotificationHelper;
use App\Http\Controllers\Controller;
use App\Models\AccountRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * HRD asks IT for an employee's login account and company email; IT (users.create)
 * makes the account from the employee data, or rejects the request with a reason.
 */
class AccountRequestController extends Controller
{
    /** HRD submits a request from the employee page. */
    public function store(Request $request, Employee $employee)
    {
        abort_unless(AccountRequest::canRequest($request->user()), 403);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        if ($error = self::cannotRequestFor($employee)) {
            return back()->with('error', $error);
        }

        self::submit($employee, $request->user(), $data['notes'] ?? null);

        return back()->with('success', 'Pengajuan akun untuk '.$employee->name.' sudah dikirim ke IT.');
    }

    /** Why a create request cannot be made for this employee, or null when it can. */
    public static function cannotRequestFor(Employee $employee): ?string
    {
        if ($employee->user_id) {
            return 'Karyawan ini sudah punya akun login.';
        }
        if ($employee->status !== 'active') {
            return 'Karyawan ini tidak aktif.';
        }
        if (AccountRequest::where('employee_id', $employee->id)->where('status', 'pending')->exists()) {
            return 'Masih ada pengajuan akun yang menunggu IT.';
        }

        return null;
    }

    /** Saves the request and tells IT (superadmin and admin). */
    public static function submit(Employee $employee, User $requester, ?string $notes): AccountRequest
    {
        $accountRequest = AccountRequest::create([
            'employee_id' => $employee->id,
            'type' => 'create',
            'status' => 'pending',
            'notes' => $notes,
            'requested_by' => $requester->id,
        ]);

        NotificationHelper::notifyAdmins(
            'account_request',
            'Pengajuan akun baru',
            $requester->name.' mengajukan akun login & email perusahaan untuk '.$employee->name.'.',
            route('erp.account-requests.show', $accountRequest),
            'account_request',
            $accountRequest->id
        );

        return $accountRequest;
    }

    public function index(Request $request)
    {
        abort_unless(AccountRequest::canProcess($request->user()), 403);

        $status = $request->query('status', 'pending');
        $requests = AccountRequest::with('employee.project', 'requester', 'processor', 'user')
            ->when(in_array($status, ['pending', 'done', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->latest('id')->get();
        $counts = AccountRequest::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('erp.account_requests.index', compact('requests', 'status', 'counts'));
    }

    public function show(Request $request, AccountRequest $accountRequest)
    {
        abort_unless(AccountRequest::canProcess($request->user()), 403);
        $accountRequest->load('employee.project', 'requester', 'processor', 'user');
        $employee = $accountRequest->employee;
        $me = $request->user();

        return view('erp.account_requests.show', [
            'accountRequest' => $accountRequest,
            'employee' => $employee,
            'roles' => Role::orderBy('name')->get(['slug', 'name'])
                ->reject(fn ($r) => $r->slug === 'superadmin' && ! $me->hasRole('superadmin')),
            'suggestedRole' => $this->suggestedRole($employee),
            'projects' => $me->hasRole('superadmin')
                ? Project::orderBy('name')->get()
                : $me->projects()->orderBy('name')->get(),
            'suggestedUsername' => $this->suggestedUsername($employee),
        ]);
    }

    /** IT makes the account; it is linked to the employee and the company email is saved on both. */
    public function complete(Request $request, AccountRequest $accountRequest)
    {
        $me = $request->user();
        abort_unless(AccountRequest::canProcess($me), 403);
        abort_unless($accountRequest->isPending(), 422, 'Pengajuan ini sudah diproses.');

        $employee = $accountRequest->employee;
        if ($employee->user_id) {
            return back()->with('error', 'Karyawan ini sudah punya akun login.');
        }

        $manageable = $me->hasRole('superadmin') ? Project::pluck('id') : $me->projects()->pluck('projects.id');
        $data = $request->validate([
            'username' => ['required', 'alpha_dash', 'max:150', 'unique:master.users,username'],
            'email' => ['required', 'email', 'max:190', 'unique:master.users,email'],
            'phone' => ['nullable', 'string', 'max:20', 'unique:master.users,phone'],
            'password' => ['required', 'confirmed', 'min:6'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'exists:master.roles,slug'],
            'projects' => ['required', 'array', 'min:1'],
            'projects.*' => ['integer', Rule::in($manageable->all())],
        ], [
            'projects.required' => 'Pilih minimal satu perusahaan yang boleh dibuka.',
            'roles.required' => 'Pilih minimal satu role.',
        ]);

        if (in_array('superadmin', $data['roles'], true) && ! $me->hasRole('superadmin')) {
            throw ValidationException::withMessages(['roles' => 'Hanya superadmin yang boleh memberikan role superadmin.']);
        }

        $user = DB::connection('master')->transaction(function () use ($data, $employee, $accountRequest, $me) {
            $user = User::create([
                'name' => $employee->name,
                'username' => $data['username'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'position' => $employee->position,
                'status' => 'active',
                'password' => Hash::make($data['password']),
            ]);
            $user->roles()->sync(Role::whereIn('slug', $data['roles'])->pluck('id'));
            $user->projects()->sync($data['projects']);

            $employee->update(['user_id' => $user->id, 'email' => $data['email']]);
            $accountRequest->update([
                'status' => 'done', 'user_id' => $user->id,
                'processed_by' => $me->id, 'processed_at' => now(),
            ]);

            return $user;
        });

        if ($accountRequest->requested_by) {
            NotificationHelper::send(
                $accountRequest->requested_by, 'account_request_done', 'Akun sudah dibuat',
                'Akun '.$employee->name.' sudah dibuat IT (username: '.$user->username.', email: '.$user->email.').',
                route('erp.hr.employees.show', $employee), 'account_request', $accountRequest->id
            );
        }

        return redirect()->route('erp.account-requests.index')
            ->with('success', 'Akun '.$user->username.' dibuat dan tersambung ke karyawan '.$employee->name.'. Sampaikan password ke karyawan secara langsung.');
    }

    public function reject(Request $request, AccountRequest $accountRequest)
    {
        abort_unless(AccountRequest::canProcess($request->user()), 403);
        abort_unless($accountRequest->isPending(), 422, 'Pengajuan ini sudah diproses.');
        $data = $request->validate(['reject_reason' => ['required', 'string', 'max:2000']]);

        $accountRequest->update([
            'status' => 'rejected', 'reject_reason' => $data['reject_reason'],
            'processed_by' => $request->user()->id, 'processed_at' => now(),
        ]);

        if ($accountRequest->requested_by) {
            NotificationHelper::send(
                $accountRequest->requested_by, 'account_request_rejected', 'Pengajuan akun ditolak',
                'Pengajuan akun '.$accountRequest->employee->name.' ditolak IT: '.$data['reject_reason'],
                route('erp.hr.employees.show', $accountRequest->employee), 'account_request', $accountRequest->id
            );
        }

        return redirect()->route('erp.account-requests.index')->with('success', 'Pengajuan ditolak dan HRD sudah diberi tahu.');
    }

    /** Role usually given to the employee's department; none for Executive (CEO / admins are given by hand). */
    private function suggestedRole(Employee $employee): ?string
    {
        $code = Department::where('name', $employee->department)->value('code');
        if (! $code || $code === 'EXEC') {
            return null;
        }
        $slugs = Department::ROLE_DEPARTMENT_CODES[$code] ?? [];

        return Role::whereIn('slug', $slugs)->get(['slug'])
            ->sortBy(fn ($r) => array_search($r->slug, $slugs, true))->first()?->slug;
    }

    /** First name, like the existing accounts (andrea, bram); a number is added when taken. */
    private function suggestedUsername(Employee $employee): string
    {
        $parts = preg_split('/\s+/', strtolower(trim(preg_replace('/[^A-Za-z ]/', '', $employee->name))));
        $base = array_values(array_filter($parts))[0] ?? 'user';
        $username = $base;
        for ($i = 2; User::where('username', $username)->exists(); $i++) {
            $username = $base.$i;
        }

        return $username;
    }
}

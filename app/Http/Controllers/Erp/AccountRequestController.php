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
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'projects' => ['nullable', 'array'],
            'projects.*' => ['integer', 'exists:master.projects,id'],
        ]);

        if ($error = self::cannotRequestFor($employee)) {
            return back()->with('error', $error);
        }

        self::submit($employee, $request->user(), $data['notes'] ?? null, $data['projects'] ?? []);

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
        if (AccountRequest::where('employee_id', $employee->id)->where('type', 'create')->where('status', 'pending')->exists()) {
            return 'Masih ada pengajuan akun yang menunggu IT.';
        }

        return null;
    }

    /** Why the old (inactive) account of an active employee cannot be asked back, or null. */
    public static function cannotReactivate(Employee $employee): ?string
    {
        if ($employee->status !== 'active') {
            return 'Karyawan ini belum aktif.';
        }
        if (! $employee->user || $employee->user->status === 'active') {
            return 'Karyawan ini tidak punya akun nonaktif.';
        }
        if (AccountRequest::where('employee_id', $employee->id)->where('type', 'reactivate')->where('status', 'pending')->exists()) {
            return 'Pengajuan aktifkan akun masih menunggu IT.';
        }

        return null;
    }

    /**
     * HRD takes back someone who left: the finished period is kept in the work history and
     * the same employee record (NIK, documents, history) becomes active again. HRD can ask IT
     * at once for the login account: the old one switched back on, or a new one.
     */
    public function rehire(Request $request, Employee $employee)
    {
        $me = $request->user();
        abort_unless(AccountRequest::canRequest($me), 403);
        if ($employee->status === 'active') {
            return back()->with('error', 'Karyawan ini masih aktif.');
        }

        $data = $request->validate([
            'join_date' => ['required', 'date'],
            'employment_status' => ['required', Rule::in(['permanent', 'contract', 'internship', 'freelance', 'probation'])],
            'end_contract_date' => ['nullable', 'date', 'after_or_equal:join_date'],
            'department' => ['required', 'string', Rule::exists('master.departments', 'name')->where('status', 'active')],
            'position' => ['required', 'string', 'max:100'],
            'request_account' => ['nullable', 'boolean'],
            'account_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::connection('master')->transaction(function () use ($employee, $data, $me) {
            \App\Models\EmployeeEmploymentPeriod::create([
                'employee_id' => $employee->id, 'join_date' => $employee->join_date, 'exit_date' => $employee->exit_date,
                'exit_status' => $employee->status, 'exit_reason' => $employee->exit_reason,
                'position' => $employee->position, 'department' => $employee->department,
                'employment_status' => $employee->employment_status, 'recorded_by' => $me->id,
            ]);
            $employee->update([
                'status' => 'active', 'exit_date' => null, 'exit_reason' => null,
                'join_date' => $data['join_date'], 'end_contract_date' => $data['end_contract_date'] ?? null,
                'employment_status' => $data['employment_status'],
                'department' => $data['department'], 'position' => $data['position'],
            ]);
        });

        $message = $employee->name.' aktif kembali per '.\Illuminate\Support\Carbon::parse($data['join_date'])->format('d M Y').'.';
        if (! empty($data['request_account'])) {
            $employee->refresh();
            if ($employee->user_id && self::cannotReactivate($employee) === null) {
                self::submitReactivate($employee, $me, $data['account_notes'] ?? null);
                $message .= ' Pengajuan aktifkan akun lama sudah dikirim ke IT.';
            } elseif (! $employee->user_id && self::cannotRequestFor($employee) === null) {
                self::submit($employee, $me, $data['account_notes'] ?? null);
                $message .= ' Pengajuan akun login & email perusahaan sudah dikirim ke IT.';
            }
        }

        return back()->with('success', $message);
    }

    /** HRD asks IT to switch the employee's old account back on (button on the employee page). */
    public function requestReactivate(Request $request, Employee $employee)
    {
        abort_unless(AccountRequest::canRequest($request->user()), 403);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        if ($error = self::cannotReactivate($employee)) {
            return back()->with('error', $error);
        }
        self::submitReactivate($employee, $request->user(), $data['notes'] ?? null);

        return back()->with('success', 'Pengajuan aktifkan akun '.$employee->user->username.' sudah dikirim ke IT.');
    }

    public static function submitReactivate(Employee $employee, User $requester, ?string $notes): AccountRequest
    {
        $accountRequest = AccountRequest::create([
            'employee_id' => $employee->id, 'type' => 'reactivate', 'status' => 'pending',
            'notes' => $notes, 'requested_by' => $requester->id,
        ]);

        NotificationHelper::notifyAdmins(
            'account_request', 'Pengajuan aktifkan akun',
            $requester->name.' mengajukan agar akun '.$employee->user->username.' ('.$employee->name.') diaktifkan kembali.',
            route('erp.account-requests.show', $accountRequest), 'account_request', $accountRequest->id
        );

        return $accountRequest;
    }

    /** Why HRD cannot mark this employee as leaving, or null when it can. */
    public static function cannotExit(Employee $employee): ?string
    {
        if ($employee->status !== 'active') {
            return 'Karyawan ini sudah tidak aktif.';
        }
        if (AccountRequest::where('employee_id', $employee->id)->where('type', 'deactivate')->where('status', 'pending')->exists()) {
            return 'Pengajuan nonaktif akun masih menunggu IT.';
        }

        return null;
    }

    /**
     * HRD marks an employee as leaving (resign / terminated). With an active login account
     * IT is asked to deactivate it and the employee status changes when IT does; without
     * one HRD's entry takes effect at once.
     */
    public function exit(Request $request, Employee $employee)
    {
        $me = $request->user();
        abort_unless(AccountRequest::canRequest($me), 403);
        $data = $request->validate([
            'exit_status' => ['required', Rule::in(['resigned', 'terminated'])],
            'exit_date' => ['required', 'date'],
            'exit_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($error = self::cannotExit($employee)) {
            return back()->with('error', $error);
        }

        if ($employee->user && $employee->user->status === 'active') {
            $accountRequest = AccountRequest::create([
                'employee_id' => $employee->id, 'type' => 'deactivate', 'status' => 'pending',
                'notes' => $data['exit_reason'] ?? null, 'exit_status' => $data['exit_status'],
                'exit_date' => $data['exit_date'], 'requested_by' => $me->id,
            ]);
            NotificationHelper::notifyAdmins(
                'account_request', 'Pengajuan nonaktif akun',
                $me->name.' mengajukan penonaktifan akun '.$employee->user->username.' ('.$employee->name.'), '
                    .Employee::STATUS_LABELS[$data['exit_status']].' per '.\Illuminate\Support\Carbon::parse($data['exit_date'])->format('d M Y').'.',
                route('erp.account-requests.show', $accountRequest), 'account_request', $accountRequest->id
            );

            return back()->with('success', 'Pengajuan nonaktif akun '.$employee->name.' sudah dikirim ke IT. Status karyawan berubah setelah IT memproses.');
        }

        DB::connection('master')->transaction(function () use ($employee, $data, $me) {
            $employee->update([
                'status' => $data['exit_status'], 'exit_date' => $data['exit_date'], 'exit_reason' => $data['exit_reason'] ?? null,
            ]);
            // an account still waiting to be made is no longer needed
            AccountRequest::where('employee_id', $employee->id)->where('type', 'create')->where('status', 'pending')->update([
                'status' => 'rejected', 'reject_reason' => 'Karyawan keluar sebelum akun dibuat.',
                'processed_by' => $me->id, 'processed_at' => now(),
            ]);
        });

        return back()->with('success', $employee->name.' ditandai '.$employee->statusLabel().'.');
    }

    /** Saves the request and tells IT (superadmin and admin). */
    public static function submit(Employee $employee, User $requester, ?string $notes, array $projects = []): AccountRequest
    {
        // the company of the employee's contract is always asked for
        $projects = collect($projects)->push($employee->project_id)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $accountRequest = AccountRequest::create([
            'employee_id' => $employee->id,
            'type' => 'create',
            'status' => 'pending',
            'notes' => $notes,
            'requested_projects' => $projects,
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
            'requestedProjects' => Project::whereIn('id', $accountRequest->requested_projects ?: [])->orderBy('name')->get(),
        ]);
    }

    /** IT makes the account; it is linked to the employee and the company email is saved on both. */
    public function complete(Request $request, AccountRequest $accountRequest)
    {
        $me = $request->user();
        abort_unless(AccountRequest::canProcess($me), 403);
        abort_unless($accountRequest->isPending(), 422, 'Pengajuan ini sudah diproses.');

        if ($accountRequest->type === 'deactivate') {
            return $this->completeExit($accountRequest, $me);
        }
        if ($accountRequest->type === 'reactivate') {
            return $this->completeReactivate($request, $accountRequest, $me);
        }

        $employee = $accountRequest->employee;
        if ($employee->status !== 'active') {
            return back()->with('error', 'Karyawan ini sudah tidak aktif.');
        }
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
            $user->syncRolesLogged(Role::whereIn('slug', $data['roles'])->pluck('id')->all());
            $user->syncProjectsLogged($data['projects']);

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

    /** IT switches the old account back on, with a new company email or password when needed. */
    private function completeReactivate(Request $request, AccountRequest $accountRequest, User $me)
    {
        $employee = $accountRequest->employee;
        $user = $employee->user;
        if (! $user || $employee->status !== 'active') {
            return back()->with('error', 'Karyawan ini tidak aktif atau tidak punya akun.');
        }

        $data = $request->validate([
            'email' => ['required', 'email', 'max:190', Rule::unique('master.users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', 'min:6'],
        ]);

        DB::connection('master')->transaction(function () use ($data, $user, $employee, $accountRequest, $me) {
            $user->update(array_filter([
                'status' => 'active',
                'email' => $data['email'],
                'password' => filled($data['password'] ?? null) ? Hash::make($data['password']) : null,
            ]));
            $employee->update(['email' => $data['email']]);
            $accountRequest->update(['status' => 'done', 'user_id' => $user->id, 'processed_by' => $me->id, 'processed_at' => now()]);
        });

        if ($accountRequest->requested_by) {
            NotificationHelper::send(
                $accountRequest->requested_by, 'account_request_done', 'Akun sudah diaktifkan kembali',
                'Akun '.$employee->name.' sudah aktif lagi (username: '.$user->username.', email: '.$data['email'].').',
                route('erp.hr.employees.show', $employee), 'account_request', $accountRequest->id
            );
        }

        return redirect()->route('erp.account-requests.index')
            ->with('success', 'Akun '.$user->username.' aktif kembali.'.(filled($data['password'] ?? null) ? ' Sampaikan password baru ke karyawan secara langsung.' : ''));
    }

    /** IT deactivates the account; the employee then gets HRD's exit status and date. */
    private function completeExit(AccountRequest $accountRequest, User $me)
    {
        $employee = $accountRequest->employee;
        $user = $employee->user;

        DB::connection('master')->transaction(function () use ($accountRequest, $employee, $user, $me) {
            $user?->update(['status' => 'inactive']);
            $employee->update([
                'status' => $accountRequest->exit_status ?: 'resigned',
                'exit_date' => $accountRequest->exit_date,
                'exit_reason' => $accountRequest->notes,
            ]);
            $accountRequest->update(['status' => 'done', 'user_id' => $user?->id, 'processed_by' => $me->id, 'processed_at' => now()]);
        });

        if ($accountRequest->requested_by) {
            NotificationHelper::send(
                $accountRequest->requested_by, 'account_request_done', 'Akun sudah dinonaktifkan',
                'Akun '.($user?->username ?? '-').' ('.$employee->name.') sudah dinonaktifkan IT; status karyawan: '.$employee->fresh()->statusLabel().'.',
                route('erp.hr.employees.show', $employee), 'account_request', $accountRequest->id
            );
        }

        return redirect()->route('erp.account-requests.index')
            ->with('success', 'Akun '.($user?->username ?? '-').' dinonaktifkan dan '.$employee->name.' tercatat '.$employee->fresh()->statusLabel().'.');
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
                $accountRequest->requested_by, 'account_request_rejected', 'Pengajuan ditolak',
                'Pengajuan '.strtolower(AccountRequest::TYPE_LABELS[$accountRequest->type] ?? 'akun').' untuk '.$accountRequest->employee->name.' ditolak IT: '.$data['reject_reason'],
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

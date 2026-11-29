<?php

namespace App\Http\Controllers\Erp;

use App\Helpers\NotificationHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use App\Models\Employee;
use App\Models\Department;
use App\Models\Project;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Exports\UsersExport;
use Maatwebsite\Excel\Facades\Excel;

class UserController extends Controller
{
    protected function ensureCanManageUsers(string $permission = 'users.view')
    {
        $me = auth()->user();

        if (!$me || !$me->hasPermission($permission)) {
            abort(403);
        }

        return $me;
    }

    /**
     * Hanya superadmin yang boleh memberi/mencabut role superadmin.
     */
    protected function ensureCanAssignRoles(User $me, $roleSlugs, ?User $target = null): void
    {
        if ($me->hasRole('superadmin')) {
            return;
        }

        $hadSuperadmin = $target ? $target->hasRole('superadmin') : false;
        if (collect($roleSlugs)->contains('superadmin') !== $hadSuperadmin) {
            throw ValidationException::withMessages([
                'roles' => 'Hanya superadmin yang boleh memberikan atau mencabut role superadmin.',
            ]);
        }
    }

    /**
     * Akun superadmin hanya boleh diubah/dihapus oleh superadmin.
     */
    protected function canTouchUser(User $me, User $target): bool
    {
        return $me->hasRole('superadmin') || !$target->hasRole('superadmin');
    }

    public function index()
    {
        $me = $this->ensureCanManageUsers('users.view');
        $query = User::on('master')->with(['roles', 'employee', 'projects'])->orderBy('id');
        $users = $query->get();

        $warehouses = collect();
        $allRoles = Role::orderBy('name')->get(['id', 'name', 'slug']);
        $departments = Department::where('status', 'active')->orderBy('name')->get(['id', 'code', 'name']);
        $projects = $this->manageableProjects($me);
        $currentProjectId = (int) session('project_id');
        // a new account belongs to an employee HRD already entered and who has none yet
        $availableEmployees = Employee::on('master')->with('project')->whereNull('user_id')
            ->where('status', 'active')->orderBy('name')->get();

        return view('erp.users.index', compact('users', 'warehouses', 'allRoles', 'departments', 'me', 'projects', 'currentProjectId', 'availableEmployees'));
    }

    /** Projects whose access this admin may hand out: all for a superadmin, otherwise their own. */
    protected function manageableProjects(User $me)
    {
        return $me->hasRole('superadmin')
            ? Project::orderBy('name')->get(['id', 'name', 'is_active'])
            : $me->projects()->orderBy('name')->get(['projects.id', 'projects.name', 'projects.is_active']);
    }

    /**
     * Sets which projects `$user` may open. Only projects the admin manages are touched;
     * access to other projects is left as it was.
     */
    protected function syncProjectAccess(User $me, User $user, array $selectedIds): void
    {
        $manageable = $this->manageableProjects($me)->pluck('id')->map(fn ($id) => (int) $id);
        $selected = collect($selectedIds)->map(fn ($id) => (int) $id)->intersect($manageable);
        $untouched = $user->projects()->pluck('projects.id')->map(fn ($id) => (int) $id)->diff($manageable);

        $user->projects()->sync($untouched->merge($selected)->unique()->values()->all());
    }

    public function store(Request $request)
    {
        $me = $this->ensureCanManageUsers('users.create');
        // accounts come from HRD's request (menu Pengajuan Akun); creating one here
        // directly is the superadmin's way out for urgent cases
        abort_unless($me->hasRole('superadmin'), 403, 'Akun baru dibuat lewat Pengajuan Akun dari HRD.');
        $isWarehouse = $me->hasRole('warehouse');

        $data = $request->validate([
            'employee_id'  => ['required', Rule::exists('master.employees', 'id')->whereNull('user_id')->where('status', 'active')],
            'username'     => ['required','alpha_dash','max:150','unique:master.users,username'],
            'email'        => ['required','email','max:190','unique:master.users,email'],
            'phone'        => ['nullable','string','max:20','unique:master.users,phone'],
            'signature'    => ['nullable','image','mimes:jpg,jpeg,png,webp','max:2048'],
            'password'     => ['required','confirmed','min:6'],
            'roles'        => ['array','min:1'],
            'roles.*'      => ['string','exists:master.roles,slug'],
            'projects'     => ['nullable','array'],
            'projects.*'   => ['integer','exists:master.projects,id'],
            'status'       => ['required', Rule::in(['active','inactive'])],
        ]);

        $roleSlugs = collect($data['roles'] ?? []);

        if ($isWarehouse) {
            $roleSlugs = collect(['sales']);
            $data['warehouse_id'] = $me->warehouse_id;
        } else {
            $needsWarehouse = $roleSlugs->contains(fn ($s) => in_array($s, ['warehouse','sales'], true));

            if ($needsWarehouse) {
                $request->validate([
                    
                ]);
            } else {
                $data['warehouse_id'] = null;
            }
        }

        $this->ensureCanAssignRoles($me, $roleSlugs);

        $roleIds = Role::whereIn('slug', $roleSlugs)->pluck('id')->all();

        $signaturePath = replace_uploaded_file(
            null,
            $request->file('signature') ?? null,
            'signatures',
            'public'
        );

        $employee = Employee::on('master')->findOrFail($data['employee_id']);
        $payload = collect($data)->only([
            'username','email','phone','warehouse_id','status'
        ])->toArray();
        $payload['name'] = $employee->name;
        $payload['position'] = $employee->position;

        $payload['password'] = Hash::make($data['password']);

        if ($signaturePath) {
            $payload['signature_path'] = $signaturePath;
        }

        $projectIds = $request->has('projects') ? ($data['projects'] ?? []) : null;

        $user = DB::transaction(function () use ($me, $payload, $roleIds, $employee, $projectIds) {
            $user = User::create($payload);
            $user->roles()->sync($roleIds);

            if ($projectIds !== null) {
                $this->syncProjectAccess($me, $user, $projectIds);
            } else {
                // nothing picked: the project being worked in, so the user can log in right away
                $projectId = session('project_id') ?? Project::where('is_active', true)->value('id');
                if ($projectId) {
                    $user->projects()->syncWithoutDetaching([$projectId]);
                }
            }

            // the account joins the employee HRD entered; an open request for it is done
            $employee->update(['user_id' => $user->id, 'email' => $user->email, 'signature_path' => $user->signature_path]);
            \App\Models\AccountRequest::where('employee_id', $employee->id)->where('type', 'create')->where('status', 'pending')
                ->update(['status' => 'done', 'user_id' => $user->id, 'processed_by' => $me->id, 'processed_at' => now()]);

            return $user;
        });

        NotificationHelper::pushLive('user', $user->id, 'created');

        return back()->with('success', 'User created successfully.');
    }

    public function update(Request $request, User $user)
    {
        $me = $this->ensureCanManageUsers('users.update');
        $isWarehouse = $me->hasRole('warehouse');

        if (!$this->canTouchUser($me, $user)) {
            abort(403);
        }

        if ($isWarehouse) {
            $canManage = ($user->id === $me->id) || ($user->warehouse_id === $me->warehouse_id && $user->hasRole('sales'));

            if (!$canManage) {
                abort(403);
            }
        }

        $data = $request->validate([
            'name'         => ['required','string','max:150'],
            'username'     => ['required','alpha_dash','max:150', Rule::unique('master.users','username')->ignore($user->id)],
            'email'        => ['required','email','max:190', Rule::unique('master.users','email')->ignore($user->id)],
            'phone'        => ['nullable','string','max:20', Rule::unique('master.users','phone')->ignore($user->id)],
            'position'     => ['nullable','string','max:100'],
            'department'   => ['nullable','string','max:100', Rule::exists('master.departments','name')->where('status','active')],
            'signature'    => ['nullable','image','mimes:jpg,jpeg,png,webp','max:2048'],
            'password'     => ['nullable','confirmed','min:6'],
            'roles'        => ['array','min:1'],
            'roles.*'      => ['string','exists:master.roles,slug'],
            'projects'     => ['nullable','array'],
            'projects.*'   => ['integer','exists:master.projects,id'],
            'status'       => ['required', Rule::in(['active','inactive'])],
        ]);

        $roleSlugs = collect($data['roles'] ?? $user->roles->pluck('slug')->all());

        if ($isWarehouse) {
            // Admin WH can only assign 'sales' role to others, but keep their own roles if updating self
            if ($user->id === $me->id) {
                $roleSlugs = collect($user->roles->pluck('slug')->all());
            } else {
                $roleSlugs = collect(['sales']);
            }
            $data['warehouse_id'] = $me->warehouse_id;
        } else {
            $needsWarehouse = $roleSlugs->contains(fn ($s) => in_array($s, ['warehouse','sales'], true));

            if ($needsWarehouse) {
                $request->validate([
                    
                ]);
            } else {
                $data['warehouse_id'] = null;
            }
        }

        $this->ensureCanAssignRoles($me, $roleSlugs, $user);

        $roleIds = Role::whereIn('slug', $roleSlugs)->pluck('id')->all();

        $signaturePath = replace_uploaded_file(
            $user->signature_path,
            $request->file('signature') ?? null,
            'signatures'
        );

        $payload = collect($data)->only([
            'name','username','email','phone','position','warehouse_id','status'
        ])->toArray();

        if (!empty($data['password'])) {
            $payload['password'] = Hash::make($data['password']);
        }

        $payload['signature_path'] = $signaturePath;
        $customDept = $data['department'] ?? null;

        // the edit form always sends the project list (projects_present), even with nothing ticked
        $projectIds = $request->boolean('projects_present') ? ($data['projects'] ?? []) : null;

        DB::transaction(function () use ($me, $user, $payload, $roleIds, $customDept, $projectIds) {
            $user->update($payload);
            $user->roles()->sync($roleIds);
            if ($projectIds !== null) {
                $this->syncProjectAccess($me, $user, $projectIds);
            }
            $this->syncEmployeeProfile($user, $customDept);
        });

        NotificationHelper::pushLive('user', $user->id, 'updated');

        return back()->with('edit_success', 'User updated.');
    }

    /**
     * Otomatis Sinkronisasi Profil Karyawan (HRIS) saat Akun User dibuat / diubah
     */
    protected function syncEmployeeProfile(User $user, ?string $customDept = null): void
    {
        // Left empty: guessed from the roles; null when no role points to a department
        $dept = $customDept ?: Department::guessFromRoles($user)?->name;

        // HRD owns the employee data: an existing employee only gets its empty fields
        // filled from the account. IT owns the company email and the signature is kept
        // on the account, so those two always follow the account.
        $employee = Employee::on('master')->where('user_id', $user->id)->first();
        if ($employee) {
            foreach (['name' => $user->name, 'phone' => $user->phone, 'position' => $user->position, 'department' => $dept] as $field => $value) {
                if (blank($employee->{$field}) && filled($value)) {
                    $employee->{$field} = $value;
                }
            }
            $employee->email = $user->email;
            $employee->signature_path = $user->signature_path;
            $employee->save();

            return;
        }

        Employee::on('master')->create(
            [
                'user_id'           => $user->id,
                'project_id'        => $user->projects()->count() === 1 ? $user->projects()->value('projects.id') : null,
                'nik'               => Employee::nextNik(),
                'name'              => $user->name,
                'email'             => $user->email,
                'phone'             => $user->phone,
                'position'          => $user->position ?? 'Staff',
                'department'        => $dept,
                'signature_path'    => $user->signature_path,
                'employment_status' => 'permanent',
                // users.status (active/inactive) = akses login, bukan status kepegawaian
                // (enum employees: active/resigned/terminated). Akun non-aktif tidak
                // otomatis dianggap resign, jadi status karyawan tidak ditimpa.
                'join_date'         => now()->toDateString(),
            ]
        );
    }

    public function destroy(User $user)
    {
        $me = $this->ensureCanManageUsers('users.delete');
        $isWarehouse = $me->hasRole('warehouse');

        if ($me->id === $user->id) {
            return response()->json(['error' => "You can't delete yourself."], 422);
        }

        if (!$this->canTouchUser($me, $user)) {
            return response()->json(['error' => 'Hanya superadmin yang boleh menghapus akun superadmin.'], 422);
        }

        if ($isWarehouse) {
            $canManage = $user->warehouse_id === $me->warehouse_id && $user->hasRole('sales');

            if (!$canManage) {
                return response()->json(['error' => "You are not allowed to delete this user."], 422);
            }
        }

        delete_file_if_exists($user->signature_path);

        $user->delete();

        NotificationHelper::pushLive('user', $user->id, 'deleted');

        return response()->json(['success' => 'User deleted.']);
    }

    public function bulkDestroy(Request $request)
    {
        $me = $this->ensureCanManageUsers('users.bulk_delete');
        $isWarehouse = $me->hasRole('warehouse');

        $ids = $request->validate([
            'ids'   => ['required','array','min:1'],
            'ids.*' => ['integer','distinct','exists:master.users,id'],
        ])['ids'];

        $ids = array_values(array_filter($ids, fn ($id) => $id !== $me->id));

        if (!$me->hasRole('superadmin')) {
            // Akun superadmin hanya boleh dihapus oleh superadmin
            $ids = User::whereIn('id', $ids)->get()
                ->reject(fn ($u) => $u->hasRole('superadmin'))
                ->pluck('id')
                ->values()
                ->all();
        }

        if ($isWarehouse) {
            $ids = User::whereIn('id', $ids)
                ->where('warehouse_id', $me->warehouse_id)
                ->whereHas('roles', function ($q) {
                    $q->where('slug', 'sales');
                })
                ->pluck('id')
                ->all();
        }

        if (empty($ids)) {
            return response()->json(['error' => 'No user can be deleted.'], 422);
        }

        DB::transaction(function () use ($ids) {
            $users = User::whereIn('id', $ids)->get();

            foreach ($users as $user) {
                delete_file_if_exists($user->signature_path);
                $user->delete();
            }
        });

        return response()->json(['success' => 'Selected users deleted.']);
    }

    public function toggleStatus(Request $request, User $user)
    {
        $me = $this->ensureCanManageUsers('users.update');
        $isWarehouse = $me->hasRole('warehouse');

        if ($me->id === $user->id) {
            return response()->json(['error' => "You can't change your own status."], 422);
        }

        if (!$this->canTouchUser($me, $user)) {
            return response()->json(['error' => 'Hanya superadmin yang boleh mengubah status akun superadmin.'], 422);
        }

        if ($isWarehouse) {
            $canManage = $user->warehouse_id === $me->warehouse_id && $user->hasRole('sales');

            if (!$canManage) {
                return response()->json(['error' => "You are not allowed to change this user's status."], 422);
            }
        }

        $user->status = ($user->status === 'active') ? 'inactive' : 'active';
        $user->save();

        return response()->json([
            'success' => 'Status updated.',
            'status' => $user->status
        ]);
    }

    public function exportExcel(Request $request)
    {
        $me = $this->ensureCanManageUsers('users.export');
        $isWarehouse = $me->hasRole('warehouse');

        $query = User::with(['warehouse', 'roles'])->orderBy('id');

        // Filter Warehouse (Sama dengan Logic Index)
        if ($isWarehouse) {
            $query->where(function ($q) use ($me) {
                $q->where('id', $me->id)
                  ->orWhere(function ($qq) use ($me) {
                      $qq->where('warehouse_id', $me->warehouse_id)
                         ->whereHas('roles', function ($r) {
                             $r->where('slug', 'sales');
                         });
                  });
            });
        }

        // Additional Filters dari UI
        if ($request->filled('role')) {
            $query->whereHas('roles', function($q) use ($request) {
                $q->where('name', $request->role);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $users = $query->get();

        return Excel::download(new UsersExport($users), 'users_report_'.date('Ymd_His').'.xlsx');
    }

    public function exportSeeder(Request $request)
    {
        $this->ensureCanManageUsers('users.export_seeder');
 
        $users = User::with('roles')->orderBy('id')->get();
        $filename = "users_seeder_" . date('Ymd_His') . ".csv";
 
        $callback = function() use ($users) {
            $handle = fopen('php://output', 'w');
            
            // Header
            fputcsv($handle, ['id', 'name', 'username', 'email', 'phone', 'position', 'signature_path', 'password', 'warehouse_id', 'warehouse_code', 'status', 'role_slugs']);
 
            foreach ($users as $u) {
                // Get role slugs
                $roles = $u->roles->pluck('slug')->toArray();
                $roleSlugs = implode(',', $roles);
 
                fputcsv($handle, [
                    $u->id,
                    $u->name,
                    $u->username,
                    $u->email,
                    $u->phone,
                    $u->position,
                    $u->signature_path,
                    $u->password,
                    $u->warehouse_id,
                    $u->warehouse?->warehouse_code, // Resolving code
                    $u->status,
                    $roleSlugs
                ]);
            }
 
            fclose($handle);
        };
 
        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ]);
    }
}




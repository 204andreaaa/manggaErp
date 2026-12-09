<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\AccountRequest;
use App\Models\Employee;
use App\Models\Erp\AdvanceRequest;
use App\Models\Erp\EmployeeAdvance;
use App\Models\Erp\ExpenseDeclaration;
use App\Models\Erp\RequestForm;
use App\Models\User;
use Illuminate\Http\Request;

class HrEmployeeController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('employees.view'), 403);

        $all = Employee::on('master')->get(['id', 'status', 'user_id']);
        $totalEmployees = $all->count();
        $activeEmployees = $all->where('status', 'active')->count();
        $linkedUsers = $all->whereNotNull('user_id')->count();
        $departmentCount = \App\Models\Department::where('status', 'active')->count();

        // filters: name / NIK / position search, company, status (active by default)
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'project_id' => $request->query('project_id', ''),
            'status' => $request->query('status', 'active'),
        ];
        $employees = Employee::on('master')->with('user', 'project')
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$filters['q'].'%')
                ->orWhere('nik', 'like', '%'.$filters['q'].'%')
                ->orWhere('position', 'like', '%'.$filters['q'].'%')
                ->orWhere('department', 'like', '%'.$filters['q'].'%')))
            ->when($filters['project_id'] === 'none', fn ($q) => $q->whereNull('project_id'))
            ->when(ctype_digit((string) $filters['project_id']), fn ($q) => $q->where('project_id', (int) $filters['project_id']))
            ->when(array_key_exists($filters['status'], Employee::STATUS_LABELS), fn ($q) => $q->where('status', $filters['status']))
            ->orderBy('name')->get();
        $companies = \App\Models\Project::on('master')->orderBy('name')->get();

        return view('erp.hr.index', compact('employees', 'totalEmployees', 'activeEmployees', 'linkedUsers', 'departmentCount', 'filters', 'companies'));
    }

    /**
     * Employee page with one tab per module. A tab shows only documents this employee
     * made, and only when the viewer may see that module (or is the employee, HRD, CEO, admin).
     */
    public function show(Employee $employee)
    {
        $viewer = auth()->user();
        abort_unless($employee->viewableBy($viewer), 403);

        $employee->load('user', 'project');
        $all = $employee->seesEverything($viewer);
        $userId = $employee->user_id;
        $tabs = [
            'rf' => $all || $viewer->hasPermission('request_forms.view'),
            'kasbon' => $all || $viewer->hasPermission('advance_requests.view') || $viewer->hasPermission('expense_declarations.view'),
            'advexnpj' => $all || $viewer->hasPermission('employees.view'),
            'leave' => true,
        ];

        // RFs and project kasbon are made by a login account; an employee without one has none
        $requestForms = $tabs['rf'] && $userId
            ? RequestForm::where('created_by_id', $userId)->latest('rf_date')->latest('id')->get()
            : collect();
        $kasbons = $tabs['kasbon'] && $userId
            ? AdvanceRequest::with('expenseDeclarations')->where('request_by_id', $userId)->latest('advance_request_date')->latest('id')->get()
            : collect();
        $standaloneDeclarations = $tabs['kasbon'] && $userId
            ? ExpenseDeclaration::where('request_by_id', $userId)->whereNull('advance_request_id')->latest('request_date')->latest('id')->get()
            : collect();
        $advances = $tabs['advexnpj']
            ? EmployeeAdvance::where('employee_id', $employee->id)->latest('id')->get()
            : collect();

        $activity = collect()
            ->merge($requestForms->map(fn ($r) => ['rf', $r->rf_date ?? $r->created_at, $r->rf_no, $r->remark, $r->total_amount, $r->status, route('erp.request-form.show', $r)]))
            ->merge($kasbons->map(fn ($k) => ['kasbon', $k->advance_request_date ?? $k->created_at, $k->code, $k->description, $k->total_amount_advance, $k->status, route('erp.advance-requests.show', $k)]))
            ->merge($kasbons->flatMap->expenseDeclarations->merge($standaloneDeclarations)
                ->map(fn ($d) => ['declaration', $d->request_date ?? $d->created_at, $d->code, $d->description, $d->amount_declaration, $d->status, route('erp.expense-declarations.show', $d)]))
            ->merge($advances->map(fn ($a) => ['advexnpj', $a->advance_request_date ?? $a->created_at, $a->code, $a->description, $a->advance_amount, $a->status, route('erp.hr.employee-advances.show', $a)]))
            ->sortByDesc(fn ($row) => $row[1]?->format('Y-m-d His'))
            ->take(8)->values();

        $accountRequests = AccountRequest::with('requester', 'processor')
            ->where('employee_id', $employee->id)->latest('id')->get();
        $canRequestAccount = AccountRequest::canRequest($viewer)
            && AccountRequestController::cannotRequestFor($employee) === null;
        $canExit = AccountRequest::canRequest($viewer) && AccountRequestController::cannotExit($employee) === null;
        $canDelete = $viewer->hasPermission('employees.delete') && $employee->status === 'active' && ! $employee->user_id;
        $canRehire = AccountRequest::canRequest($viewer) && $employee->status !== 'active';
        $canReactivate = AccountRequest::canRequest($viewer) && AccountRequestController::cannotReactivate($employee) === null;
        $departments = \App\Models\Department::where('status', 'active')->orderBy('name')->pluck('name');
        $companies = \App\Models\Project::on('master')->where('is_active', true)->orderBy('name')->get();
        $employee->loadMissing('user.projects');
        return view('erp.hr.show', compact('employee', 'tabs', 'requestForms', 'kasbons', 'standaloneDeclarations', 'advances', 'activity', 'accountRequests', 'canRequestAccount', 'canExit', 'canDelete', 'canRehire', 'canReactivate', 'departments', 'companies'));
    }

    public function create()
    {
        abort_unless(auth()->user()->hasPermission('employees.create'), 403);

        $employee = new Employee([
            'project_id' => session('project_id'),
            'employment_status' => 'permanent',
            'status' => 'active',
            'join_date' => now(),
        ]);

        return view('erp.hr.form', $this->formData($employee));
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->hasPermission('employees.create'), 403);

        $data = $this->validated($request);
        $extra = $request->validate([
            'request_account' => ['nullable', 'boolean'],
            'account_notes' => ['nullable', 'string', 'max:2000'],
            'account_projects' => ['nullable', 'array'],
            'account_projects.*' => ['integer', 'exists:master.projects,id'],
        ]);
        $data['nik'] = ($data['nik'] ?? null) ?: Employee::nextNik();
        $data['status'] = 'active';
        $data['photo_path'] = replace_uploaded_file(null, $request->file('photo'), 'employee-photos', 'public');
        $employee = Employee::on('master')->create($data);

        $message = 'Karyawan '.$employee->name.' berhasil ditambahkan.';
        if (! empty($extra['request_account'])) {
            AccountRequestController::submit($employee, $request->user(), $extra['account_notes'] ?? null, $extra['account_projects'] ?? []);
            $message .= ' Pengajuan akun login & email perusahaan sudah dikirim ke IT.';
        }

        return redirect()->route('erp.hr.employees.show', $employee)->with('success', $message);
    }

    public function edit(Employee $employee)
    {
        abort_unless(auth()->user()->hasPermission('employees.update'), 403);

        return view('erp.hr.form', $this->formData($employee));
    }

    public function update(Request $request, Employee $employee)
    {
        abort_unless(auth()->user()->hasPermission('employees.update'), 403);

        $data = $this->validated($request, $employee);
        $data['nik'] = ($data['nik'] ?? null) ?: ($employee->nik ?: Employee::nextNik());
        if ($request->boolean('remove_photo') && ! $request->hasFile('photo')) {
            delete_file_if_exists($employee->photo_path, 'public');
            $data['photo_path'] = null;
        } else {
            $data['photo_path'] = replace_uploaded_file($employee->photo_path, $request->file('photo'), 'employee-photos', 'public');
        }
        $employee->update($data);

        return redirect()->route('erp.hr.employees.show', $employee)->with('success', 'Data karyawan berhasil diperbarui.');
    }

    /** Only a wrong entry is deleted: no account, no ADVEXNPJ (see Employee::deletionBlocker). */
    public function destroy(Employee $employee)
    {
        abort_unless(auth()->user()->hasPermission('employees.delete'), 403);

        if ($reason = $employee->deletionBlocker()) {
            return back()->with('error', $reason);
        }

        $name = $employee->name;
        delete_file_if_exists($employee->photo_path, 'public');
        foreach ($employee->documents as $document) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($document->file_path);
        }
        $employee->delete();

        return redirect()->route('erp.hr.employees.index')->with('success', 'Data karyawan '.$name.' dihapus.');
    }

    /** Sensitive fields are only taken from HRD / CEO / superadmin; anyone else leaves them as they are. */
    private function validated(Request $request, ?Employee $employee = null): array
    {
        $rules = [
            'nik' => ['nullable', 'string', 'max:50', \Illuminate\Validation\Rule::unique('master.employees', 'nik')->ignore($employee?->id)],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:25'],
            'project_id' => ['required', 'integer', 'exists:master.projects,id'],
            'department' => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::exists('master.departments', 'name')->where('status', 'active')],
            'position' => ['required', 'string', 'max:100'],
            'employment_status' => ['required', 'in:permanent,contract,internship,freelance,probation'],
            'join_date' => ['nullable', 'date'],
            'end_contract_date' => ['nullable', 'date', 'after_or_equal:join_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];

        if (Employee::viewerSeesSensitive($request->user())) {
            $rules += [
                'gender' => ['nullable', 'in:male,female'],
                'place_of_birth' => ['nullable', 'string', 'max:100'],
                'date_of_birth' => ['nullable', 'date', 'before:today'],
                'id_card_number' => ['nullable', 'string', 'max:30'],
                'tax_id' => ['nullable', 'string', 'max:30'],
                'bpjs_tk' => ['nullable', 'string', 'max:30'],
                'bpjs_kes' => ['nullable', 'string', 'max:30'],
                'bank_name' => ['nullable', 'string', 'max:50'],
                'bank_account_number' => ['nullable', 'string', 'max:50'],
                'bank_account_holder' => ['nullable', 'string', 'max:100'],
                'address' => ['nullable', 'string', 'max:2000'],
                'emergency_contact_name' => ['nullable', 'string', 'max:100'],
                'emergency_contact_phone' => ['nullable', 'string', 'max:25'],
                'basic_salary' => ['nullable', 'numeric', 'min:0'],
            ];
        }

        $data = $request->validate($rules, ['photo.max' => 'Ukuran foto maksimal 2 MB.']);
        unset($data['photo']);

        // one person, one employee record: a KTP already on file points HRD to that record
        if (filled($data['id_card_number'] ?? null) && ($holder = Employee::holderOfIdCard($data['id_card_number'], $employee?->id))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'id_card_number' => 'No. KTP ini sudah dipakai '.$holder->name.' ('.$holder->nik.', '.$holder->statusLabel().').'
                    .($holder->status === 'active' ? ' Karyawan yang sama tidak perlu didata dua kali.' : ' Bila orangnya kembali bekerja, aktifkan kembali data lamanya.'),
            ]);
        }

        return $data;
    }

    private function formData(Employee $employee): array
    {
        return [
            'employee' => $employee,
            'companies' => \App\Models\Project::on('master')->where('is_active', true)->orderBy('name')->get(),
            'departments' => \App\Models\Department::where('status', 'active')->orderBy('name')->pluck('name'),
            'showSensitive' => Employee::viewerSeesSensitive(auth()->user()),
        ];
    }

    public function attendances()
    {
        abort_unless(auth()->user()->hasPermission('hr_attendances.view'), 403);

        return view('erp.hr.coming_soon', [
            'moduleTitle' => 'Absensi & Kehadiran (Attendance)',
            'moduleIcon'  => 'bx-calendar-check',
            'moduleDesc'  => 'Fitur pencatatan kehadiran online, integrasi mesin fingerprint, shift kerja, dan rekap absensi bulanan.',
        ]);
    }

    public function payroll()
    {
        abort_unless(auth()->user()->hasPermission('hr_payroll.view'), 403);

        return view('erp.hr.coming_soon', [
            'moduleTitle' => 'Payroll & Penggajian Karyawan',
            'moduleIcon'  => 'bx-wallet-alt',
            'moduleDesc'  => 'Fitur generate slip gaji otomatis, perhitungan PPh 21, tunjangan, potongan kasbon, dan BPJS Ketenagakerjaan/Kesehatan.',
        ]);
    }
}

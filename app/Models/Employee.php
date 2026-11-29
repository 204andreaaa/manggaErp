<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use HasFactory;

    /** Tabel employees berada di database master */
    protected $connection = 'master';
    protected $table = 'employees';

    protected $fillable = [
        'user_id',
        'project_id',
        'nik',
        'name',
        'email',
        'phone',
        'gender',
        'place_of_birth',
        'date_of_birth',
        'id_card_number',
        'tax_id',
        'bpjs_tk',
        'bpjs_kes',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'department',
        'position',
        'employment_status',
        'join_date',
        'end_contract_date',
        'exit_date',
        'exit_reason',
        'basic_salary',
        'photo_path',
        'signature_path',
        'status',
        'notes',
    ];

    protected $casts = [
        'date_of_birth'     => 'date',
        'join_date'         => 'date',
        'end_contract_date' => 'date',
        'exit_date'         => 'date',
        'basic_salary'      => 'decimal:2',
    ];

    public const STATUS_LABELS = ['active' => 'Aktif', 'resigned' => 'Resign', 'terminated' => 'Diberhentikan'];

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Why this employee cannot be deleted, or null when it can. Only a wrong entry may be
     * deleted: no login account and no ADVEXNPJ in any company. Anyone who has worked in
     * the system leaves through resign instead, so their documents keep their owner.
     */
    public function deletionBlocker(): ?string
    {
        if ($this->user_id) {
            return 'Karyawan ini sudah punya akun login. Gunakan Resign / Keluar.';
        }

        foreach (Project::on('master')->get() as $project) {
            // the company that is open is read on its own connection; the others on a probe
            $connection = config('database.connections.tenant.database') === $project->db_name ? 'tenant' : 'tenant_probe';
            try {
                if ($connection === 'tenant_probe') {
                    config(['database.connections.tenant_probe' => array_merge(config('database.connections.tenant'), [
                        'host' => $project->db_host,
                        'port' => $project->db_port,
                        'database' => $project->db_name,
                        'username' => $project->db_username,
                        'password' => $project->db_password,
                    ])]);
                    \Illuminate\Support\Facades\DB::purge('tenant_probe');
                }
                $used = \Illuminate\Support\Facades\DB::connection($connection)
                    ->table('erp_employee_advances')->where('employee_id', $this->id)->exists();
            } catch (\Throwable $e) {
                return 'Data perusahaan '.$project->name.' tidak bisa dicek, jadi karyawan belum bisa dihapus.';
            } finally {
                if ($connection === 'tenant_probe') {
                    \Illuminate\Support\Facades\DB::purge('tenant_probe');
                }
            }

            if ($used) {
                return 'Karyawan ini sudah punya ADVEXNPJ di '.$project->name.'. Gunakan Resign / Keluar.';
            }
        }

        return null;
    }

    /** Roles that see every tab of any employee's page. */
    public const SEES_ALL_ROLES = ['hrd', 'ceo', 'admin', 'superadmin'];

    /** The employee themselves, HRD, CEO and admins see all of this employee's documents. */
    public function seesEverything(User $viewer): bool
    {
        return ($this->user_id && $this->user_id === $viewer->id) || $viewer->hasRole(self::SEES_ALL_ROLES);
    }

    public function viewableBy(User $viewer): bool
    {
        return $this->seesEverything($viewer) || $viewer->hasPermission('employees.view');
    }

    /** Salary, ID numbers, bank account and personal details. */
    public const SENSITIVE_FIELDS = [
        'gender', 'place_of_birth', 'date_of_birth', 'id_card_number', 'tax_id', 'bpjs_tk', 'bpjs_kes',
        'bank_name', 'bank_account_number', 'bank_account_holder', 'address',
        'emergency_contact_name', 'emergency_contact_phone', 'basic_salary',
    ];

    /** Roles that see (and HRD that fill) the sensitive data. Admin is not one of them. */
    public const SENSITIVE_ROLES = ['hrd', 'head_hr', 'ceo', 'superadmin'];

    /** HRD, CEO and superadmin see the sensitive data of everyone; an employee only their own. */
    public static function viewerSeesSensitive(User $viewer): bool
    {
        return $viewer->hasRole(self::SENSITIVE_ROLES);
    }

    public function sensitiveVisibleTo(User $viewer): bool
    {
        return self::viewerSeesSensitive($viewer) || ($this->user_id && $this->user_id === $viewer->id);
    }

    /** Next free number in the EMP-0001 series. */
    public static function nextNik(): string
    {
        $max = static::on('master')->where('nik', 'like', 'EMP-%')->pluck('nik')
            ->map(fn ($n) => preg_match('/^EMP-(\d+)$/', $n, $m) ? (int) $m[1] : 0)->max() ?? 0;

        return sprintf('EMP-%04d', $max + 1);
    }

    /* ================== RELASI ================== */

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function employmentPeriods()
    {
        return $this->hasMany(EmployeeEmploymentPeriod::class)->latest('join_date');
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class)->latest('id');
    }

    /** Photo on the public disk, or null when there is none. */
    public function photoUrl(): ?string
    {
        return $this->photo_path ? asset('storage/'.$this->photo_path) : null;
    }

    /** Another employee holding this KTP number (spaces and dots ignored), or null. */
    public static function holderOfIdCard(?string $number, ?int $exceptId = null): ?self
    {
        $clean = preg_replace('/[\s.\-]/', '', (string) $number);
        if ($clean === '') {
            return null;
        }

        return static::on('master')->whereNotNull('id_card_number')
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereRaw("REPLACE(REPLACE(REPLACE(id_card_number, ' ', ''), '.', ''), '-', '') = ?", [$clean])
            ->first();
    }

    /** The PT (company / tenant) this employee works for. */
    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}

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
        'basic_salary'      => 'decimal:2',
    ];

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

    /** The PT (company / tenant) this employee works for. */
    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}

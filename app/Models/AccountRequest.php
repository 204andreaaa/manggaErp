<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** HRD's request to IT about an employee's login account (master database). */
class AccountRequest extends Model
{
    protected $connection = 'master';

    protected $fillable = [
        'employee_id', 'type', 'status', 'notes', 'requested_projects', 'exit_status', 'exit_date', 'requested_by',
        'processed_by', 'processed_at', 'reject_reason', 'user_id',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
        'exit_date' => 'date',
        'requested_projects' => 'array',
    ];

    public const STATUS_LABELS = ['pending' => 'Menunggu IT', 'done' => 'Selesai', 'rejected' => 'Ditolak'];
    public const STATUS_COLORS = ['pending' => 'warning', 'done' => 'success', 'rejected' => 'danger'];
    public const TYPE_LABELS = ['create' => 'Buat Akun & Email', 'deactivate' => 'Nonaktifkan Akun (Keluar)', 'reactivate' => 'Aktifkan Kembali Akun'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function processor()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /** IT is whoever may create login accounts. */
    public static function canProcess(?User $user): bool
    {
        return (bool) $user?->hasPermission('users.create');
    }

    /** HRD: whoever may add or edit employees. */
    public static function canRequest(?User $user): bool
    {
        return (bool) ($user?->hasPermission('employees.create') || $user?->hasPermission('employees.update'));
    }

    public static function pendingCount(): int
    {
        return static::where('status', 'pending')->count();
    }
}

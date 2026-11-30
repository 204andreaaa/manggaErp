<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the audit trail (master database). Written by App\Support\ActivityLogger only. */
class ActivityLog extends Model
{
    protected $connection = 'master';
    protected $table = 'activity_logs';

    protected $fillable = [
        'user_id', 'user_name', 'project_id', 'project_name', 'action', 'entity_type', 'entity_id',
        'entity_label', 'description', 'changes', 'ip_address',
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    public const ACTION_LABELS = [
        'created' => 'Dibuat',
        'updated' => 'Diubah',
        'deleted' => 'Dihapus',
        'restored' => 'Dipulihkan',
        'roles_changed' => 'Role diubah',
        'projects_changed' => 'Akses perusahaan diubah',
        'login' => 'Login',
        'logout' => 'Logout',
        'login_failed' => 'Gagal login',
    ];

    public const ACTION_COLORS = [
        'created' => 'success', 'updated' => 'info', 'deleted' => 'danger', 'restored' => 'warning',
        'roles_changed' => 'warning', 'projects_changed' => 'warning',
        'login' => 'secondary', 'logout' => 'secondary', 'login_failed' => 'danger',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }
}

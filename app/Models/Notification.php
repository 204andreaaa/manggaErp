<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $connection = 'master';
    protected $table = 'notifications';

    protected $fillable = [
        'user_id',
        'project_id',
        'type',
        'title',
        'body',
        'url',
        'reference_type',
        'reference_id',
        'is_read',
        'read_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A notification belongs to the PT the user is working in when it is raised.
        static::creating(function (Notification $notification) {
            $notification->project_id ??= self::currentProjectId();
        });
    }

    /** The PT (project) open in this session, if any. */
    public static function currentProjectId(): ?int
    {
        $id = session('project_id') ?? session('current_project');

        return $id ? (int) $id : null;
    }

    /**
     * Only the open PT's notifications (plus old ones that have no PT). The references
     * (reference_id) are ids in that PT's own database, so other PTs must not match.
     */
    public function scopeForCurrentProject(Builder $query): Builder
    {
        $projectId = self::currentProjectId() ?? Project::current()?->id;

        return $query->where(fn ($q) => $q->whereNull('project_id')
            ->when($projectId, fn ($q) => $q->orWhere('project_id', $projectId)));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

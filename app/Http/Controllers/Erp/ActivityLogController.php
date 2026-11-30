<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;

/** The audit trail: every data change and login, for the superadmin only. Read-only. */
class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->hasRole('superadmin'), 403);

        $filters = [
            'user_id' => $request->query('user_id', ''),
            'project_id' => $request->query('project_id', ''),
            'entity_type' => $request->query('entity_type', ''),
            'action' => $request->query('action', ''),
            'from' => $request->query('from', ''),
            'to' => $request->query('to', ''),
            'q' => trim((string) $request->query('q', '')),
        ];

        $logs = ActivityLog::query()
            ->when(ctype_digit((string) $filters['user_id']), fn ($q) => $q->where('user_id', (int) $filters['user_id']))
            ->when(ctype_digit((string) $filters['project_id']), fn ($q) => $q->where('project_id', (int) $filters['project_id']))
            ->when($filters['entity_type'] !== '', fn ($q) => $q->where('entity_type', $filters['entity_type']))
            ->when($filters['action'] !== '', fn ($q) => $q->where('action', $filters['action']))
            ->when($this->isDate($filters['from']), fn ($q) => $q->where('created_at', '>=', $filters['from'].' 00:00:00'))
            ->when($this->isDate($filters['to']), fn ($q) => $q->where('created_at', '<=', $filters['to'].' 23:59:59'))
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('entity_label', 'like', '%'.$filters['q'].'%')
                ->orWhere('user_name', 'like', '%'.$filters['q'].'%')
                ->orWhere('description', 'like', '%'.$filters['q'].'%')
                ->orWhere('entity_id', ctype_digit($filters['q']) ? (int) $filters['q'] : -1)))
            ->latest('id')
            ->paginate(50)->withQueryString();

        return view('erp.activity_logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::on('master')->orderBy('name')->get(['id', 'name', 'username']),
            'companies' => Project::on('master')->orderBy('name')->get(['id', 'name']),
            'entityTypes' => ActivityLog::query()->distinct()->orderBy('entity_type')->pluck('entity_type'),
        ]);
    }

    private function isDate(string $value): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
    }
}

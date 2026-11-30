<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The audit trail: every create / update / delete of an App model, role and company access
 * changes, and login / logout / failed login. Viewing pages is not recorded.
 *
 * A line is written after the surrounding transaction commits, so a rolled back action
 * leaves no trace. Passwords and HR sensitive data are never written, only "diubah".
 * Console work (migrations, seeders, artisan commands) is not recorded.
 */
class ActivityLogger
{
    private static bool $paused = false;

    /** Models that are not business data. */
    private const SKIP_MODELS = [ActivityLog::class, Notification::class];

    /** Attributes that are bookkeeping, not changes anyone made. */
    private const IGNORED_ATTRIBUTES = ['created_at', 'updated_at', 'remember_token'];

    /** Never written, whatever the model. */
    private const SECRET_ATTRIBUTES = ['password', 'remember_token', 'db_password', 'api_token'];

    /** First of these that has a value names the record in the log. */
    private const LABEL_ATTRIBUTES = ['code', 'rf_no', 'po_no', 'pr_no', 'gr_no', 'pa_no', 'invoice_no', 'number', 'nik', 'plate_number', 'username', 'name', 'title', 'slug'];

    private const HIDDEN = '[disembunyikan]';

    public static function withoutLogging(callable $callback): mixed
    {
        $previous = self::$paused;
        self::$paused = true;
        try {
            return $callback();
        } finally {
            self::$paused = $previous;
        }
    }

    public static function shouldRecord(): bool
    {
        return ! self::$paused && (! app()->runningInConsole() || app()->runningUnitTests());
    }

    /** Called for eloquent.created / updated / deleted / restored of every model. */
    public static function modelEvent(string $action, Model $model): void
    {
        if (! self::shouldRecord() || ! str_starts_with($model::class, 'App\\') || in_array($model::class, self::SKIP_MODELS, true)) {
            return;
        }

        $changes = match ($action) {
            'updated' => self::updatedChanges($model),
            'created' => self::snapshot($model, $model->getAttributes(), 'new'),
            default => self::snapshot($model, $model->getOriginal() ?: $model->getAttributes(), 'old'),
        };
        if ($action === 'updated' && $changes === []) {
            return;
        }

        self::write($action, class_basename($model), $model->getKey(), self::labelOf($model), null, $changes, $model->getConnectionName());
    }

    /** A many-to-many list replaced (roles, company access): old and new names. */
    public static function listChanged(string $action, Model $model, array $old, array $new): void
    {
        sort($old);
        sort($new);
        if ($old === $new) {
            return;
        }
        self::write($action, class_basename($model), $model->getKey(), self::labelOf($model), null,
            ['list' => ['old' => implode(', ', $old) ?: '-', 'new' => implode(', ', $new) ?: '-']]);
    }

    public static function auth(string $action, ?Model $user, ?string $description = null): void
    {
        if (! self::shouldRecord()) {
            return;
        }
        self::write($action, 'User', $user?->getKey(), $user ? self::labelOf($user) : null, $description, null, null, $user);
    }

    private static function updatedChanges(Model $model): array
    {
        $changes = [];
        foreach (array_keys($model->getChanges()) as $attribute) {
            if (in_array($attribute, self::IGNORED_ATTRIBUTES, true)) {
                continue;
            }
            $old = $model->getOriginal($attribute);
            $new = $model->getAttribute($attribute);
            if (self::isSecret($model, $attribute)) {
                $changes[$attribute] = ['old' => self::HIDDEN, 'new' => self::HIDDEN];
                continue;
            }
            $old = self::format($old);
            $new = self::format($new);
            if ($old !== $new) {
                $changes[$attribute] = ['old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    private static function snapshot(Model $model, array $attributes, string $side): array
    {
        $changes = [];
        foreach ($attributes as $attribute => $value) {
            if (in_array($attribute, self::IGNORED_ATTRIBUTES, true) || $value === null || $value === '') {
                continue;
            }
            $changes[$attribute] = [$side => self::isSecret($model, $attribute) ? self::HIDDEN : self::format($model->getAttribute($attribute) ?? $value)];
        }

        return $changes;
    }

    private static function isSecret(Model $model, string $attribute): bool
    {
        return in_array($attribute, self::SECRET_ATTRIBUTES, true)
            || in_array($attribute, $model->getHidden(), true)
            || ($model instanceof Employee && in_array($attribute, Employee::SENSITIVE_FIELDS, true));
    }

    private static function format(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s') === $value->format('Y-m-d').' 00:00:00' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:s');
        }
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return Str::limit((string) $value, 300);
    }

    private static function labelOf(Model $model): ?string
    {
        foreach (self::LABEL_ATTRIBUTES as $attribute) {
            $value = $model->getAttribute($attribute) ?? $model->getOriginal($attribute);
            if (is_scalar($value) && (string) $value !== '') {
                return Str::limit((string) $value, 250);
            }
        }

        return null;
    }

    /** @var array<int, ?string> company names looked up during this request */
    private static array $projectNames = [];

    private static function projectName(int $id): ?string
    {
        return self::$projectNames[$id] ??= Project::on('master')->whereKey($id)->value('name');
    }

    private static function write(string $action, string $entityType, mixed $entityId, ?string $label, ?string $description,
        ?array $changes, ?string $connection = null, ?Model $actor = null): void
    {
        $actor ??= auth()->user();
        $projectId = null;
        try {
            $projectId = request()->hasSession() ? request()->session()->get('project_id') : null;
        } catch (\Throwable $e) {
        }

        $row = [
            'user_id' => $actor?->getKey(),
            'user_name' => $actor?->name ?? $actor?->username,
            'project_id' => $projectId,
            'project_name' => $projectId ? self::projectName((int) $projectId) : null,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => is_numeric($entityId) ? (int) $entityId : null,
            'entity_label' => $label,
            'description' => $description,
            'changes' => $changes ?: null,
            'ip_address' => request()?->ip(),
        ];

        $save = function () use ($row) {
            try {
                ActivityLog::create($row);
            } catch (\Throwable $e) {
                // the log must never break the action it records
                Log::warning('Activity log not written: '.$e->getMessage());
            }
        };

        // after the surrounding transaction commits; at once when there is none
        try {
            app('db')->connection($connection)->afterCommit($save);
        } catch (\Throwable $e) {
            $save();
        }
    }
}

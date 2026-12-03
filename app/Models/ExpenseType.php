<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Jenis biaya (expense type): one master list for every company, used by the
 * budget plan details, kasbon and expense declarations. Records keep the id,
 * so renaming a type is safe. A type in use cannot be deleted, only deactivated;
 * an inactive type is no longer offered on new forms but old records keep it.
 */
class ExpenseType extends Model
{
    protected $connection = 'master';

    protected $fillable = ['code', 'name', 'status'];

    /** "Other Expense": its kasbon may be declared under any type; cannot be deactivated or re-coded. */
    public const OTHER = 'OTHER';

    /** Tenant tables that store an expense type: a type found in any of them is "in use". */
    private const USED_IN = [
        'erp_budget_plan_details', 'erp_expense_declarations',
        'request_forms', 'erp_purchase_requests', 'erp_purchase_orders',
    ];

    private const CACHE = 'expense_types.all';

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance(self::CACHE));
        static::deleted(fn () => app()->forgetInstance(self::CACHE));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /** All types by id, read once per request. */
    public static function cached(): Collection
    {
        if (!app()->bound(self::CACHE)) {
            app()->instance(self::CACHE, static::query()->orderBy('id')->get()->keyBy('id'));
        }

        return app(self::CACHE);
    }

    /** Types offered on a form: the active ones, plus `$keep` (ids already on the record being edited). */
    public static function options(array $keep = []): Collection
    {
        return self::cached()->filter(fn (self $t) => $t->status === 'active' || in_array($t->id, $keep))->values();
    }

    public static function nameOf(?int $id): ?string
    {
        return $id ? self::cached()->get($id)?->name : null;
    }

    public static function idOf(string $name): ?int
    {
        return self::cached()->firstWhere('name', $name)?->id;
    }

    public static function otherId(): ?int
    {
        return self::cached()->firstWhere('code', self::OTHER)?->id;
    }

    public function isOther(): bool
    {
        return $this->code === self::OTHER;
    }

    /**
     * Where this type is used, as "N data di <perusahaan>" lines (empty = not used).
     * Every company is checked; one that cannot be read counts as "in use" so
     * nothing is deleted blind.
     */
    public function usage(): array
    {
        $found = [];
        foreach (Project::on('master')->get() as $project) {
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
                    DB::purge('tenant_probe');
                }
                $db = DB::connection($connection);
                $count = 0;
                foreach (self::USED_IN as $table) {
                    $count += $db->table($table)->where('expense_type_id', $this->id)->count();
                }
            } catch (\Throwable $e) {
                $found[] = 'data '.$project->name.' tidak bisa dicek';
                continue;
            } finally {
                if ($connection === 'tenant_probe') {
                    DB::purge('tenant_probe');
                }
            }
            if ($count > 0) {
                $found[] = $count.' data di '.$project->name;
            }
        }

        return $found;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Master Area and Work Type of the Annual Budget Plan, one list for every
 * company. Plans (and the RF lines that point at them) store the name, so a
 * value already used cannot be renamed or deleted, only deactivated: an
 * inactive value is no longer offered on new plans, old plans keep it.
 */
class BudgetLookup extends Model
{
    protected $connection = 'master';

    protected $fillable = ['kind', 'name', 'status'];

    public const AREA = 'area';

    public const WORK_TYPE = 'work_type';

    public const KINDS = [self::AREA => 'Area', self::WORK_TYPE => 'Work Type'];

    /** Tenant tables + columns that store these names. */
    private const USED_IN = ['erp_annual_budget_plans', 'request_form_items'];

    /** Names offered on a form: the active ones, plus `$keep` (the value already on the record being edited). */
    public static function options(string $kind, ?string $keep = null): Collection
    {
        $names = static::where('kind', $kind)->where('status', 'active')->orderBy('name')->pluck('name');
        if ($keep !== null && $keep !== '' && !$names->contains($keep)) {
            $names->push($keep);
        }

        return $names->values();
    }

    /**
     * Where this value is used, as "N data di <perusahaan>" lines (empty = not used).
     * Every company is checked; one that cannot be read counts as "in use" so
     * nothing is changed blind.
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
                    $count += $db->table($table)->where($this->kind, $this->getOriginal('name'))->count();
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

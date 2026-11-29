<?php

namespace Database\Seeders\Launch;

use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Services\ErpProjectProvisioner;
use Illuminate\Database\Seeder;

/**
 * Second company: PT Intertel Media Prima (Imprima), with its own tenant database, and
 * access to it for everyone who works for both companies.
 *
 *   php artisan db:seed --class="Database\Seeders\Launch\ImprimaCompanySeeder" --force
 *
 * Safe to run again: the company and its database are made once (same database server
 * and credentials as the first company); access is only added, never taken away.
 * Who gets access: every active user whose employee department is not Project
 * Management (HRD, IT, Procurement, GA, Logistik, Finance, Executive/CEO and the
 * superadmins). Project people get it later, per person.
 */
class ImprimaCompanySeeder extends Seeder
{
    public const DB_NAME = 'imprima_db';

    /** Departments that do not work for both companies yet. */
    public const EXCLUDED_DEPARTMENT_CODES = ['PROJ'];

    public function run(): void
    {
        $project = $this->company();
        $this->grantAccess($project);
    }

    private function company(): Project
    {
        $existing = Project::on('master')->where('db_name', self::DB_NAME)->first();
        if ($existing) {
            $this->command?->info('Imprima sudah ada (id '.$existing->id.'), database tidak dibuat ulang.');
            if (blank($existing->legal_name)) {
                $existing->update(['legal_name' => 'PT Intertel Media Prima']);
            }

            return $existing;
        }

        // the same database server and credentials as the company that already runs
        $first = Project::on('master')->orderBy('id')->first();
        $project = Project::on('master')->create([
            'name' => 'Imprima',
            'legal_name' => 'PT Intertel Media Prima',
            'db_name' => self::DB_NAME,
            'db_host' => $first?->db_host ?? env('DB_HOST', '127.0.0.1'),
            'db_port' => $first?->db_port ?? env('DB_PORT', '3306'),
            'db_username' => $first?->db_username ?? env('DB_USERNAME', 'root'),
            'db_password' => $first ? $first->db_password : env('DB_PASSWORD', ''),
            'is_active' => true,
        ]);

        ErpProjectProvisioner::provision($project);
        config(['database.default' => 'master']);
        $this->command?->info('Perusahaan Imprima dan database '.self::DB_NAME.' dibuat.');

        return $project;
    }

    private function grantAccess(Project $project): void
    {
        $excluded = Department::whereIn('code', self::EXCLUDED_DEPARTMENT_CODES)->pluck('name')->all();

        $users = User::on('master')->with('employee', 'roles')->where('status', 'active')->get()
            ->filter(fn (User $u) => $u->hasRole('superadmin')
                || ($u->employee?->department && ! in_array($u->employee->department, $excluded, true)));

        $added = [];
        foreach ($users as $user) {
            if (! $user->projects()->whereKey($project->id)->exists()) {
                $user->projects()->attach($project->id);
                $added[] = $user->username;
            }
        }

        $this->command?->info('Akses Imprima ditambahkan ke '.count($added).' user'.($added ? ': '.implode(', ', $added) : '').'.');
        $this->command?->info('Total user dengan akses Imprima: '.$project->users()->count().'.');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The PT (company / tenant) an employee works for. Filled by HRD; existing employees
 * whose login account has access to exactly one company get that company.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        Schema::connection('master')->table('employees', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('user_id')->constrained('projects')->nullOnDelete();
        });

        $single = DB::connection('master')->table('project_user')
            ->select('user_id', DB::raw('MIN(project_id) as project_id'))
            ->groupBy('user_id')->havingRaw('COUNT(*) = 1')->get();

        foreach ($single as $row) {
            DB::connection('master')->table('employees')
                ->where('user_id', $row->user_id)->whereNull('project_id')
                ->update(['project_id' => $row->project_id]);
        }
    }

    public function down(): void
    {
        Schema::connection('master')->table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });
    }
};

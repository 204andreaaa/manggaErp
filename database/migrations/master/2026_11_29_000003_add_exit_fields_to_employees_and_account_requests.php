<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An employee leaving: the last working day and the reason on the employee, and on a
 * "deactivate" account request the exit status (resigned / terminated) and date HRD gave.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        Schema::connection('master')->table('employees', function (Blueprint $table) {
            $table->date('exit_date')->nullable()->after('end_contract_date');
            $table->text('exit_reason')->nullable()->after('exit_date');
        });

        Schema::connection('master')->table('account_requests', function (Blueprint $table) {
            $table->string('exit_status', 20)->nullable()->after('notes'); // resigned, terminated
            $table->date('exit_date')->nullable()->after('exit_status');
        });
    }

    public function down(): void
    {
        Schema::connection('master')->table('account_requests', function (Blueprint $table) {
            $table->dropColumn(['exit_status', 'exit_date']);
        });
        Schema::connection('master')->table('employees', function (Blueprint $table) {
            $table->dropColumn(['exit_date', 'exit_reason']);
        });
    }
};

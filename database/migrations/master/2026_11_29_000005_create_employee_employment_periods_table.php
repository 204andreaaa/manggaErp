<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Past working periods of an employee. When someone who left is taken on again, the
 * old period (join, exit, how it ended) is kept here and the employee record is reused.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        Schema::connection('master')->create('employee_employment_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('join_date')->nullable();
            $table->date('exit_date')->nullable();
            $table->string('exit_status', 20)->nullable(); // resigned, terminated
            $table->text('exit_reason')->nullable();
            $table->string('position', 100)->nullable();
            $table->string('department', 100)->nullable();
            $table->string('employment_status', 20)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('master')->dropIfExists('employee_employment_periods');
    }
};

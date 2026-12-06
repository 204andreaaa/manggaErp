<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anggaran Departemen: what one department may spend on one expense type in one
 * year, entered by its own division head. Non project RFs are warned against it
 * (never blocked).
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('erp_department_budgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('department_id')->index();   // master departments.id
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('expense_type_id')->index(); // master expense_types.id
            $table->decimal('amount', 20, 2)->default(0);
            $table->unsignedBigInteger('updated_by_id')->nullable();
            $table->timestamps();
            $table->unique(['department_id', 'year', 'expense_type_id'], 'dept_budget_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('erp_department_budgets');
    }
};

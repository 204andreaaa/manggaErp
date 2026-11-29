<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HRD asks IT (holders of users.create) for something about an employee's login account:
 * "create" = make the account and the company email. IT completes or rejects it.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        Schema::connection('master')->create('account_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('type', 20)->default('create');            // create
            $table->string('status', 20)->default('pending')->index(); // pending, done, rejected
            $table->text('notes')->nullable();                          // from HRD
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->text('reject_reason')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // the account made
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('master')->dropIfExists('account_requests');
    }
};

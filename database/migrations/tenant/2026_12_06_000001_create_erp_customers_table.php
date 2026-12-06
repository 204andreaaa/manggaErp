<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master Customer, one list per company (PT): the paying customers (IFT, Surge,
 * Aria, IOH...) with their data and their KAM. Later the budget tree hangs a
 * yearly customer budget under each Budget Parent and invoices pick from here.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('erp_customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_code', 30)->unique();
            $table->string('name', 150);
            $table->string('npwp', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('contact_email', 150)->nullable();
            $table->unsignedBigInteger('kam_user_id')->nullable()->index(); // master users.id
            $table->string('status', 10)->default('active');               // active / inactive
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('erp_customers');
    }
};

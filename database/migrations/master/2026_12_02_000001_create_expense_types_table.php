<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master list of expense types (jenis biaya), one list for every company.
 * Starts with the seven types the budget forms used to hard-code, in the same
 * order. OTHER is the "Other Expense" type whose kasbon may be declared under
 * any type; it cannot be deactivated or re-coded.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('expense_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100)->unique();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        $now = now();
        DB::table('expense_types')->insert(array_map(fn ($row) => [
            'code' => $row[0], 'name' => $row[1], 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ], [
            ['PERSONNEL', 'Personnel'],
            ['MATERIALS', 'Materials'],
            ['MATERIALS_SUBCON', 'Materials-Subcon'],
            ['TRANSPORT', 'Transportation & Telecommunication'],
            ['OFFICE', 'Office'],
            ['UTILITIES', 'Utilities'],
            ['OTHER', 'Other Expense'],
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_types');
    }
};

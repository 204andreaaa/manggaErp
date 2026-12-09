<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master Area and Work Type for the Annual Budget Plan, one list for every
 * company. Work Type starts with CME, FO and ITC; the values already typed on
 * existing plans are added by the tenant migration that follows.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('budget_lookups', function (Blueprint $table) {
            $table->id();
            $table->enum('kind', ['area', 'work_type']);
            $table->string('name', 150);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->unique(['kind', 'name']);
        });

        $now = now();
        DB::table('budget_lookups')->insert(array_map(fn ($name) => [
            'kind' => 'work_type', 'name' => $name, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ], ['CME', 'FO', 'ITC']));
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_lookups');
    }
};

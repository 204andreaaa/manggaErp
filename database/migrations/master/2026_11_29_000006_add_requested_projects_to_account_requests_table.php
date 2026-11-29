<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The companies HRD asks the new account to open; IT starts from them and decides. */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        Schema::connection('master')->table('account_requests', function (Blueprint $table) {
            $table->json('requested_projects')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::connection('master')->table('account_requests', function (Blueprint $table) {
            $table->dropColumn('requested_projects');
        });
    }
};

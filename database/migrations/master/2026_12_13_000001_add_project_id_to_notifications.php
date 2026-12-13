<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications belong to the PT (project) they were raised in, so the bell only shows
 * the open PT's notifications. Older rows have no PT and keep showing in every PT.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        Schema::connection('master')->table('notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable()->after('user_id')->index();
        });
    }

    public function down(): void
    {
        Schema::connection('master')->table('notifications', function (Blueprint $table) {
            $table->dropIndex(['project_id']);
            $table->dropColumn('project_id');
        });
    }
};

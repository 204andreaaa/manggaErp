<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The activity log (audit trail) records every change to data, plus login / logout.
 * The table existed but was never written to; it now keeps who (name kept even if the
 * account is deleted), in which company, from which IP, and the old → new values.
 */
return new class extends Migration
{
    protected $connection = 'master';

    public function up(): void
    {
        Schema::connection('master')->table('activity_logs', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::connection('master')->table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('user_name', 150)->nullable()->after('user_id');
            $table->unsignedBigInteger('project_id')->nullable()->after('user_name');
            $table->string('project_name', 150)->nullable()->after('project_id');
            $table->string('entity_label', 255)->nullable()->after('entity_id');
            $table->json('changes')->nullable()->after('description');
            $table->string('ip_address', 45)->nullable()->after('changes');
            $table->index('created_at');
            $table->index(['entity_type', 'entity_id']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::connection('master')->table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['entity_type', 'entity_id']);
            $table->dropIndex(['action']);
            $table->dropForeign(['user_id']);
            $table->dropColumn(['user_name', 'project_id', 'project_name', 'entity_label', 'changes', 'ip_address']);
        });
    }
};

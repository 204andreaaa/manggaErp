<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reopening an approved RF (unlock) keeps its approval history:
 * - a revision log per unlock (who, why, the lines before and after),
 * - a PR that no longer matches the RF is cancelled (kept as history) instead of deleted.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->create('request_form_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_form_id')->index();
            $table->unsignedInteger('revision_no');
            $table->string('status', 20)->default('Open'); // Open -> Approved
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('opened_by_id')->nullable();
            $table->string('status_before', 30)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->json('changes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('tenant')->table('erp_purchase_requests', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('status');
            $table->string('cancel_reason')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->dropIfExists('request_form_revisions');
        Schema::connection('tenant')->table('erp_purchase_requests', function (Blueprint $table) {
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });
    }
};

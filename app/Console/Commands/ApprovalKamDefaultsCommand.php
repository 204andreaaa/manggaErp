<?php

namespace App\Console\Commands;

use App\Models\Erp\ErpApprovalConfig;
use App\Models\Project;
use App\Services\ErpTenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Puts a "KAM Customer" step at level 1 of the RF, PO, kasbon and expense
 * declaration workflows of every active company, once. A level-1 step already
 * named "KAM ..." (kasbon / declaration) is turned into the KAM step; otherwise
 * the existing steps move one level down and the KAM step is added at level 1
 * (Project only for RF / PO). Workflows that already have a KAM step, or no
 * steps at all, are left alone. Without --execute it only shows what would change.
 */
class ApprovalKamDefaultsCommand extends Command
{
    protected $signature = 'erp:approval-kam-defaults {--execute : Simpan perubahan; tanpa opsi ini hanya pratinjau}';

    protected $description = 'Pasang langkah approval "KAM Customer" di level 1 RF, PO, Kasbon dan Expense Declaration semua perusahaan';

    private const LABELS = [
        'request_form' => 'Request Form',
        'purchase_order' => 'Purchase Order',
        'advance_request' => 'Kasbon',
        'expense_declaration' => 'Expense Declaration',
    ];

    public function handle(ErpTenantManager $tenants): int
    {
        $execute = (bool) $this->option('execute');
        $this->info($execute ? 'MODE SIMPAN' : 'MODE PRATINJAU (tambahkan --execute untuk menyimpan)');

        foreach (Project::where('is_active', true)->orderBy('id')->get() as $project) {
            $tenants->switchToProject($project);
            $this->newLine();
            $this->info("== {$project->name}");

            foreach (self::LABELS as $type => $label) {
                $this->line("  {$label}: ".$this->plan($type, $execute));
            }
        }

        return self::SUCCESS;
    }

    /** What happens to one workflow (done when $execute). */
    private function plan(string $type, bool $execute): string
    {
        $configs = ErpApprovalConfig::where('record_type', $type)->orderBy('level')->get();
        if ($configs->isEmpty()) {
            return 'belum ada alur approval, dilewati (atur dulu di Approval Config)';
        }
        if ($configs->contains(fn ($c) => $c->use_customer_kam)) {
            return 'sudah ada langkah KAM Customer, dilewati';
        }

        $projectOnly = in_array($type, ['request_form', 'purchase_order'], true);
        $levelOne = $configs->where('level', 1);
        $named = $levelOne->first(fn ($c) => stripos($c->name, 'KAM') !== false);

        if ($named && $levelOne->count() === 1) {
            if ($execute) {
                $named->update(['use_customer_kam' => true, 'user_id' => null, 'role_id' => null]);
            }

            return "level 1 \"{$named->name}\" diubah jadi KAM Customer";
        }

        if ($execute) {
            DB::connection('tenant')->transaction(function () use ($type, $projectOnly) {
                ErpApprovalConfig::where('record_type', $type)->increment('level');
                ErpApprovalConfig::create([
                    'record_type' => $type,
                    'level' => 1,
                    'name' => 'KAM Approval',
                    'use_customer_kam' => true,
                    'is_project' => $projectOnly ? 1 : null,
                ]);
            });
        }

        return 'langkah lama turun satu level, KAM Customer ditambah di level 1'.($projectOnly ? ' (Project only)' : '');
    }
}

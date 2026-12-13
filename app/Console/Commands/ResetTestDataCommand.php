<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\ErpTenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Empties the test transactions so testers start from zero, in every active
 * company. Kept: users, roles and permissions, company access, companies,
 * employees, departments, expense types, settings, approval configs, suppliers,
 * products (+ attributes), warehouses, payment terms. Without --execute it only
 * counts what would go.
 */
class ResetTestDataCommand extends Command
{
    protected $signature = 'erp:reset-test-data
        {--execute : Benar-benar menghapus; tanpa opsi ini hanya menghitung}
        {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Hapus data transaksi testing (RF, PO, GR, PA, invoice, kasbon, budget, customer, kendaraan, ...) di semua perusahaan; user, role dan master data tetap';

    /** Per company (tenant database): transactions, the budget tree, customers and vehicles. */
    public const TENANT_TABLES = [
        // procurement
        'request_forms', 'request_form_items', 'request_form_revisions', 'erp_notes_attachments',
        'erp_purchase_requests', 'erp_purchase_request_items',
        'erp_purchase_orders', 'erp_purchase_order_items', 'erp_purchase_order_revisions',
        'erp_goods_receipts', 'erp_goods_receipt_items', 'erp_stocks',
        'erp_goods_issues', 'erp_goods_issue_items', 'erp_goods_returns', 'erp_goods_return_items',
        'erp_supplier_returns', 'erp_supplier_return_items',
        // finance
        'erp_payment_advices', 'erp_payment_advice_details', 'erp_supplier_credits', 'erp_supplier_credit_settlements',
        'erp_invoices', 'erp_invoice_details', 'erp_invoice_payments',
        // budget and kasbon
        'erp_budget_parents', 'erp_budget_customers', 'erp_sub_projects', 'erp_work_items',
        'erp_annual_budget_plans', 'erp_monthly_budget_plans', 'erp_budget_plan_details', 'erp_budget_ledgers',
        'erp_advance_requests', 'erp_expense_declarations', 'erp_employee_advances',
        // approval rounds (the approval configs stay)
        'erp_approvals',
        // lists the testers build again
        'erp_customers', 'erp_vehicles',
        // leftovers
        'notifications', 'activity_logs',
    ];

    /** Shared (master database): what the testing left behind. */
    public const MASTER_TABLES = ['notifications', 'activity_logs', 'account_requests'];

    public function handle(ErpTenantManager $tenants): int
    {
        $execute = (bool) $this->option('execute');
        $projects = Project::where('is_active', true)->orderBy('id')->get();

        $this->info($execute ? 'MODE HAPUS' : 'MODE CEK (tidak ada yang dihapus; tambahkan --execute untuk menghapus)');
        $this->line('Tetap: user, role & permission, akses perusahaan, perusahaan, karyawan, departemen, jenis biaya, setting, approval config, supplier, produk, gudang, payment terms.');

        $plan = [];
        foreach ($projects as $project) {
            $tenants->switchToProject($project);
            $plan[$project->name] = $this->counts('tenant', self::TENANT_TABLES);
        }
        $plan['(bersama / master)'] = $this->counts('master', self::MASTER_TABLES);

        foreach ($plan as $name => $counts) {
            $this->newLine();
            $this->info("== {$name}: ".array_sum($counts).' baris');
            $this->table(['Tabel', 'Baris'], collect($counts)->map(fn ($n, $t) => [$t, $n])->values()->all());
        }

        if (!$execute) {
            return self::SUCCESS;
        }
        if (!$this->option('force') && !$this->confirm('Hapus semua data di atas? Pastikan database sudah di-backup.', false)) {
            $this->warn('Dibatalkan.');

            return self::FAILURE;
        }

        foreach ($projects as $project) {
            $tenants->switchToProject($project);
            $this->wipe('tenant', array_keys($plan[$project->name]));
            $this->info("{$project->name}: dikosongkan.");
        }
        $this->wipe('master', array_keys($plan['(bersama / master)']));
        $this->info('Master: notifikasi, log aktivitas dan pengajuan akun dikosongkan.');

        return self::SUCCESS;
    }

    /** Row count of each table that exists on the connection. */
    private function counts(string $connection, array $tables): array
    {
        $counts = [];
        foreach ($tables as $table) {
            if (Schema::connection($connection)->hasTable($table)) {
                $counts[$table] = DB::connection($connection)->table($table)->count();
            }
        }

        return $counts;
    }

    /**
     * Empties the tables and starts their numbering again at 1. The numbering reset
     * (a schema statement, which would commit an open transaction) is skipped when
     * running inside a transaction, as the tests do.
     */
    private function wipe(string $connection, array $tables): void
    {
        $db = DB::connection($connection);
        $db->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $table) {
                $db->table($table)->delete();
                if ($db->transactionLevel() === 0) {
                    $db->statement('ALTER TABLE `'.$table.'` AUTO_INCREMENT = 1');
                }
            }
        } finally {
            $db->statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}

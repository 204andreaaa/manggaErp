<?php

namespace Tests\Feature\Erp;

use App\Models\Erp\ErpApprovalConfig;
use App\Models\Erp\ErpCustomer;
use App\Models\Erp\ErpProduct;
use App\Models\Erp\ErpSupplier;
use App\Models\Erp\ErpWarehouse;
use App\Models\Erp\Invoice;
use App\Models\Erp\Vehicle;
use App\Models\ExpenseType;
use Illuminate\Support\Facades\DB;
use Tests\ErpTestCase;
use Tests\Feature\Erp\Budget\BudgetFixtures;

/** erp:reset-test-data empties the test transactions and keeps users, roles and master data. */
class ResetTestDataTest extends ErpTestCase
{
    use BudgetFixtures;

    public function test_counting_deletes_nothing_and_execute_empties_transactions_but_keeps_master_data(): void
    {
        $admin = $this->loginAsBudgetAdmin();
        $wid = $this->widWithBudget(500000);
        $this->createAnnual($wid, 100000);
        Invoice::create(['code' => 'INV-T', 'invoice_number' => 'T-1', 'invoice_date' => '2026-12-01', 'status' => 'New', 'ppn_rate' => 0, 'pph_rate' => 0]);
        Vehicle::create(['plate_number' => 'B 1 TES', 'ownership' => 'Own', 'kind' => 'Mobil', 'is_active' => true]);
        $supplier = ErpSupplier::create(['supplier_code' => 'SUP-KEEP', 'name' => 'Supplier Tetap']);
        $product = ErpProduct::create(['product_code' => 'PRD-KEEP', 'name' => 'Produk Tetap', 'is_physical' => true, 'is_active' => true]);
        $warehouse = ErpWarehouse::create(['warehouse_code' => 'WH-KEEP', 'name' => 'Gudang Tetap', 'is_active' => true]);
        $config = ErpApprovalConfig::create(['record_type' => 'purchase_order', 'level' => 1, 'name' => 'L1', 'user_id' => $admin->id]);

        $this->artisan('erp:reset-test-data')->assertSuccessful();
        $this->assertSame(1, Invoice::withTrashed()->count(), 'counting only');
        $this->assertGreaterThan(0, ErpCustomer::count());

        $this->artisan('erp:reset-test-data', ['--execute' => true, '--force' => true])->assertSuccessful();

        foreach (['erp_budget_parents', 'erp_budget_customers', 'erp_sub_projects', 'erp_work_items', 'erp_annual_budget_plans', 'erp_invoices', 'erp_vehicles', 'erp_customers'] as $table) {
            $this->assertSame(0, DB::connection('tenant')->table($table)->count(), "{$table} is emptied");
        }
        $this->assertSame(0, DB::connection('master')->table('activity_logs')->count(), 'the testing log is emptied too');

        // kept
        $this->assertNotNull($admin->fresh());
        $this->assertTrue($admin->fresh()->hasRole('superadmin'));
        $this->assertNotNull($supplier->fresh());
        $this->assertNotNull($product->fresh());
        $this->assertNotNull($warehouse->fresh());
        $this->assertNotNull($config->fresh());
        $this->assertSame(7, ExpenseType::count());
    }
}

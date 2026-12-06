<?php

namespace Tests\Feature\Erp\Customer;

use App\Models\Erp\ErpCustomer;
use Tests\ErpTestCase;

/** Master Customer: per company, customers.* permissions, unused ones deleted, used ones only deactivated. */
class CustomerTest extends ErpTestCase
{
    private ?int $kamId = null;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'customer_code' => 'ift',
            'name' => 'PT IFT Indonesia',
            'npwp' => '01.234.567.8-901.000',
            'address' => 'Jl. Sudirman 1, Jakarta',
            'contact_name' => 'Budi',
            'contact_phone' => '0812000111',
            'contact_email' => 'budi@ift.test',
            'kam_user_id' => $this->kamId ??= $this->makeUser('staff')->id,
            'status' => 'active',
        ], $overrides);
    }

    public function test_finance_adds_and_edits_a_customer_with_its_kam(): void
    {
        $finance = $this->makeUser('finance');
        $kam = $this->makeUser('staff');

        $this->actingInProject($finance)
            ->post(route('erp.customers.store'), $this->payload(['kam_user_id' => $kam->id]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $customer = ErpCustomer::firstOrFail();
        $this->assertSame('IFT', $customer->customer_code, 'the code is stored upper case');
        $this->assertSame($kam->id, (int) $customer->kam_user_id);

        $this->put(route('erp.customers.update', $customer), $this->payload(['name' => 'PT IFT Baru', 'status' => 'inactive']))
            ->assertSessionHasNoErrors();
        $this->assertSame('PT IFT Baru', $customer->fresh()->name);
        $this->assertFalse($customer->fresh()->isActive());

        $this->get(route('erp.customers.index', ['status' => 'all']))->assertOk()
            ->assertSee('PT IFT Baru')->assertSee('Nonaktif');
    }

    public function test_the_code_is_unique_and_the_email_must_be_valid(): void
    {
        $this->actingInProject($this->makeUser('finance'));
        $this->post(route('erp.customers.store'), $this->payload());

        $this->post(route('erp.customers.store'), $this->payload(['customer_code' => 'IFT', 'contact_email' => 'bukan-email']))
            ->assertSessionHasErrors(['customer_code', 'contact_email']);
        $this->assertSame(1, ErpCustomer::count());
    }

    public function test_access_follows_the_customer_permissions(): void
    {
        $customer = ErpCustomer::create($this->payload(['customer_code' => 'AR']));

        // project roles only look (they pick the customer of a code project)
        $this->actingInProject($this->makeUser('admin_project'));
        $this->get(route('erp.customers.index'))->assertOk()->assertDontSee('Tambah Customer');
        $this->post(route('erp.customers.store'), $this->payload())->assertForbidden();

        // finance staff adds and edits, but deleting is for the head
        $this->actingInProject($this->makeUser('finance'));
        $this->delete(route('erp.customers.destroy', $customer))->assertForbidden();

        // a role without any customer permission sees nothing
        $this->actingInProject($this->makeUser('logistik'));
        $this->get(route('erp.customers.index'))->assertForbidden();

        // and another role can be given it from the Role page
        $this->actingInProject($this->makeUser('logistik', ['customers.view', 'customers.create']));
        $this->post(route('erp.customers.store'), $this->payload(['customer_code' => 'SURGE']))->assertSessionHasNoErrors();
        $this->assertNotNull(ErpCustomer::where('customer_code', 'SURGE')->first());
    }

    public function test_an_unused_customer_is_deleted_by_the_finance_head(): void
    {
        $customer = ErpCustomer::create($this->payload());

        $this->actingInProject($this->makeUser('head_finance'))
            ->delete(route('erp.customers.destroy', $customer))->assertSessionHas('success');

        $this->assertNull($customer->fresh());
    }

    public function test_the_index_shows_active_customers_by_default_and_searches(): void
    {
        ErpCustomer::create($this->payload(['customer_code' => 'IOH', 'name' => 'Indosat Ooredoo Hutchison']));
        ErpCustomer::create($this->payload(['customer_code' => 'OLD', 'name' => 'Customer Lama', 'status' => 'inactive']));

        $this->actingInProject($this->makeUser('head_finance'));
        $this->get(route('erp.customers.index'))->assertOk()
            ->assertSee('Indosat Ooredoo Hutchison')->assertDontSee('Customer Lama');
        $this->get(route('erp.customers.index', ['status' => 'all', 'q' => 'lama']))->assertOk()
            ->assertSee('Customer Lama')->assertDontSee('Indosat Ooredoo Hutchison');
    }
}

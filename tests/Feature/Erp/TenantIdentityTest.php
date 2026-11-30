<?php

namespace Tests\Feature\Erp;

use Illuminate\Http\UploadedFile;
use Tests\Feature\Erp\PurchaseOrder\PurchaseOrderTestCase;

/** Each project (tenant) is one PT: the superadmin sets its identity, and it is the letterhead of the PO. */
class TenantIdentityTest extends PurchaseOrderTestCase
{
    public function test_superadmin_sets_the_pt_identity_and_the_po_prints_it(): void
    {
        $admin = $this->makeUser('superadmin');

        $this->actingInProject($admin)->put(route('erp.projects.update', $this->project), [
            'name' => 'Imprima', 'is_active' => 1,
            'legal_name' => 'PT Intertel Media Prima', 'address' => "Jl. Contoh No. 1\nJakarta 12345",
            'phone' => '021-1234567', 'tax_number' => '01.234.567.8-901.000',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 80),
        ])->assertSessionHasNoErrors();

        $project = $this->project->fresh();
        $this->assertSame('PT Intertel Media Prima', $project->letterheadName());
        $this->assertNotNull($project->logoUrl());
        @unlink(public_path($project->logo_path));

        $po = $this->makeApprovedPo($this->makeApprovedRf([['name' => 'Kabel', 'qty' => 1, 'unit_cost' => 100_000]]), ['invoice_to' => null, 'attention_to' => null]);
        $this->get(route('erp.purchase-orders.print', $po))->assertOk()
            ->assertSee('PT Intertel Media Prima')
            ->assertSee('Finance PT Intertel Media Prima')
            ->assertSee('Jakarta 12345')
            ->assertSee('01.234.567.8-901.000')
            ->assertDontSee('Mandiri Daya Utama');
    }

    public function test_the_tenant_pages_call_it_perusahaan_and_show_the_legal_name(): void
    {
        $this->project->update(['legal_name' => 'PT Mandiri Daya Utama Nusantara']);
        $admin = $this->makeUser('superadmin');

        $this->actingInProject($admin)->get(route('projects.switch', ['select' => 1]))->assertOk()
            ->assertSee('PERUSAHAAN')->assertSee('Identitas PT')->assertSee('PT Mandiri Daya Utama Nusantara');
        $this->get(route('erp.projects.index'))->assertOk()
            ->assertSee('Perusahaan (Tenant)')->assertSee('PT Mandiri Daya Utama Nusantara');
    }

    public function test_the_navbar_shows_the_open_company_and_switches_to_another_one(): void
    {
        $this->project->update(['name' => 'Mandau', 'legal_name' => 'PT Mandiri Daya Utama Nusantara']);
        $imprima = \App\Models\Project::create(['name' => 'Imprima', 'legal_name' => 'PT Intertel Media Prima',
            'db_name' => 'mangga_test_imprima_unused', 'is_active' => true]);
        $staff = $this->makeUser('staff');

        // one company: the badge shows it, nothing to switch to
        $this->actingInProject($staff)->get(route('erp.request-form.index'))->assertOk()
            ->assertSee('navCompanySwitcher', false)->assertDontSee('Pindah Perusahaan');

        // two companies: a switch list in the badge and "Ganti Perusahaan" in the user menu
        $imprima->users()->attach($staff->id);
        $this->get(route('erp.request-form.index'))->assertOk()
            ->assertSee('Pindah Perusahaan')->assertSee('PT Intertel Media Prima')->assertSee('Ganti Perusahaan');

        $this->post(route('projects.switch.process'), ['project_id' => $imprima->id])
            ->assertRedirect(route('dashboard'))->assertSessionHas('project_id', $imprima->id);
    }

    public function test_the_tenant_admin_menu_is_for_the_superadmin_only(): void
    {
        $url = route('erp.projects.index');

        $this->actingInProject($this->makeUser('admin'))->get(route('erp.request-form.index'))->assertOk()->assertDontSee($url);
        $this->get($url)->assertForbidden();

        $this->actingInProject($this->makeUser('superadmin'))->get(route('erp.request-form.index'))->assertOk()->assertSee($url);
    }

    public function test_the_company_page_loads_bootstrap_so_its_dialogs_open(): void
    {
        $this->actingInProject($this->makeUser('superadmin'))->get(route('projects.switch', ['select' => 1]))->assertOk()
            ->assertSee('data-bs-target="#modalEditProject'.$this->project->id.'"', false)
            ->assertSee('id="modalEditProject'.$this->project->id.'"', false)
            ->assertSee('sneat/assets/vendor/js/bootstrap.js', false);
    }

    public function test_a_rejected_logo_says_why_and_reopens_the_dialog(): void
    {
        $admin = $this->makeUser('superadmin');
        $from = route('projects.switch', ['select' => 1]);

        $this->actingInProject($admin)->from($from)->put(route('erp.projects.update', $this->project), [
            'name' => 'Imprima', 'is_active' => 1, '_edit_project' => $this->project->id,
            'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        ])->assertRedirect($from)->assertSessionHasErrors('logo');

        $this->get($from)->assertOk()
            ->assertSee('Perubahan belum tersimpan.')
            ->assertSee('Logo harus berupa gambar PNG, JPG atau WEBP')
            ->assertSee("getElementById('modalEditProject".$this->project->id."')", false);

        $this->from($from)->put(route('erp.projects.update', $this->project), [
            'name' => 'Imprima', 'is_active' => 1, 'logo' => UploadedFile::fake()->image('big.png')->size(3000),
        ])->assertSessionHasErrors(['logo' => 'Ukuran logo maksimal 2 MB.']);
        $this->assertNull($this->project->fresh()->logo_path);
    }

    public function test_the_superadmin_edits_a_company_right_after_login_before_opening_one(): void
    {
        // no project_id in the session yet: the company page is the first page after login
        $from = route('projects.switch');
        $this->actingAs($this->makeUser('superadmin'))->from($from)->put(route('erp.projects.update', $this->project), [
            'name' => 'Imprima', 'is_active' => 1, 'legal_name' => 'PT Intertel Media Prima',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 80),
        ])->assertRedirect($from)->assertSessionHas('success');

        $project = $this->project->fresh();
        $this->assertSame('PT Intertel Media Prima', $project->legal_name);
        $this->assertNotNull($project->logoUrl());
        @unlink(public_path($project->logo_path));

        // other ERP pages still need a company first
        $this->get(route('erp.request-form.index'))->assertRedirect(route('projects.switch'));
    }

    public function test_only_the_superadmin_changes_the_pt_identity(): void
    {
        $this->actingInProject($this->makeUser('admin'))->put(route('erp.projects.update', $this->project), [
            'name' => 'X', 'is_active' => 1, 'legal_name' => 'PT Palsu',
        ])->assertForbidden();

        $this->assertNull($this->project->fresh()->legal_name);
    }
}

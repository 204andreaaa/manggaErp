<?php

namespace Tests\Feature\Erp\PurchaseOrder;

use App\Models\Erp\ErpApproval;
use App\Models\Erp\ErpGoodsReceipt;
use App\Models\Erp\ErpPaymentAdvice;
use App\Models\Erp\ErpPurchaseOrder;
use App\Models\Erp\RequestForm;

/**
 * Pages that used to open for anyone logged in: they now need the module's
 * permission, or the user takes part in the document (owner, RF requester,
 * approver).
 */
class PagePermissionTest extends PurchaseOrderTestCase
{
    private RequestForm $rf;

    private ErpPurchaseOrder $po;

    private ErpGoodsReceipt $gr;

    private ErpPaymentAdvice $pa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rf = $this->makeApprovedRf([['name' => 'Kabel', 'qty' => 2, 'unit_cost' => 100_000]]);
        $this->po = $this->makeApprovedPo($this->rf);
        $this->gr = ErpGoodsReceipt::create(['do_no' => 'GR-PERM', 'erp_purchase_order_id' => $this->po->id, 'status' => 'Recorded']);
        $this->pa = ErpPaymentAdvice::create([
            'supplier_invoice_no' => 'SI-PERM', 'erp_purchase_order_id' => $this->po->id, 'supplier_id' => $this->po->supplier_id,
            'invoice_no' => 'INV-PERM', 'total_invoice_amount' => 200_000, 'total_invoice_amount_with_tax' => 200_000,
            'sum_payment_amount' => 0, 'sum_payment_amount_with_tax' => 0, 'outstanding' => 200_000,
            'status' => 'Draft', 'approval_status' => 'Draft', 'payment_closed' => false,
        ]);
    }

    public function test_an_outsider_is_refused_everywhere(): void
    {
        $this->actingInProject($this->makeUser('staff'));

        foreach ([
            route('erp.purchase-orders.index'),
            route('erp.purchase-orders.show', $this->po),
            route('erp.purchase-orders.print', $this->po),
            route('erp.procurement.dashboard'),
            route('erp.goods-receipts.show', $this->gr),
            route('erp.goods-receipts.print', $this->gr),
            route('erp.payment-advices.index'),
            route('erp.payment-advices.create'),
            route('erp.payment-advices.show', $this->pa),
            route('erp.stocks.index'),
            route('erp.work-items.next-code'),
            route('erp.hr.attendances.index'),
            route('erp.hr.payroll.index'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('erp.payment-advices.datatable'))->assertForbidden();
        $this->post(route('erp.stocks.datatable'))->assertForbidden();
        $this->post(route('erp.purchase-orders.submit', $this->po))->assertForbidden();

        // somebody else's RF: not without request_forms.view
        $this->actingInProject($this->makeUser('nobody_role', [], []));
        \App\Models\Role::where('slug', 'nobody_role')->update(['permissions' => json_encode([])]);
        $this->get(route('erp.request-form.show', $this->rf))->assertForbidden();
        $this->post(route('erp.request-form.notes.store', $this->rf), ['content' => 'x'])->assertForbidden();
    }

    public function test_people_on_the_document_still_open_it(): void
    {
        // the RF requester follows the PO of their RF
        $requester = $this->makeUser('staff');
        $this->rf->update(['created_by_id' => $requester->id]);
        $this->actingInProject($requester);
        $this->get(route('erp.purchase-orders.show', $this->po))->assertOk();
        $this->get(route('erp.purchase-orders.print', $this->po))->assertOk();
        $this->get(route('erp.purchase-orders.index'))->assertForbidden();

        // an approver named on a step of the PA
        $approver = $this->makeUser('staff');
        ErpApproval::create(['payment_advice_id' => $this->pa->id, 'level' => 1, 'round' => 1, 'status' => 'Pending', 'assigned_to_user_id' => $approver->id]);
        $this->actingInProject($approver);
        $this->get(route('erp.payment-advices.show', $this->pa))->assertOk();
        $this->get(route('erp.payment-advices.index'))->assertForbidden();

        // the PO verifier named in Approval Config
        $verifier = $this->makeUser('staff');
        \App\Models\Erp\ErpApprovalConfig::create(['record_type' => 'po_verification', 'level' => 1, 'name' => 'Verifikasi PO', 'user_id' => $verifier->id]);
        $this->actingInProject($verifier);
        $this->get(route('erp.purchase-orders.show', $this->po))->assertOk();

        // the module's own people
        $this->actingInProject($this->makeUser('finance'));
        $this->get(route('erp.payment-advices.index'))->assertOk();
        $this->get(route('erp.payment-advices.show', $this->pa))->assertOk();
        $this->get(route('erp.goods-receipts.show', $this->gr))->assertOk();
        $this->actingInProject($this->makeUser('head_logistic'));
        $this->get(route('erp.stocks.index'))->assertOk();
        $this->get(route('erp.purchase-orders.index'))->assertOk();
        $this->get(route('erp.goods-receipts.print', $this->gr))->assertOk();
    }
}

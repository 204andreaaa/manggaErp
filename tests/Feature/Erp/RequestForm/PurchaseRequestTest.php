<?php

namespace Tests\Feature\Erp\RequestForm;

use App\Models\Erp\PurchaseRequest;
use App\Models\Erp\PurchaseRequestItem;
use App\Models\Erp\RequestForm;
use App\Models\Erp\RequestFormItem;
use Tests\ErpTestCase;

class PurchaseRequestTest extends ErpTestCase
{
    use RequestFormFixtures;

    private function postPr($user, RequestForm $rf, array $lines, array $extra = [])
    {
        return $this->actingInProject($user)
            ->from(route('erp.request-form.show', $rf))
            ->post(route('erp.purchase-requests.store', $rf), array_merge(['items' => $lines], $extra));
    }

    private function line(RequestFormItem $item, float $qty): array
    {
        return ['request_form_item_id' => $item->id, 'pr_requested_qty' => $qty, 'required_qty' => (float) $item->qty];
    }

    public function test_logistik_creates_one_pr_and_rf_item_statuses_follow(): void
    {
        $requester = $this->makeUser('staff');
        $logistik = $this->makeUser('logistik');
        $rf = $this->approvedRf($requester, [
            $this->itemPayload(['product_name' => 'A', 'qty' => 10]),
            $this->itemPayload(['product_name' => 'B', 'qty' => 4]),
        ]);
        $a = $rf->items->firstWhere('product_name', 'A');
        $b = $rf->items->firstWhere('product_name', 'B');

        $this->postPr($logistik, $rf, [$this->line($a, 4), $this->line($b, 4)])
            ->assertRedirect(route('erp.request-form.show', $rf))
            ->assertSessionHas('success');

        $pr = PurchaseRequest::with('items')->sole();
        $this->assertSame($rf->id, (int) $pr->request_form_id);
        $this->assertSame('Submitted', $pr->status);
        $this->assertSame($logistik->name, $pr->requestor);
        $this->assertSame((int) $rf->expense_type_id, (int) $pr->expense_type_id, 'the PR takes the RF\'s expense type');
        $this->assertMatchesRegularExpression('/^PR-\d{4}-\d{2}-00001$/', $pr->pr_no);
        $this->assertCount(2, $pr->items);

        $this->assertSame(['4.00', 'Ordered'], [$a->fresh()->qty_fulfilled, $a->fresh()->status]);
        $this->assertSame(['4.00', 'Completed'], [$b->fresh()->qty_fulfilled, $b->fresh()->status]);

        // One PR per RF: the rest of A (6) is not requested, and a second PR is refused.
        $this->postPr($logistik, $rf, [$this->line($a, 6)])->assertSessionHas('error');
        $this->assertSame(1, PurchaseRequest::count());
        $this->assertSame(['4.00', 'Ordered'], [$a->fresh()->qty_fulfilled, $a->fresh()->status]);

        $this->get(route('erp.purchase-requests.show', $pr))->assertOk()->assertSee($pr->pr_no)
            ->assertSee('sisa 6,00 tidak diajukan / tidak dibeli');
        $this->get(route('erp.purchase-request-items.show', $pr->items->first()))->assertOk();
        $this->get(route('erp.request-form.show', $rf))->assertOk()->assertSee($pr->pr_no);
    }

    public function test_user_without_create_pr_permission_is_refused(): void
    {
        $requester = $this->makeUser('staff');
        $rf = $this->approvedRf($requester);
        $item = $rf->items->first();

        $this->postPr($requester, $rf, [$this->line($item, 1)])->assertForbidden();

        $this->assertSame(0, PurchaseRequest::count());
        $this->assertSame(['0.00', 'Requested'], [$item->fresh()->qty_fulfilled, $item->fresh()->status]);
    }

    public function test_role_with_create_pr_permission_can_create_pr(): void
    {
        $requester = $this->makeUser('staff');
        $buyer = $this->makeUser('procurement', ['request_forms.create_pr']);
        $rf = $this->approvedRf($requester);

        $this->postPr($buyer, $rf, [$this->line($rf->items->first(), 5)])->assertSessionHas('success');

        $this->assertSame(1, PurchaseRequest::count());
        $this->assertSame('Completed', $rf->items->first()->fresh()->status);
    }

    public function test_pr_validation(): void
    {
        $logistik = $this->makeUser('logistik');
        $rf = $this->approvedRf($this->makeUser('staff'));
        $item = $rf->items->first();

        $this->postPr($logistik, $rf, [])->assertSessionHasErrors('items');
        $this->postPr($logistik, $rf, [['request_form_item_id' => 999999, 'pr_requested_qty' => 0, 'required_qty' => null]])
            ->assertSessionHasErrors(['items.0.request_form_item_id', 'items.0.pr_requested_qty', 'items.0.required_qty']);

        $this->assertSame(0, PurchaseRequest::count());
        $this->assertSame('Requested', $item->fresh()->status);
    }

    public function test_pr_cannot_be_created_from_an_rf_that_is_not_approved(): void
    {

        $logistik = $this->makeUser('logistik');
        $rf = $this->createRfViaHttp($this->makeUser('staff'));

        $this->postPr($logistik, $rf, [$this->line($rf->items()->first(), 1)])->assertForbidden();
        $this->assertSame(0, PurchaseRequest::count());
    }

    public function test_pr_cannot_include_items_from_another_rf(): void
    {

        $logistik = $this->makeUser('logistik');
        $requester = $this->makeUser('staff');
        $rf = $this->approvedRf($requester);
        $otherItem = $this->createRfViaHttp($requester)->items()->first();

        $this->postPr($logistik, $rf, [$this->line($otherItem, 1)])->assertSessionHasErrors('items.0.request_form_item_id');
        $this->assertSame('Requested', $otherItem->fresh()->status);
    }

    public function test_deleting_a_pr_rolls_back_rf_item_fulfilment(): void
    {
        $logistik = $this->makeUser('logistik');
        $rf = $this->approvedRf($this->makeUser('staff'), [$this->itemPayload(['qty' => 10])]);
        $item = $rf->items->first();

        $this->postPr($logistik, $rf, [$this->line($item, 3)]);
        $pr = PurchaseRequest::sole();
        $this->assertSame(['3.00', 'Ordered'], [$item->fresh()->qty_fulfilled, $item->fresh()->status]);

        $this->actingInProject($logistik)->from(route('erp.request-form.show', $rf))
            ->delete(route('erp.purchase-requests.destroy', $pr))
            ->assertRedirect(route('erp.request-form.show', $rf))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($pr);
        $this->assertSame(['0.00', 'Requested'], [$item->fresh()->qty_fulfilled, $item->fresh()->status]);
        $this->assertSame(0, PurchaseRequest::count());

        // once deleted, the RF can get a new PR
        $this->postPr($logistik, $rf, [$this->line($item, 10)])->assertSessionHas('success');
        $this->assertSame(['10.00', 'Completed'], [$item->fresh()->qty_fulfilled, $item->fresh()->status]);
    }

    public function test_pr_qty_cannot_exceed_the_rf_qty(): void
    {
        $logistik = $this->makeUser('logistik');
        $rf = $this->approvedRf($this->makeUser('staff'), [$this->itemPayload(['product_name' => 'Kabel', 'qty' => 10])]);
        $item = $rf->items->first();

        $this->postPr($logistik, $rf, [$this->line($item, 10.5)])
            ->assertSessionHas('error', 'Qty PR tidak boleh melebihi qty RF: Kabel (maksimal 10).');
        $this->assertSame(0, PurchaseRequest::count());
        $this->assertSame(['0.00', 'Requested'], [$item->fresh()->qty_fulfilled, $item->fresh()->status]);

        // the modal: max on the input, the note, and the checker that disables Save
        $this->actingInProject($logistik)->get(route('erp.request-form.show', $rf))->assertOk()
            ->assertSee('data-rf-qty="10"', false)
            ->assertSee('function checkPrQty()', false)
            ->assertSee('tidak diajukan dan tidak akan dibeli', false);
    }

    public function test_a_pr_with_an_active_po_cannot_be_deleted_and_the_rf_gets_no_second_pr(): void
    {
        $logistik = $this->makeUser('logistik');
        $rf = $this->approvedRf($this->makeUser('staff'));
        $item = $rf->items->first();
        $this->postPr($logistik, $rf, [$this->line($item, 1)]);
        $pr = PurchaseRequest::sole();

        $show = $this->actingInProject($logistik)->get(route('erp.request-form.show', $rf))->getContent();
        $this->assertStringNotContainsString('data-bs-target="#createPrModal"', $show, 'no Create PR once the RF has one');

        $po = \App\Models\Erp\ErpPurchaseOrder::create(['po_no' => 'PO-PRDEL-'.$rf->id, 'request_form_id' => $rf->id, 'status' => 'Draft']);
        $this->actingInProject($logistik)->delete(route('erp.purchase-requests.destroy', $pr))
            ->assertSessionHas('error', 'PR tidak dapat dihapus karena sudah ada PO (PO-PRDEL-'.$rf->id.'). Cancel PO-nya terlebih dahulu.');
        $this->assertNotSoftDeleted($pr);

        $po->update(['status' => 'Cancelled']);
        $this->delete(route('erp.purchase-requests.destroy', $pr))->assertSessionHas('success');
    }

    public function test_user_without_delete_pr_permission_cannot_delete_a_pr(): void
    {
        $logistik = $this->makeUser('logistik');
        $requester = $this->makeUser('staff');
        $rf = $this->approvedRf($requester);
        $item = $rf->items->first();
        $this->postPr($logistik, $rf, [$this->line($item, 2)]);
        $pr = PurchaseRequest::sole();

        $this->actingInProject($requester)->delete(route('erp.purchase-requests.destroy', $pr))->assertForbidden();
        $this->assertNotSoftDeleted($pr);
        $this->assertSame('2.00', $item->fresh()->qty_fulfilled);

        $remover = $this->makeUser('procurement', ['request_forms.delete_pr']);
        $this->actingInProject($remover)->delete(route('erp.purchase-requests.destroy', $pr))->assertSessionHas('success');
        $this->assertSoftDeleted($pr);
        $this->assertSame(1, PurchaseRequestItem::count(), 'PR line rows are kept with the soft-deleted PR');
    }
}

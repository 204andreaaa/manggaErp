<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Erp\RequestForm;
use App\Models\Erp\PurchaseRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PurchaseRequestController extends Controller
{
    public function store(Request $request, RequestForm $requestForm)
    {
        $u = auth()->user();
        abort_unless(
            $u->hasPermission('request_forms.create_pr'),
            403,
            'Hanya Logistik atau Super Admin yang dapat membuat PR.'
        );
        abort_unless($requestForm->status === 'Approved', 403, 'PR hanya dapat dibuat dari Request Form yang sudah Approved.');

        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.request_form_item_id' => [
                'required',
                Rule::exists('request_form_items', 'id')->where('request_form_id', $requestForm->id),
            ],
            'items.*.pr_requested_qty' => 'required|numeric|min:0.01',
            'items.*.required_qty' => 'required|numeric',
        ]);

        // One PR per RF, so the PO has a single source. Lines left out, or ordered for less
        // than the RF asked, are not bought: the rest is simply not requested.
        // A second PR only covers what an approved RF revision added (see RequestForm::needsPr).
        if ($requestForm->status !== 'Approved') {
            return redirect()->back()->with('error', 'PR hanya bisa dibuat dari Request Form yang sudah Approved.');
        }
        if (! $requestForm->needsPr()) {
            return redirect()->back()->with('error', 'Request Form ini sudah punya PR. Satu RF hanya boleh satu PR; hapus PR yang ada dulu jika perlu diganti.');
        }
        $rfItems = $requestForm->items()->get()->keyBy('id');
        $over = [];
        foreach ($data['items'] as $item) {
            $rfItem = $rfItems[$item['request_form_item_id']];
            $open = max(0, (float) $rfItem->qty - $rfItem->prQty());
            if ((float) $item['pr_requested_qty'] > $open + 0.00001) {
                $over[] = $rfItem->product_name.' (maksimal '.rtrim(rtrim(number_format($open, 2, '.', ''), '0'), '.').')';
            }
        }
        if ($over) {
            return redirect()->back()->with('error', 'Qty PR tidak boleh melebihi qty RF: '.implode(', ', $over).'.');
        }

        DB::transaction(function () use ($data, $requestForm, $request) {
            $pr = PurchaseRequest::create([
                'pr_no' => $this->generatePrNo(),
                'request_form_id' => $requestForm->id,
                'requestor' => auth()->user()->name ?? 'System',
                'pr_date' => now(),
                'status' => 'Submitted',
                // jenis biaya ikut RF (satu jenis per RF)
                'expense_type_id' => $requestForm->expense_type_id,
            ]);

            foreach ($data['items'] as $item) {
                if ($item['pr_requested_qty'] > 0) {
                    $pr->items()->create([
                        'request_form_item_id' => $item['request_form_item_id'],
                        'required_qty' => $item['required_qty'],
                        'pr_requested_qty' => $item['pr_requested_qty'],
                    ]);

                    // Update qty_fulfilled and status on RF item
                    $rfItem = \App\Models\Erp\RequestFormItem::find($item['request_form_item_id']);
                    if ($rfItem) {
                        $newFulfilled = (float) $rfItem->qty_fulfilled + (float) $item['pr_requested_qty'];
                        $rfItem->update([
                            'qty_fulfilled' => $newFulfilled,
                            'status' => $newFulfilled >= (float) $rfItem->qty ? 'Completed' : 'Ordered',
                        ]);
                    }
                }
            }
        });

        return redirect()->back()->with('success', 'Purchase Request created successfully.');
    }
    
    public function show(PurchaseRequest $purchaseRequest)
    {
        abort_unless($purchaseRequest->requestForm, 404);
        abort_unless(auth()->user()->hasPermission('request_forms.view') || $this->isInvolvedIn([$purchaseRequest->requestForm->approvals()], $purchaseRequest->requestForm->created_by_id), 403);

        $purchaseRequest->load([
            'requestForm',
            'items.requestFormItem.erpProduct.brand',
            'items.requestFormItem.erpProduct.productModel'
        ]);
        return view('erp.purchase_requests.show', compact('purchaseRequest'));
    }
    
    public function destroy(PurchaseRequest $purchaseRequest)
    {
        $u = auth()->user();
        abort_unless(
            $u->hasPermission('request_forms.delete_pr') ||
            ($u->hasPermission('request_forms.create_pr') && strtolower($u->name) === strtolower($purchaseRequest->requestor)),
            403,
            'Hanya divisi Logistik atau Super Admin yang berhak menghapus Purchase Request ini.'
        );

        // A PR cancelled by an RF revision is history (its qty was already given back to the RF).
        if ($purchaseRequest->status === 'Cancelled') {
            return redirect()->back()->with('error', 'PR yang sudah dibatalkan disimpan sebagai riwayat dan tidak bisa dihapus.');
        }

        // The PO is made from this PR; it stays while a PO on the RF is still active.
        $activePo = $purchaseRequest->requestForm?->purchaseOrders()->where('status', '!=', 'Cancelled')->pluck('po_no');
        if ($activePo && $activePo->isNotEmpty()) {
            return redirect()->back()->with('error', 'PR tidak dapat dihapus karena sudah ada PO ('.$activePo->join(', ').'). Cancel PO-nya terlebih dahulu.');
        }

        DB::transaction(function() use ($purchaseRequest) {
            foreach ($purchaseRequest->items as $prItem) {
                $rfItem = $prItem->requestFormItem;
                if ($rfItem) {
                    $newFulfilled = max(0, (float) $rfItem->qty_fulfilled - (float) $prItem->pr_requested_qty);
                    $rfItem->update([
                        'qty_fulfilled' => $newFulfilled,
                        'status' => $newFulfilled > 0 ? 'Ordered' : 'Requested',
                    ]);
                }
            }
            $purchaseRequest->delete();
        });

        return redirect()->back()->with('success', 'Purchase Request deleted successfully.');
    }

    private function generatePrNo()
    {
        $prefix = 'PR-'.now()->format('Y-m').'-';
        $latest = PurchaseRequest::withTrashed()
            ->where('pr_no', 'like', $prefix.'%')
            ->orderByRaw('CAST(SUBSTRING(pr_no, '.(strlen($prefix) + 1).') AS UNSIGNED) DESC')
            ->value('pr_no');

        $num = 0;
        if ($latest && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $latest, $match)) {
            $num = (int) $match[1];
        }

        return $prefix.str_pad($num + 1, 5, '0', STR_PAD_LEFT);
    }
}

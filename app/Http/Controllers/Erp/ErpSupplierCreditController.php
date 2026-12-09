<?php

namespace App\Http\Controllers\Erp;

use App\Http\Controllers\Controller;
use App\Models\Erp\ErpSupplier;
use App\Models\Erp\ErpSupplierCredit;
use App\Models\Erp\ErpSupplierCreditSettlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Saldo Supplier: over-payments that the supplier still owes back. They appear by
 * themselves when a paid PO is revised / reduced below what was paid. Finance closes
 * them with a refund (recorded here) or by cutting them from another termin of the same
 * supplier (on the termin's Mark as Paid).
 */
class ErpSupplierCreditController extends Controller
{
    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('supplier_credits.view') || $user->hasPermission('supplier_credits.manage');
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $credits = ErpSupplierCredit::with(['supplier', 'purchaseOrder'])
            ->when($request->input('status', 'Open'), fn ($q, $s) => $s === 'all' ? $q : $q->where('status', $s))
            ->when($request->supplier_id, fn ($q, $id) => $q->where('supplier_id', $id))
            ->latest()->paginate(25)->withQueryString();
        $openTotal = (float) ErpSupplierCredit::where('status', 'Open')->sum('remaining');
        $suppliers = ErpSupplier::whereIn('id', ErpSupplierCredit::select('supplier_id'))->orderBy('name')->get();

        return view('erp.supplier_credits.index', compact('credits', 'openTotal', 'suppliers'));
    }

    public function show(ErpSupplierCredit $supplierCredit)
    {
        abort_unless($this->canView(), 403);
        $supplierCredit->load(['supplier', 'purchaseOrder', 'createdBy', 'settlements.user', 'settlements.termin.paymentAdvice.purchaseOrder']);
        $canManage = auth()->user()->hasPermission('supplier_credits.manage');

        return view('erp.supplier_credits.show', ['credit' => $supplierCredit, 'canManage' => $canManage]);
    }

    /** The supplier transferred (part of) the over-payment back. */
    public function refund(Request $request, ErpSupplierCredit $supplierCredit)
    {
        abort_unless(auth()->user()->hasPermission('supplier_credits.manage'), 403);
        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
            'date' => 'required|date',
            'reference' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:1000',
            'proof' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $error = DB::connection('tenant')->transaction(function () use ($data, $request, $supplierCredit) {
            $credit = ErpSupplierCredit::whereKey($supplierCredit->id)->lockForUpdate()->firstOrFail();
            if ($credit->status !== 'Open') {
                return 'Saldo ini sudah Closed.';
            }
            if ((float) $data['amount'] > (float) $credit->remaining + 0.005) {
                return 'Refund maksimal sisa saldo Rp '.number_format($credit->remaining, 0, ',', '.').'.';
            }
            ErpSupplierCreditSettlement::create([
                'erp_supplier_credit_id' => $credit->id,
                'type' => 'refund',
                'amount' => $data['amount'],
                'date' => $data['date'],
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'proof' => $request->hasFile('proof') ? $request->file('proof')->store('erp/supplier-credits', 'public') : null,
                'user_id' => auth()->id(),
            ]);
            $credit->settle((float) $data['amount']);

            return null;
        });

        if ($error) {
            return redirect()->back()->with('error', $error)->withInput();
        }

        return redirect()->route('erp.supplier-credits.show', $supplierCredit)->with('success', 'Refund dicatat. Sisa saldo Rp '.number_format($supplierCredit->fresh()->remaining, 0, ',', '.').'.');
    }
}

<?php

namespace App\Http\Controllers\Erp;

use App\Helpers\NotificationHelper;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Erp\ErpCustomer;
use App\Models\Erp\ErpWorkItem;
use App\Models\Erp\Invoice;
use App\Models\Erp\InvoiceDetail;
use App\Models\Erp\InvoicePayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Customer invoices (money coming in): the invoice, its lines per WID and the
 * payments received. Amount and status are always recalculated, never typed in.
 */
class InvoiceController extends Controller
{
    private function authorizeTo(string $action): void
    {
        abort_unless(auth()->user()->hasPermission("invoices.{$action}"), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeTo('view');

        $invoices = Invoice::query()
            ->when(in_array($request->query('status'), Invoice::STATUSES, true), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->query('q').'%';
                $q->where(fn ($w) => $w->where('code', 'like', $term)->orWhere('invoice_number', 'like', $term)
                    ->orWhere('customer_name', 'like', $term)->orWhere('top', 'like', $term));
            })
            ->latest('invoice_date')->latest('id')
            ->paginate(50)->withQueryString();

        $totals = Invoice::selectRaw('SUM(invoice_amount) amount, SUM(total_amount) total, SUM(amount_due) due, SUM(amount_paid) paid, SUM(outstanding) outstanding')->first();

        return view('erp.invoices.index', [
            'invoices' => $invoices,
            'totals' => $totals,
        ]);
    }

    public function create()
    {
        $this->authorizeTo('create');

        return view('erp.invoices.form', $this->formData() + [
            'invoice' => new Invoice([
                'invoice_date' => now(),
                // starts from the default rates the admin set; Finance may change them per invoice
                'ppn_rate' => AppSetting::get(AppSetting::INVOICE_PPN_RATE, '0'),
                'pph_rate' => AppSetting::get(AppSetting::INVOICE_PPH_RATE, '0'),
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeTo('create');
        $data = $this->validateHeader($request);

        $invoice = DB::connection('tenant')->transaction(function () use ($data) {
            return Invoice::create($data + [
                'code' => $this->nextCode(Invoice::withTrashed(), 'INV-'),
                'created_by_id' => auth()->id(),
                'updated_by_id' => auth()->id(),
            ]);
        });

        NotificationHelper::pushLive('invoice', $invoice->id, 'created');

        return redirect()->route('erp.invoices.show', $invoice)
            ->with('success', "Invoice {$invoice->code} dibuat. Tambahkan rincian per WID di bawah.");
    }

    public function show(Invoice $invoice)
    {
        $this->authorizeTo('view');
        $invoice->load(['customer', 'details.workItem', 'details.subProject', 'details.budgetParent', 'details.createdBy', 'payments.createdBy', 'createdBy']);

        return view('erp.invoices.show', [
            'invoice' => $invoice,
            // Account -> Project -> Work Id, filtered step by step in the form
            'budgetParents' => \App\Models\Erp\ErpBudgetParent::orderBy('name')->get(['id', 'budget_code', 'name']),
            'subProjects' => \App\Models\Erp\ErpSubProject::orderBy('sub_project_code')->get(['id', 'budget_parent_id', 'sub_project_code', 'name']),
            'workItems' => ErpWorkItem::with('subProject:id,budget_parent_id')->orderBy('wid_code')->get(['id', 'sub_project_id', 'wid_code', 'name']),
        ]);
    }

    public function edit(Invoice $invoice)
    {
        $this->authorizeTo('update');

        return view('erp.invoices.form', $this->formData($invoice) + ['invoice' => $invoice]);
    }

    public function update(Request $request, Invoice $invoice)
    {
        $this->authorizeTo('update');
        $data = $this->validateHeader($request, $invoice);

        DB::connection('tenant')->transaction(function () use ($invoice, $data) {
            $invoice->update($data + ['updated_by_id' => auth()->id()]);
            $invoice->recalculate();
            // new tax rates may not leave the customer owing less than they already paid
            if ((float) $invoice->amount_paid > (float) $invoice->amount_due + 0.005) {
                throw ValidationException::withMessages([
                    'ppn_rate' => 'Dengan pajak ini nilai yang harus dibayar customer (Rp '.number_format((float) $invoice->amount_due, 0, ',', '.')
                        .') lebih kecil dari yang sudah dibayar (Rp '.number_format((float) $invoice->amount_paid, 0, ',', '.').').',
                ]);
            }
        });

        NotificationHelper::pushLive('invoice', $invoice->id, 'updated');

        return redirect()->route('erp.invoices.show', $invoice)->with('success', 'Invoice diperbarui.');
    }

    public function destroy(Invoice $invoice)
    {
        $this->authorizeTo('delete');

        // once money came in the invoice is part of the books; remove the payments first
        if ($invoice->payments()->exists()) {
            return redirect()->back()->with('error', 'Invoice yang sudah ada pembayarannya tidak bisa dihapus. Hapus dulu pembayarannya.');
        }

        $invoice->delete();
        NotificationHelper::pushLive('invoice', $invoice->id, 'deleted');

        return redirect()->route('erp.invoices.index')->with('success', "Invoice {$invoice->code} dihapus.");
    }

    public function storeDetail(Request $request, Invoice $invoice)
    {
        $this->authorizeTo('update');

        // Like the Salesforce form: Account, Project and Work Id are all required. The WID
        // decides the other two, so a picked Account/Project must be the WID's own.
        $data = $request->validate([
            'budget_parent_id' => ['nullable', 'integer'],
            'sub_project_id' => ['nullable', 'integer'],
            'work_item_id' => ['required', Rule::exists('erp_work_items', 'id')->whereNull('deleted_at')],
            'terms' => ['required', 'string', 'max:100'],
            'currency' => ['required', Rule::in(array_keys(InvoiceDetail::CURRENCIES))],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999999'],
            'received_doc_date' => ['nullable', 'date'],
            'po_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $wid = ErpWorkItem::with('subProject')->findOrFail($data['work_item_id']);
        $subProject = $wid->subProject;
        if (!$subProject
            || (!empty($data['sub_project_id']) && (int) $data['sub_project_id'] !== (int) $subProject->id)
            || (!empty($data['budget_parent_id']) && (int) $data['budget_parent_id'] !== (int) $subProject->budget_parent_id)) {
            throw ValidationException::withMessages(['work_item_id' => "Work Id {$wid->wid_code} bukan bagian dari Account / Project yang dipilih."]);
        }

        $data['sub_project_id'] = $subProject->id;
        $data['budget_parent_id'] = $subProject->budget_parent_id;
        $data['project_code'] = $subProject->sub_project_code;

        DB::connection('tenant')->transaction(function () use ($invoice, $data) {
            $invoice->details()->create($data + [
                'code' => $this->nextCode(InvoiceDetail::query(), 'INVDET-'),
                'created_by_id' => auth()->id(),
            ]);
            $invoice->recalculate();
        });

        NotificationHelper::pushLive('invoice', $invoice->id, 'updated');

        // "Save & New" brings the form straight back for the next line
        return redirect()->back()
            ->with('success', 'Rincian invoice ditambahkan.')
            ->with('reopen_detail', $request->boolean('save_new'));
    }

    public function destroyDetail(InvoiceDetail $detail)
    {
        $this->authorizeTo('update');
        $invoice = $detail->invoice;

        // the invoice may not end up worth less than what the customer already paid (payments are in IDR, after taxes)
        $remaining = (float) $invoice->details()->where('currency', 'IDR')->where('id', '!=', $detail->id)->sum('amount');
        if ($detail->currency === 'IDR' && $invoice->taxesFor($remaining)['amount_due'] < (float) $invoice->amount_paid - 0.005) {
            return redirect()->back()->with('error', 'Rincian tidak bisa dihapus: nilai invoice akan lebih kecil dari yang sudah dibayar customer.');
        }

        DB::connection('tenant')->transaction(function () use ($detail, $invoice) {
            $detail->delete();
            $invoice->recalculate();
        });

        return redirect()->back()->with('success', "Rincian {$detail->code} dihapus.");
    }

    public function storePayment(Request $request, Invoice $invoice)
    {
        $this->authorizeTo('update');

        $data = $request->validate([
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:1'],
            'method' => ['nullable', Rule::in(Invoice::PAYMENT_METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        DB::connection('tenant')->transaction(function () use ($invoice, $data) {
            $invoice = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();
            if ((float) $invoice->invoice_amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Tambahkan rincian invoice dulu sebelum mencatat pembayaran.']);
            }
            if ((float) $data['amount'] > (float) $invoice->outstanding + 0.005) {
                throw ValidationException::withMessages([
                    'amount' => 'Pembayaran melebihi sisa tagihan (Rp '.number_format((float) $invoice->outstanding, 0, ',', '.').').',
                ]);
            }

            $invoice->payments()->create($data + ['created_by_id' => auth()->id()]);
            $invoice->recalculate();
        });

        NotificationHelper::pushLive('invoice', $invoice->id, 'updated');

        return redirect()->back()->with('success', 'Pembayaran dicatat.');
    }

    public function destroyPayment(InvoicePayment $payment)
    {
        $this->authorizeTo('update');
        $invoice = $payment->invoice;

        DB::connection('tenant')->transaction(function () use ($payment, $invoice) {
            $payment->delete();
            $invoice->recalculate();
        });

        return redirect()->back()->with('success', 'Pembayaran dihapus.');
    }

    private function validateHeader(Request $request, ?Invoice $invoice = null): array
    {
        $data = $request->validate([
            'invoice_number' => ['required', 'string', 'max:120',
                Rule::unique('erp_invoices', 'invoice_number')->whereNull('deleted_at')->ignore($invoice?->id)],
            'invoice_date' => ['required', 'date'],
            // new invoices pick a customer from the master; an older one without customer may keep its typed name
            'customer_id' => [$invoice && !$invoice->customer_id ? 'nullable' : 'required', 'integer',
                Rule::exists('tenant.erp_customers', 'id')->where(fn ($q) => $q->where('status', 'active')
                    ->when($invoice?->customer_id, fn ($w) => $w->orWhere('id', $invoice->customer_id)))],
            'top' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'ppn_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pph_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [
            'customer_id.required' => 'Pilih customer (atau tambah customer baru).',
            'customer_id.exists' => 'Pilih customer yang aktif.',
        ], ['ppn_rate' => 'PPN', 'pph_rate' => 'PPh']);

        // the customer's name at the time is kept with the invoice (search, older invoices)
        if (!empty($data['customer_id'])) {
            $data['customer_name'] = ErpCustomer::find($data['customer_id'])?->name;
        } else {
            unset($data['customer_id']);
        }

        // The issuing PT is the project (tenant) itself; company_id / company_name of old invoices are left as they were.
        return $data;
    }

    /** Customer choices: active ones, plus the invoice's own customer if it was deactivated since. */
    private function formData(?Invoice $invoice = null): array
    {
        return [
            'customers' => ErpCustomer::where(fn ($q) => $q->where('status', 'active')
                ->when($invoice?->customer_id, fn ($w) => $w->orWhere('id', $invoice->customer_id)))
                ->orderBy('name')->get(['id', 'customer_code', 'name', 'npwp', 'address', 'status']),
            'canAddCustomer' => auth()->user()->hasPermission('customers.create'),
            // KAM choices for the quick add (a customer needs a KAM)
            'kamUsers' => auth()->user()->hasPermission('customers.create')
                ? \App\Models\User::where('status', 'active')->orderBy('name')->get(['id', 'name'])
                : collect(),
        ];
    }

    /** Default PPN / PPh rates new invoices start with (admin only). */
    public function taxSettings()
    {
        abort_unless(auth()->user()->hasRole(['superadmin', 'admin']), 403);

        return view('erp.invoices.tax_settings', [
            'ppnRate' => AppSetting::get(AppSetting::INVOICE_PPN_RATE, '0'),
            'pphRate' => AppSetting::get(AppSetting::INVOICE_PPH_RATE, '0'),
        ]);
    }

    public function updateTaxSettings(Request $request)
    {
        abort_unless(auth()->user()->hasRole(['superadmin', 'admin']), 403);
        $data = $request->validate([
            'ppn_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pph_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [], ['ppn_rate' => 'PPN', 'pph_rate' => 'PPh']);

        AppSetting::put(AppSetting::INVOICE_PPN_RATE, (string) (float) $data['ppn_rate']);
        AppSetting::put(AppSetting::INVOICE_PPH_RATE, (string) (float) $data['pph_rate']);

        return redirect()->route('erp.invoices.tax-settings')
            ->with('success', 'Tarif default disimpan. Berlaku untuk invoice baru; invoice yang sudah ada tidak berubah.');
    }

    /** Next "PREFIX-00001" code; numbers of deleted rows are not reused. */
    private function nextCode($query, string $prefix): string
    {
        $last = (clone $query)->where('code', 'like', $prefix.'%')->lockForUpdate()
            ->orderByRaw('CAST(SUBSTRING(code, ?) AS UNSIGNED) DESC', [strlen($prefix) + 1])->value('code');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
    }
}

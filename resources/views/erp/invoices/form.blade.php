@extends('layouts.home')

@section('title', $invoice->exists ? 'Edit Invoice - '.$invoice->code : 'Invoice Baru')

@include('erp.hr.partials.style')

@section('content')
@php $back = $invoice->exists ? route('erp.invoices.show', $invoice) : route('erp.invoices.index'); @endphp
<div class="container-xxl flex-grow-1 container-p-y">

  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb mb-0">
      <li class="breadcrumb-item"><a href="{{ route('erp.invoices.index') }}">Invoice</a></li>
      @if($invoice->exists)<li class="breadcrumb-item"><a href="{{ $back }}">{{ $invoice->code }}</a></li>@endif
      <li class="breadcrumb-item active fw-semibold">{{ $invoice->exists ? 'Edit' : 'Invoice Baru' }}</li>
    </ol>
  </nav>

  @if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
  @endif

  <form method="POST" action="{{ $invoice->exists ? route('erp.invoices.update', $invoice) : route('erp.invoices.store') }}">
    @csrf
    @if($invoice->exists) @method('PUT') @endif

    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-4">
          <div class="card-header pb-2">
            <h6 class="hr-section-title"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-primary"><i class="bx bx-receipt"></i></span></span>Data Invoice</h6>
          </div>
          <div class="card-body row g-3">
            <div class="col-12">
              <label class="form-label">Nomor Invoice <span class="text-danger">*</span></label>
              <input type="text" name="invoice_number" class="form-control" maxlength="120" required
                     value="{{ old('invoice_number', $invoice->invoice_number) }}" placeholder="mis. MDU04871/IJE-MANDAU/XI/2026">
            </div>
            <div class="col-12">
              <label class="form-label">Customer @if(!$invoice->exists || $invoice->customer_id)<span class="text-danger">*</span>@endif</label>
              <div class="d-flex gap-2">
                <select name="customer_id" id="invoiceCustomer" class="form-select" @if(!$invoice->exists || $invoice->customer_id) required @endif>
                  <option value="">-- Pilih customer --</option>
                  @foreach($customers as $c)
                    <option value="{{ $c->id }}" data-npwp="{{ $c->npwp }}" data-address="{{ $c->address }}" @selected((string) old('customer_id', $invoice->customer_id) === (string) $c->id)>{{ $c->customer_code }} - {{ $c->name }}{{ $c->status !== 'active' ? ' (nonaktif)' : '' }}</option>
                  @endforeach
                </select>
                @if($canAddCustomer)
                  <button type="button" class="btn btn-outline-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#modalQuickCustomer"><i class="bx bx-plus me-1"></i>Customer Baru</button>
                @endif
              </div>
              <div class="form-text" id="invoiceCustomerInfo"></div>
              @if($invoice->exists && !$invoice->customer_id && $invoice->customer_name)
                <div class="form-text text-warning">Invoice lama: customer tertulis "{{ $invoice->customer_name }}". Pilih dari daftar untuk menyambungkannya ke master Customer, atau biarkan kosong.</div>
              @endif
            </div>
            <div class="col-12">
              <label class="form-label">TOP</label>
              <input type="text" name="top" class="form-control" maxlength="100" value="{{ old('top', $invoice->top) }}" placeholder="mis. DP 30%, TERMIN 1 - 95%, FP 100%">
            </div>
            <div class="col-12">
              <label class="form-label">Remarks</label>
              <textarea name="remarks" class="form-control" rows="3" maxlength="2000">{{ old('remarks', $invoice->remarks) }}</textarea>
            </div>
          </div>
        </div>

        <div class="card shadow-sm border-0 mb-4">
          <div class="card-header pb-2">
            <h6 class="hr-section-title"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-info"><i class="bx bx-calculator"></i></span></span>Pajak</h6>
          </div>
          <div class="card-body row g-3">
            <div class="col-md-6">
              <label class="form-label">PPN <span class="text-danger">*</span></label>
              <div class="input-group">
                <input type="number" name="ppn_rate" class="form-control" min="0" max="100" step="0.01" required value="{{ old('ppn_rate', (float) $invoice->ppn_rate) }}">
                <span class="input-group-text">%</span>
              </div>
              <div class="form-text">Ditambahkan ke seluruh nilai invoice.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">PPh <span class="text-danger">*</span></label>
              <div class="input-group">
                <input type="number" name="pph_rate" class="form-control" min="0" max="100" step="0.01" required value="{{ old('pph_rate', (float) $invoice->pph_rate) }}">
                <span class="input-group-text">%</span>
              </div>
              <div class="form-text">Dipotong customer dari nilai invoice (isi 0% bila tidak kena PPh).</div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-4">
          <div class="card-header pb-2">
            <h6 class="hr-section-title"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-warning"><i class="bx bx-calendar"></i></span></span>Tanggal</h6>
          </div>
          <div class="card-body row g-3">
            <div class="col-12">
              <label class="form-label">Tanggal Invoice <span class="text-danger">*</span></label>
              <input type="date" name="invoice_date" class="form-control" required value="{{ old('invoice_date', $invoice->invoice_date?->format('Y-m-d')) }}">
            </div>
            <div class="col-12">
              <label class="form-label">Jatuh Tempo</label>
              <input type="date" name="due_date" class="form-control" value="{{ old('due_date', $invoice->due_date?->format('Y-m-d')) }}">
            </div>
          </div>
        </div>
        <div class="alert alert-info border-0 small">
          <i class="bx bx-info-circle me-1"></i>Nilai invoice (sebelum pajak) dihitung dari <b>rincian per WID</b>. Yang harus dibayar customer = nilai invoice + PPN − PPh; status (New / Partial Paid / Paid) mengikuti <b>pembayaran</b>.
        </div>
        <div class="d-flex gap-2">
          <a href="{{ $back }}" class="btn btn-label-secondary flex-fill">Batal</a>
          <button class="btn btn-primary flex-fill"><i class="bx bx-save me-1"></i>Simpan</button>
        </div>
      </div>
    </div>
  </form>
</div>

@if($canAddCustomer)
<div class="modal fade" id="modalQuickCustomer" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="formQuickCustomer">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Customer Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="alert alert-danger d-none col-12 mb-0" id="quickCustomerError"></div>
        <div class="col-md-4">
          <label class="form-label">Kode <span class="text-danger">*</span></label>
          <input type="text" name="customer_code" class="form-control text-uppercase" maxlength="30" required placeholder="mis. IFT">
        </div>
        <div class="col-md-8">
          <label class="form-label">Nama <span class="text-danger">*</span></label>
          <input type="text" name="name" class="form-control" maxlength="150" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">NPWP</label>
          <input type="text" name="npwp" class="form-control" maxlength="30">
        </div>
        <div class="col-md-6">
          <label class="form-label">KAM <span class="text-danger">*</span></label>
          <select name="kam_user_id" class="form-select" required>
            <option value="">-- Pilih KAM --</option>
            @foreach($kamUsers as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
          </select>
        </div>
        <div class="col-12">
          <label class="form-label">Alamat</label>
          <textarea name="address" class="form-control" rows="2" maxlength="1000"></textarea>
        </div>
        <div class="col-12 form-text">Kontak bisa dilengkapi nanti di menu Finance → Customer.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary" id="quickCustomerSave"><i class="bx bx-save me-1"></i>Simpan & Pilih</button>
      </div>
    </form>
  </div>
</div>
@endif
@endsection

@push('scripts')
<script>
(function () {
  const select = document.getElementById('invoiceCustomer');
  const info = document.getElementById('invoiceCustomerInfo');
  function showInfo() {
    const opt = select.options[select.selectedIndex];
    const parts = [];
    if (opt && opt.value) {
      if (opt.dataset.npwp) parts.push('NPWP ' + opt.dataset.npwp);
      if (opt.dataset.address) parts.push(opt.dataset.address);
    }
    info.textContent = parts.join(' · ');
  }
  select.addEventListener('change', showInfo);
  showInfo();

  const form = document.getElementById('formQuickCustomer');
  if (!form) return;
  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    const err = document.getElementById('quickCustomerError');
    const btn = document.getElementById('quickCustomerSave');
    err.classList.add('d-none');
    btn.disabled = true;
    const body = Object.fromEntries(new FormData(form).entries());
    body.status = 'active';
    try {
      const res = await fetch(@json(route('erp.customers.store')), {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
        body: JSON.stringify(body),
      });
      const json = await res.json();
      if (!res.ok) {
        err.textContent = json.errors ? Object.values(json.errors).flat().join(' ') : (json.message || 'Gagal menyimpan customer.');
        err.classList.remove('d-none');
        return;
      }
      const c = json.customer;
      const opt = new Option(c.customer_code + ' - ' + c.name, c.id, true, true);
      opt.dataset.npwp = c.npwp || '';
      opt.dataset.address = c.address || '';
      select.add(opt);
      select.value = String(c.id);
      showInfo();
      form.reset();
      bootstrap.Modal.getOrCreateInstance(document.getElementById('modalQuickCustomer')).hide();
    } catch (x) {
      err.textContent = 'Gagal menyimpan customer.';
      err.classList.remove('d-none');
    } finally {
      btn.disabled = false;
    }
  });
})();
</script>
@endpush

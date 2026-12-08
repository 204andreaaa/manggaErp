@extends('layouts.home')

@section('title', 'Buat Barang Keluar')

@include('erp.budget.partials.sf-style')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #03c3ec">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-export"></i></span>
      <div><div class="sf-object">Barang Keluar</div><div class="sf-name">Buat Barang Keluar</div></div>
    </div>
    <a href="{{ route('erp.goods-issues.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
  </div>

  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

  <form method="POST" action="{{ route('erp.goods-issues.store') }}" id="issueForm">
    @csrf
    <div class="sf-card">
      <div class="sf-card-head"><h6><i class="bx bx-info-circle me-1"></i>Info Pengiriman</h6></div>
      <div class="row g-3 p-3">
        <div class="col-md-3">
          <label class="form-label small text-uppercase text-muted">Tanggal <span class="text-danger">*</span></label>
          <input type="date" name="date" class="form-control" required value="{{ old('date', now()->toDateString()) }}">
        </div>
        <div class="col-md-4">
          <label class="form-label small text-uppercase text-muted">Gudang Asal <span class="text-danger">*</span></label>
          <select name="erp_warehouse_id" id="warehouse" class="form-select" required>
            <option value="">-- Pilih gudang --</option>
            @foreach($warehouses as $wh)
              <option value="{{ $wh->id }}" @selected((string) old('erp_warehouse_id') === (string) $wh->id)>{{ $wh->name }}{{ $wh->warehouse_code ? ' ('.$wh->warehouse_code.')' : '' }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-5">
          <label class="form-label small text-uppercase text-muted">WID Tujuan <span class="text-danger">*</span></label>
          <select name="work_item_id" class="form-select" required>
            <option value="">-- Pilih WID --</option>
            @foreach($workItems as $w)
              <option value="{{ $w->id }}" @selected((string) old('work_item_id') === (string) $w->id)>{{ $w->wid_code }} - {{ $w->name }}{{ $w->subProject ? ' ('.$w->subProject->sub_project_code.')' : '' }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-5">
          <label class="form-label small text-uppercase text-muted">Lokasi / Site <span class="text-danger">*</span></label>
          <input type="text" name="location" class="form-control" required maxlength="200" value="{{ old('location') }}" placeholder="mis. Site A - Bekasi Timur">
        </div>
        <div class="col-md-4">
          <label class="form-label small text-uppercase text-muted">Penerima / Teknisi <span class="text-danger">*</span></label>
          <input type="text" name="receiver_name" class="form-control" required maxlength="150" value="{{ old('receiver_name') }}">
        </div>
        <div class="col-md-12">
          <label class="form-label small text-uppercase text-muted">Alamat / Catatan Lokasi</label>
          <textarea name="location_note" class="form-control" rows="2" placeholder="Alamat lengkap, patokan atau koordinat (opsional)">{{ old('location_note') }}</textarea>
        </div>
        <div class="col-md-12">
          <label class="form-label small text-uppercase text-muted">Keterangan</label>
          <textarea name="remarks" class="form-control" rows="2">{{ old('remarks') }}</textarea>
        </div>
      </div>
    </div>

    <div class="sf-card">
      <div class="sf-card-head">
        <h6><i class="bx bx-package me-1"></i>Barang</h6>
        <div class="sf-actions"><button type="button" class="btn btn-outline-primary btn-sm" id="addLine"><i class="bx bx-plus me-1"></i>Tambah Baris</button></div>
      </div>
      <div class="p-3 small text-muted" id="pickWarehouse">Pilih gudang dulu; daftar barang mengikuti stok gudang itu (dipisah per supplier).</div>
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th style="min-width:340px">Barang | Supplier</th><th class="text-end">Bisa Dikeluarkan</th><th style="width:150px">Qty</th><th>Catatan</th><th></th></tr></thead>
          <tbody id="lines"></tbody>
        </table>
      </div>
    </div>

    <div class="d-flex justify-content-end gap-2 mb-4">
      <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i>Simpan (Recorded)</button>
    </div>
  </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
  const STOCKS = @json($stocks);
  const OLD = @json(old('items', []));
  const fmt = v => Number(v).toLocaleString('id-ID', { maximumFractionDigits: 2 });
  const lines = document.getElementById('lines');
  const warehouse = document.getElementById('warehouse');
  let n = 0;
  // jQuery handlers hear both a real pick and .trigger('change') (Select2)
  const onChange = (el, fn) => window.jQuery ? jQuery(el).on('change', fn) : el.addEventListener('change', fn);

  function rowsFor(whId) { return STOCKS.filter(s => String(s.warehouse_id) === String(whId)); }

  function fillSelect(sel, keep) {
    const opts = rowsFor(warehouse.value);
    sel.innerHTML = '<option value="">-- Pilih barang --</option>' + opts.map(s =>
      `<option value="${s.key}" data-available="${s.available}" data-uom="${s.uom}">${s.label.replace(/</g, '&lt;')}</option>`).join('');
    if (keep) sel.value = keep;
    if (window.jQuery && jQuery(sel).data('select2')) jQuery(sel).trigger('change.select2');
    showAvailable(sel);
  }

  function showAvailable(sel) {
    const opt = sel.selectedOptions[0];
    const cell = sel.closest('tr').querySelector('.avail');
    cell.textContent = opt && opt.value ? fmt(opt.dataset.available) + ' ' + opt.dataset.uom : '-';
    const qty = sel.closest('tr').querySelector('input[type=number]');
    if (opt && opt.value) qty.max = opt.dataset.available; else qty.removeAttribute('max');
  }

  function addLine(old) {
    const i = n++;
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td><select name="items[${i}][stock_key]" class="form-select line-product" required></select></td>
      <td class="text-end avail">-</td>
      <td><input type="number" name="items[${i}][qty]" class="form-control" min="0.01" step="0.01" required></td>
      <td><input type="text" name="items[${i}][remark]" class="form-control" maxlength="255"></td>
      <td><button type="button" class="btn btn-sm btn-outline-danger remove"><i class="bx bx-trash"></i></button></td>`;
    lines.appendChild(tr);
    const sel = tr.querySelector('select');
    fillSelect(sel, old && old.stock_key);
    if (old) { tr.querySelector('input[type=number]').value = old.qty || ''; tr.querySelector('input[type=text]').value = old.remark || ''; }
    onChange(sel, () => showAvailable(sel));
    tr.querySelector('.remove').addEventListener('click', () => { if (lines.children.length > 1) tr.remove(); });
  }

  onChange(warehouse, () => {
    document.getElementById('pickWarehouse').textContent = rowsFor(warehouse.value).length
      ? 'Daftar barang mengikuti stok gudang ini (dipisah per supplier).'
      : (warehouse.value ? 'Gudang ini belum punya stok yang bisa dikeluarkan.' : 'Pilih gudang dulu.');
    lines.querySelectorAll('select').forEach(sel => fillSelect(sel, sel.value));
  });
  document.getElementById('addLine').addEventListener('click', () => addLine());

  (OLD.length ? OLD : [null]).forEach(addLine);
  if (warehouse.value) warehouse.dispatchEvent(new Event('change'));
  if (OLD.length) lines.querySelectorAll('select').forEach((sel, k) => { sel.value = OLD[k] && OLD[k].stock_key || ''; showAvailable(sel); });
})();
</script>
@endpush

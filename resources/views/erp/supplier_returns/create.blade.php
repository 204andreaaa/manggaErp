@extends('layouts.home')

@section('title', 'Buat Retur ke Supplier')

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $po = $goodsReceipt->purchaseOrder;
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #ff3e1d">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-undo"></i></span>
      <div><div class="sf-object">Retur ke Supplier</div><div class="sf-name">Dari GR {{ $goodsReceipt->do_no }}</div></div>
    </div>
    <a href="{{ route('erp.goods-receipts.show', $goodsReceipt) }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i>Kembali ke GR</a>
  </div>

  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

  <form method="POST" action="{{ route('erp.supplier-returns.store', $goodsReceipt) }}" enctype="multipart/form-data" id="returnForm">
    @csrf
    <div class="sf-card">
      <div class="sf-card-head"><h6><i class="bx bx-info-circle me-1"></i>Info Retur</h6></div>
      <div class="row g-3 p-3">
        <div class="col-md-3"><label class="form-label small text-muted">PO</label><div class="fw-semibold">{{ $po->po_no }}</div></div>
        <div class="col-md-3"><label class="form-label small text-muted">Supplier</label><div class="fw-semibold">{{ $po->supplier?->name ?? '-' }}</div></div>
        <div class="col-md-3"><label class="form-label small text-muted">Gudang</label><div class="fw-semibold">{{ $goodsReceipt->warehouse?->name ?? '-' }}</div></div>
        <div class="col-md-3">
          <label class="form-label small text-muted">Tanggal retur <span class="text-danger">*</span></label>
          <input type="date" name="date" class="form-control" value="{{ old('date', now()->toDateString()) }}" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small text-muted">Alasan <span class="text-danger">*</span></label>
          <select name="reason" class="form-select" required>
            <option value="">-- Pilih alasan --</option>
            @foreach(\App\Models\Erp\ErpSupplierReturn::REASONS as $reason)
              <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ $reason }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-8">
          <label class="form-label small text-muted">Tindak lanjut <span class="text-danger">*</span></label>
          @foreach(\App\Models\Erp\ErpSupplierReturn::FOLLOW_UPS as $value => $label)
            <div class="form-check">
              <input class="form-check-input" type="radio" name="follow_up" id="fu_{{ $value }}" value="{{ $value }}" @checked(old('follow_up', 'replace') === $value) required>
              <label class="form-check-label" for="fu_{{ $value }}">{{ $label }}</label>
            </div>
          @endforeach
        </div>
        <div class="col-md-8">
          <label class="form-label small text-muted">Catatan</label>
          <textarea name="notes" class="form-control" rows="2" placeholder="Kondisi barang, nomor surat jalan retur, dll.">{{ old('notes') }}</textarea>
        </div>
        <div class="col-md-4">
          <label class="form-label small text-muted">Foto / lampiran</label>
          <input type="file" name="attachment" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
        </div>
      </div>
    </div>

    <div class="sf-card">
      <div class="sf-card-head"><h6><i class="bx bx-package me-1"></i>Barang yang diretur</h6></div>
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>Barang</th><th>UOM</th><th class="text-end">Diterima di GR</th><th class="text-end">Bisa diretur</th><th style="width:140px">Qty retur</th><th>Keterangan</th></tr></thead>
          <tbody>
            @foreach($goodsReceipt->items as $i => $grItem)
              @php $max = $returnable[$grItem->id] ?? 0; $rfItem = $grItem->purchaseOrderItem?->requestFormItem; @endphp
              <tr>
                <td>
                  <input type="hidden" name="items[{{ $i }}][gr_item_id]" value="{{ $grItem->id }}">
                  <div class="fw-semibold">{{ $rfItem?->product_name ?? '-' }}</div>
                </td>
                <td>{{ $rfItem?->erpProduct?->uom?->uom_name ?? '-' }}</td>
                @php $replacedIn = \App\Services\SupplierReturns::replacementReceivedOfGrItem($grItem); @endphp
                <td class="text-end">{{ $qty($grItem->received_qty) }}@if($replacedIn > 0)<div class="small text-success">+ {{ $qty($replacedIn) }} pengganti</div>@endif</td>
                <td class="text-end">{{ $qty($max) }}</td>
                <td>
                  <input type="number" step="0.01" min="0" max="{{ $max }}" name="items[{{ $i }}][qty]" class="form-control form-control-sm return-qty @error("items.$i.qty") is-invalid @enderror" value="{{ old("items.$i.qty", 0) }}" data-max="{{ $max }}" @if($max <= 0) disabled @endif>
                  <div class="invalid-feedback">@error("items.$i.qty"){{ $message }}@enderror</div>
                </td>
                <td><input type="text" name="items[{{ $i }}][remark]" class="form-control form-control-sm" value="{{ old("items.$i.remark") }}"></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="p-3 d-flex justify-content-between align-items-center">
        <div class="small text-muted">Setelah disimpan, retur menunggu approval. Stok baru berkurang setelah di-approve.</div>
        <button type="submit" class="btn btn-danger" id="btnSaveReturn" disabled><i class="bx bx-save me-1"></i>Simpan Retur</button>
      </div>
    </div>
  </form>
</div>

<script>
  // Save needs one line with qty > 0, and no line above what can be returned.
  function checkReturnQty() {
    let any = false, bad = false;
    document.querySelectorAll('.return-qty').forEach((input) => {
      const v = parseFloat(input.value) || 0;
      const max = parseFloat(input.dataset.max) || 0;
      const over = v > max + 0.00001;
      input.classList.toggle('is-invalid', over);
      if (over) { bad = true; input.nextElementSibling.textContent = 'Maksimal ' + max.toLocaleString('id-ID') + '.'; }
      if (v > 0) any = true;
    });
    document.getElementById('btnSaveReturn').disabled = bad || !any;
  }
  document.querySelectorAll('.return-qty').forEach((i) => i.addEventListener('input', checkReturnQty));
  checkReturnQty();
</script>
@endsection

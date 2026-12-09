@extends('layouts.home')

@section('title', 'Retur ke Supplier')

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $badge = fn ($s) => ['Returned' => 'bg-label-success', 'Rejected' => 'bg-label-danger'][$s] ?? 'bg-label-warning';
  $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #ff3e1d">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-undo"></i></span>
      <div><div class="sf-object">Gudang → Supplier</div><div class="sf-name">Retur ke Supplier</div></div>
    </div>
    <div class="small text-muted">Retur dibuat dari halaman GR yang sudah Received (tombol <strong>Retur ke Supplier</strong>).</div>
  </div>

  <div class="sf-card">
    <form method="GET" class="row g-2 p-3 align-items-end">
      <div class="col-md-3">
        <label class="form-label small text-uppercase text-muted">Status</label>
        <select name="status" class="form-select">
          <option value="">Semua</option>
          @foreach(['Recorded' => 'Menunggu approval', 'Returned' => 'Diretur', 'Rejected' => 'Ditolak'] as $value => $label)
            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-1"><button class="btn btn-outline-primary w-100"><i class="bx bx-search"></i></button></div>
    </form>
  </div>

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-undo me-1"></i>Retur ({{ $returns->total() }})</h6></div>
    @if(session('success'))<div class="alert alert-success m-3 mb-0">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger m-3 mb-0">{{ session('error') }}</div>@endif
    @if($returns->isEmpty())
      <div class="sf-empty">Belum ada retur ke supplier.</div>
    @else
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>No</th><th>Tanggal</th><th>Supplier</th><th>PO</th><th>GR</th><th>Alasan</th><th>Tindak lanjut</th><th>Dibuat</th><th>Status</th></tr></thead>
          <tbody>
            @foreach($returns as $ret)
              <tr>
                <td><a class="sf-link" href="{{ route('erp.supplier-returns.show', $ret) }}">{{ $ret->return_no }}</a></td>
                <td>{{ $ret->date?->format('d M Y') }}</td>
                <td>{{ $ret->supplier?->name ?? '-' }}</td>
                <td>{{ $ret->purchaseOrder?->po_no ?? '-' }}</td>
                <td>{{ $ret->goodsReceipt?->do_no ?? '-' }}</td>
                <td>{{ $ret->reason }}</td>
                <td class="small">{{ $ret->follow_up === 'reduce_po' ? 'Kurangi PO' : 'Ganti barang' }}</td>
                <td class="small">{{ $ret->owner?->name ?? '-' }}</td>
                <td><span class="badge {{ $badge($ret->status) }}">{{ ['Recorded' => 'Menunggu approval', 'Returned' => 'Diretur', 'Rejected' => 'Ditolak'][$ret->status] ?? $ret->status }}</span></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="p-3">{{ $returns->links() }}</div>
    @endif
  </div>
</div>
@endsection

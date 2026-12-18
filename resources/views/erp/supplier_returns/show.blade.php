@extends('layouts.home')

@section('title', 'Retur ' . $return->return_no)

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $statusLabel = ['Recorded' => 'Menunggu approval', 'Returned' => 'Diretur', 'Rejected' => 'Ditolak'][$return->status] ?? $return->status;
  $badge = ['Returned' => 'bg-label-success', 'Rejected' => 'bg-label-danger'][$return->status] ?? 'bg-label-warning';
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #ff3e1d">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-undo"></i></span>
      <div><div class="sf-object">Retur ke Supplier</div><div class="sf-name">{{ $return->return_no }} <span class="badge {{ $badge }} align-middle">{{ $statusLabel }}</span></div></div>
    </div>
    <div class="d-flex gap-2">
      <a href="{{ route('erp.supplier-returns.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-list-ul me-1"></i>Daftar Retur</a>
      @if($canApprove)
        <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#approveReturnModal"><i class="bx bx-check me-1"></i>Approve</button>
        <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectReturnModal"><i class="bx bx-x me-1"></i>Tolak</button>
      @endif
      @if($canDelete)
        <form method="POST" action="{{ route('erp.supplier-returns.destroy', $return) }}" onsubmit="return confirm('Hapus retur {{ $return->return_no }}?');">
          @csrf @method('DELETE')
          <button class="btn btn-outline-danger btn-sm"><i class="bx bx-trash"></i></button>
        </form>
      @endif
    </div>
  </div>

  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

  <div class="sf-card">
    <div class="row g-3 p-3">
      <div class="col-md-3"><div class="small text-muted">PO</div><a class="sf-link" href="{{ route('erp.purchase-orders.show', $return->erp_purchase_order_id) }}">{{ $return->purchaseOrder?->po_no }}</a></div>
      <div class="col-md-3"><div class="small text-muted">GR</div><a class="sf-link" href="{{ route('erp.goods-receipts.show', $return->erp_goods_receipt_id) }}">{{ $return->goodsReceipt?->do_no }}</a></div>
      <div class="col-md-3"><div class="small text-muted">Supplier</div>{{ $return->supplier?->name ?? '-' }}</div>
      <div class="col-md-3"><div class="small text-muted">Gudang</div>{{ $return->warehouse?->name ?? '-' }}</div>
      <div class="col-md-3"><div class="small text-muted">Tanggal</div>{{ $return->date?->format('d M Y') }}</div>
      <div class="col-md-3"><div class="small text-muted">Alasan</div>{{ $return->reason }}</div>
      <div class="col-md-6"><div class="small text-muted">Tindak lanjut</div>{{ $return->followUpLabel() }}
        @if($return->follow_up === 'replace' && $return->status === 'Returned')
          @php $owedNow = \App\Services\SupplierReturns::replacementOwed($return); @endphp
          <div class="small mt-1">
            @if($return->replacement_legacy)
              <span class="text-muted">Pengganti diterima lewat GR biasa (sebelum v1.38).</span>
            @elseif($owedNow)
              <span class="text-warning fw-semibold">Barang pengganti belum lengkap.</span>
            @else
              <span class="text-success fw-semibold">Barang pengganti sudah dicatat.</span>
            @endif
            @unless($return->replacement_legacy)
              <a href="{{ route('erp.goods-receipts.show', $return->erp_goods_receipt_id) }}#retur-pengganti">Lihat di GR asal</a>
            @endunless
          </div>
        @endif
      </div>
      <div class="col-md-6"><div class="small text-muted">Catatan</div>{{ $return->notes ?: '-' }}</div>
      <div class="col-md-3"><div class="small text-muted">Dibuat oleh</div>{{ $return->owner?->name ?? '-' }}</div>
      <div class="col-md-3"><div class="small text-muted">Lampiran</div>
        @if($return->attachment)<a href="{{ asset('storage/' . $return->attachment) }}" target="_blank">Lihat</a>@else - @endif
      </div>
      @if($return->status !== 'Recorded')
        <div class="col-md-6"><div class="small text-muted">{{ $return->status === 'Rejected' ? 'Ditolak' : 'Di-approve' }} oleh</div>{{ $return->approvedBy?->name ?? '-' }}, {{ $return->approved_at?->format('d M Y H:i') }}</div>
        <div class="col-md-6"><div class="small text-muted">Catatan approval</div>{{ $return->approval_note ?: '-' }}</div>
      @else
        <div class="col-md-6"><div class="small text-muted">Approval</div>Menunggu {{ \App\Services\SupplierReturns::approverName() }}</div>
      @endif
    </div>
  </div>

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-package me-1"></i>Barang</h6></div>
    <div class="table-responsive">
      <table class="sf-table">
        <thead><tr><th>Barang</th><th>UOM</th><th class="text-end">Diterima di GR</th><th class="text-end">Qty retur</th><th>Keterangan</th></tr></thead>
        <tbody>
          @foreach($return->items as $item)
            @php $rfItem = $item->purchaseOrderItem?->requestFormItem; @endphp
            <tr>
              <td class="fw-semibold">{{ $rfItem?->product_name ?? '-' }}</td>
              <td>{{ $rfItem?->erpProduct?->uom?->uom_name ?? '-' }}</td>
              <td class="text-end">{{ $qty($item->goodsReceiptItem?->received_qty) }}</td>
              <td class="text-end fw-bold text-danger">{{ $qty($item->qty) }}</td>
              <td>{{ $item->remark ?: '-' }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>

@if($canApprove)
  <div class="modal fade" id="approveReturnModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
      <form method="POST" action="{{ route('erp.supplier-returns.approve', $return) }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Approve Retur {{ $return->return_no }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <p class="small mb-2">Setelah di-approve: stok gudang berkurang, qty diterima di PO turun
            @if($return->follow_up === 'reduce_po'), <strong>qty dan nilai PO ikut dikurangi</strong> (termin menyesuaikan; kalau sudah lebih bayar, selisihnya jadi Saldo Supplier)@else, dan barang pengganti dari supplier dicatat di GR asal lewat "Catat Barang Pengganti"{{ '' }}@endif.</p>
          <label class="form-label small">Catatan (opsional)</label>
          <textarea name="note" class="form-control" rows="2"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-success">Approve</button></div>
      </form>
    </div></div>
  </div>
  <div class="modal fade" id="rejectReturnModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
      <form method="POST" action="{{ route('erp.supplier-returns.reject', $return) }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Tolak Retur {{ $return->return_no }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
          <label class="form-label small">Alasan penolakan <span class="text-danger">*</span></label>
          <textarea name="note" class="form-control" rows="2" required></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-danger">Tolak</button></div>
      </form>
    </div></div>
  </div>
@endif
@endsection

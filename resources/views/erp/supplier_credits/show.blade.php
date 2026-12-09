@extends('layouts.home')

@section('title', 'Saldo Supplier')

@include('erp.budget.partials.sf-style')

@section('content')
@php $money = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #71dd37">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-wallet"></i></span>
      <div><div class="sf-object">Saldo Supplier</div><div class="sf-name">{{ $credit->supplier?->name ?? '-' }} <span class="badge {{ $credit->status === 'Open' ? 'bg-label-success' : 'bg-label-secondary' }} align-middle">{{ $credit->status }}</span></div></div>
    </div>
    <a href="{{ route('erp.supplier-credits.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-list-ul me-1"></i>Daftar Saldo</a>
  </div>

  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

  <div class="sf-card">
    <div class="row g-3 p-3">
      <div class="col-md-4"><div class="small text-muted">Asal</div>{{ $credit->source }}</div>
      <div class="col-md-2"><div class="small text-muted">PO</div>
        @if($credit->purchaseOrder)<a class="sf-link" href="{{ route('erp.purchase-orders.show', $credit->purchaseOrder) }}">{{ $credit->purchaseOrder->po_no }}</a>@else - @endif
      </div>
      <div class="col-md-2"><div class="small text-muted">Lebih bayar</div><span class="fw-semibold">{{ $money($credit->amount) }}</span></div>
      <div class="col-md-2"><div class="small text-muted">Sisa</div><span class="fw-bold text-success fs-5">{{ $money($credit->remaining) }}</span></div>
      <div class="col-md-2"><div class="small text-muted">Dicatat</div>{{ $credit->created_at?->format('d M Y') }}{{ $credit->createdBy ? ', '.$credit->createdBy->name : '' }}</div>
    </div>
  </div>

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-history me-1"></i>Riwayat penyelesaian</h6></div>
    @if($credit->settlements->isEmpty())
      <div class="sf-empty">Belum ada refund atau potongan.</div>
    @else
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>Tanggal</th><th>Cara</th><th class="text-end">Nominal</th><th>Referensi</th><th>Catatan</th><th>Bukti</th><th>Oleh</th></tr></thead>
          <tbody>
            @foreach($credit->settlements as $st)
              <tr>
                <td>{{ $st->date?->format('d M Y') }}</td>
                <td>
                  @if($st->type === 'refund')
                    <span class="badge bg-label-primary">Refund</span>
                  @else
                    <span class="badge bg-label-info">Potong termin</span>
                    @if($st->termin)
                      <div class="small"><a href="{{ route('erp.payment-advice-details.show', $st->termin) }}">{{ $st->termin->supplier_detail_no }}</a> ({{ $st->termin->paymentAdvice?->purchaseOrder?->po_no }})</div>
                    @endif
                  @endif
                </td>
                <td class="text-end fw-semibold">{{ $money($st->amount) }}</td>
                <td class="small">{{ $st->reference ?: '-' }}</td>
                <td class="small">{{ $st->note ?: '-' }}</td>
                <td class="small">@if($st->proof)<a href="{{ asset('storage/' . $st->proof) }}" target="_blank">Lihat</a>@else - @endif</td>
                <td class="small">{{ $st->user?->name ?? '-' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>

  @if($canManage && $credit->status === 'Open')
    <div class="sf-card">
      <div class="sf-card-head"><h6><i class="bx bx-transfer me-1"></i>Catat refund dari supplier</h6></div>
      <form method="POST" action="{{ route('erp.supplier-credits.refund', $credit) }}" enctype="multipart/form-data" class="row g-3 p-3">
        @csrf
        <div class="col-md-3">
          <label class="form-label small text-muted">Nominal <span class="text-danger">*</span></label>
          <input type="number" step="0.01" min="1" max="{{ $credit->remaining }}" name="amount" class="form-control" value="{{ old('amount', $credit->remaining) }}" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small text-muted">Tanggal diterima <span class="text-danger">*</span></label>
          <input type="date" name="date" class="form-control" value="{{ old('date', now()->toDateString()) }}" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small text-muted">Rekening / referensi</label>
          <input type="text" name="reference" class="form-control" value="{{ old('reference') }}" placeholder="BCA 123... / no. mutasi">
        </div>
        <div class="col-md-3">
          <label class="form-label small text-muted">Bukti transfer</label>
          <input type="file" name="proof" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
        </div>
        <div class="col-md-9">
          <label class="form-label small text-muted">Catatan</label>
          <input type="text" name="note" class="form-control" value="{{ old('note') }}">
        </div>
        <div class="col-md-3 d-flex align-items-end"><button class="btn btn-success w-100"><i class="bx bx-check me-1"></i>Simpan Refund</button></div>
      </form>
      <div class="px-3 pb-3 small text-muted">Untuk memotong saldo ke PO lain: buka termin PO supplier ini yang sudah Approved, klik <strong>Mark as Paid</strong>, lalu pilih saldo ini.</div>
    </div>
  @endif
</div>
@endsection

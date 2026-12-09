@extends('layouts.home')

@section('title', 'Saldo Supplier')

@include('erp.budget.partials.sf-style')

@section('content')
@php $money = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #71dd37">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-wallet"></i></span>
      <div><div class="sf-object">Finance</div><div class="sf-name">Saldo Supplier (Lebih Bayar)</div></div>
    </div>
    <div class="text-end">
      <div class="small text-muted">Total saldo masih terbuka</div>
      <div class="fs-5 fw-bold text-success">{{ $money($openTotal) }}</div>
    </div>
  </div>

  <div class="alert alert-info small">
    Saldo muncul otomatis bila total PO turun (revisi atau retur "Kurangi PO") di bawah yang sudah dibayar ke supplier.
    Tutup saldo dengan <strong>Refund</strong> (supplier transfer balik, dicatat di halaman saldo) atau <strong>Potong ke PO berikutnya</strong>
    (pilih saldo saat <em>Mark as Paid</em> termin PO lain dari supplier yang sama).
  </div>

  <div class="sf-card">
    <form method="GET" class="row g-2 p-3 align-items-end">
      <div class="col-md-3">
        <label class="form-label small text-uppercase text-muted">Status</label>
        <select name="status" class="form-select">
          @foreach(['Open' => 'Open (masih ada sisa)', 'Closed' => 'Closed', 'all' => 'Semua'] as $value => $label)
            <option value="{{ $value }}" @selected(request('status', 'Open') === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label small text-uppercase text-muted">Supplier</label>
        <select name="supplier_id" class="form-select">
          <option value="">Semua supplier</option>
          @foreach($suppliers as $s)
            <option value="{{ $s->id }}" @selected((string) request('supplier_id') === (string) $s->id)>{{ $s->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-1"><button class="btn btn-outline-primary w-100"><i class="bx bx-search"></i></button></div>
    </form>
  </div>

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-wallet me-1"></i>Saldo ({{ $credits->total() }})</h6></div>
    @if(session('success'))<div class="alert alert-success m-3 mb-0">{{ session('success') }}</div>@endif
    @if($credits->isEmpty())
      <div class="sf-empty">Tidak ada saldo supplier.</div>
    @else
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>Supplier</th><th>Asal</th><th>PO</th><th class="text-end">Lebih bayar</th><th class="text-end">Sisa</th><th>Status</th><th>Tanggal</th></tr></thead>
          <tbody>
            @foreach($credits as $credit)
              <tr>
                <td><a class="sf-link" href="{{ route('erp.supplier-credits.show', $credit) }}">{{ $credit->supplier?->name ?? '-' }}</a></td>
                <td class="small">{{ $credit->source }}</td>
                <td>{{ $credit->purchaseOrder?->po_no ?? '-' }}</td>
                <td class="text-end">{{ $money($credit->amount) }}</td>
                <td class="text-end fw-bold {{ $credit->remaining > 0 ? 'text-success' : 'text-muted' }}">{{ $money($credit->remaining) }}</td>
                <td><span class="badge {{ $credit->status === 'Open' ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $credit->status }}</span></td>
                <td class="small">{{ $credit->created_at?->format('d M Y') }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="p-3">{{ $credits->links() }}</div>
    @endif
  </div>
</div>
@endsection

@extends('layouts.home')

@section('title', 'Barang Keluar')

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $badge = fn ($s) => $s === 'Issued' ? 'bg-label-success' : 'bg-label-warning';
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #03c3ec">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-export"></i></span>
      <div><div class="sf-object">Gudang → Lapangan</div><div class="sf-name">Barang Keluar</div></div>
    </div>
    @if($canCreate)
      <a href="{{ route('erp.goods-issues.create') }}" class="btn btn-primary btn-sm"><i class="bx bx-plus me-1"></i>Buat Barang Keluar</a>
    @endif
  </div>

  <div class="sf-card">
    <form method="GET" class="row g-2 p-3 align-items-end">
      <div class="col-md-3">
        <label class="form-label small text-uppercase text-muted">Cari</label>
        <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="No, lokasi, penerima...">
      </div>
      <div class="col-md-3">
        <label class="form-label small text-uppercase text-muted">Gudang</label>
        <select name="warehouse_id" class="form-select">
          <option value="">Semua gudang</option>
          @foreach($warehouses as $wh)
            <option value="{{ $wh->id }}" @selected((string) request('warehouse_id') === (string) $wh->id)>{{ $wh->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small text-uppercase text-muted">WID</label>
        <select name="work_item_id" class="form-select">
          <option value="">Semua WID</option>
          @foreach($workItems as $w)
            <option value="{{ $w->id }}" @selected((string) request('work_item_id') === (string) $w->id)>{{ $w->wid_code }} - {{ $w->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small text-uppercase text-muted">Status</label>
        <select name="status" class="form-select">
          <option value="">Semua</option>
          <option value="Recorded" @selected(request('status') === 'Recorded')>Recorded</option>
          <option value="Issued" @selected(request('status') === 'Issued')>Issued</option>
        </select>
      </div>
      <div class="col-md-1"><button class="btn btn-outline-primary w-100"><i class="bx bx-search"></i></button></div>
    </form>
  </div>

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-export me-1"></i>Barang Keluar ({{ $issues->total() }})</h6></div>
    @if(session('success'))<div class="alert alert-success m-3 mb-0">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger m-3 mb-0">{{ session('error') }}</div>@endif
    @if($issues->isEmpty())
      <div class="sf-empty">Belum ada Barang Keluar.</div>
    @else
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>No</th><th>Tanggal</th><th>Gudang</th><th>WID</th><th>Lokasi</th><th>Penerima</th><th>Barang</th><th>Status</th></tr></thead>
          <tbody>
            @foreach($issues as $issue)
              <tr>
                <td><a class="sf-link" href="{{ route('erp.goods-issues.show', $issue) }}">{{ $issue->issue_no }}</a></td>
                <td>{{ $issue->date?->format('d M Y') }}</td>
                <td>{{ $issue->warehouse?->name ?? '-' }}</td>
                <td>{{ $issue->workItem?->wid_code ?? '-' }}</td>
                <td>{{ $issue->location }}</td>
                <td>{{ $issue->receiver_name }}</td>
                <td class="small">
                  @foreach($issue->items->take(3) as $item)
                    <div>{{ $item->product?->name ?? '-' }}: {{ $qty($item->qty) }} {{ $item->product?->uom?->uom_name }}</div>
                  @endforeach
                  @if($issue->items->count() > 3)<div class="text-muted">+{{ $issue->items->count() - 3 }} barang lain</div>@endif
                </td>
                <td><span class="badge {{ $badge($issue->status) }}">{{ $issue->status }}</span></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <div class="p-3">{{ $issues->links() }}</div>
    @endif
  </div>
</div>
@endsection

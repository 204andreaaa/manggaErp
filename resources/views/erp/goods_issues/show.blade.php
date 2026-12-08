@extends('layouts.home')

@section('title', $issue->issue_no)

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $badge = fn ($s) => in_array($s, ['Issued', 'Received'], true) ? 'bg-label-success' : 'bg-label-warning';
  $who = fn ($u, $at) => $u ? e($u->name).($at ? ' <span class="text-muted small">('.$at->format('d M Y H:i').')</span>' : '') : '-';
  $wid = $issue->workItem;
  $left = [
      ['No Barang Keluar', e($issue->issue_no)],
      ['Tanggal', e($issue->date?->format('d M Y'))],
      ['Gudang Asal', e($issue->warehouse?->name ?? '-')],
      ['WID', $wid ? '<a class="sf-link" href="'.route('erp.work-items.show', $wid).'">'.e($wid->wid_code.' - '.$wid->name).'</a>' : '-'],
      ['Sub Project', e($wid?->subProject?->sub_project_code ?? '-')],
      ['Status', '<span class="badge '.$badge($issue->status).'">'.e($issue->status).'</span>'],
  ];
  $right = [
      ['Lokasi / Site', e($issue->location)],
      ['Alamat / Catatan Lokasi', nl2br(e($issue->location_note ?: '-'))],
      ['Penerima / Teknisi', e($issue->receiver_name)],
      ['Dibuat', $who($issue->creator, $issue->created_at)],
      ['Diverifikasi', $who($issue->verifier, $issue->verified_at)],
      ['Keterangan', nl2br(e($issue->remarks ?: '-'))],
  ];
  $returnable = $issue->items->filter(fn ($i) => $i->qty - $i->returned_all > 0);
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #03c3ec">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-export"></i></span>
      <div><div class="sf-object">Barang Keluar</div><div class="sf-name">{{ $issue->issue_no }} · {{ $issue->location }}</div></div>
    </div>
    <div class="d-flex gap-2">
      @if($issue->status === 'Recorded' && $canVerify)
        <form method="POST" action="{{ route('erp.goods-issues.verify', $issue) }}" onsubmit="return confirm('Barang benar-benar sudah keluar dari gudang? Stok akan dikurangi.')">
          @csrf
          <button class="btn btn-success btn-sm"><i class="bx bx-check-shield me-1"></i>Verifikasi Keluar</button>
        </form>
      @endif
      @if($issue->status === 'Recorded' && $canDelete)
        <form method="POST" action="{{ route('erp.goods-issues.destroy', $issue) }}" onsubmit="return confirm('Hapus Barang Keluar ini?')">
          @csrf @method('DELETE')
          <button class="btn btn-outline-danger btn-sm"><i class="bx bx-trash me-1"></i>Hapus</button>
        </form>
      @endif
      <a href="{{ route('erp.goods-issues.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
    </div>
  </div>

  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-info-circle me-1"></i>Info Barang Keluar</h6></div>
    @include('erp.budget.partials.sf-fields', ['left' => $left, 'right' => $right])
  </div>

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-package me-1"></i>Barang & Pemakaian</h6></div>
    <div class="table-responsive">
      <table class="sf-table">
        <thead><tr><th>Barang</th><th>Supplier</th><th class="text-end">Keluar</th><th class="text-end">Dikembalikan</th><th class="text-end">Terpakai</th><th>Catatan</th></tr></thead>
        <tbody>
          @foreach($issue->items as $item)
            @php $uom = $item->product?->uom?->uom_name; @endphp
            <tr>
              <td>{{ $item->product?->product_code }} - {{ $item->product?->name }}</td>
              <td>{{ $item->supplier?->name ?? 'Tanpa supplier' }}</td>
              <td class="text-end">{{ $qty($item->qty) }} {{ $uom }}</td>
              <td class="text-end">
                {{ $qty($item->returned_received) }} {{ $uom }}
                @if($item->returned_all > $item->returned_received)
                  <div class="small text-warning">+{{ $qty($item->returned_all - $item->returned_received) }} menunggu verifikasi</div>
                @endif
              </td>
              <td class="text-end fw-semibold">{{ $issue->isIssued() ? $qty($item->qty - $item->returned_received).' '.$uom : '-' }}</td>
              <td>{{ $item->remark ?? '-' }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <div class="px-3 pb-3 small text-muted">Terpakai = keluar − dikembalikan (yang sudah diverifikasi). Barang yang tidak kembali dianggap terpakai di lokasi ini.</div>
  </div>

  <div class="sf-card">
    <div class="sf-card-head">
      <h6><i class="bx bx-import me-1"></i>Pengembalian ({{ $issue->returns->count() }})</h6>
      @if($issue->isIssued() && $canCreate && $returnable->isNotEmpty())
        <div class="sf-actions"><button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalReturn"><i class="bx bx-plus me-1"></i>Catat Pengembalian</button></div>
      @endif
    </div>
    @if($issue->status === 'Recorded')
      <div class="sf-empty">Pengembalian bisa dicatat setelah Barang Keluar diverifikasi.</div>
    @elseif($issue->returns->isEmpty())
      <div class="sf-empty">Belum ada barang yang dikembalikan.</div>
    @else
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>No</th><th>Tanggal</th><th>Dikembalikan Oleh</th><th>Barang</th><th>Status</th><th>Diverifikasi</th><th class="text-end">Aksi</th></tr></thead>
          <tbody>
            @foreach($issue->returns as $ret)
              <tr>
                <td>{{ $ret->return_no }}</td>
                <td>{{ $ret->date?->format('d M Y') }}</td>
                <td>{{ $ret->returned_by }}</td>
                <td class="small">
                  @foreach($ret->items as $line)
                    @php $it = $issue->items->firstWhere('id', $line->erp_goods_issue_item_id); @endphp
                    <div>{{ $it?->product?->name ?? '-' }}: {{ $qty($line->qty) }} {{ $it?->product?->uom?->uom_name }}</div>
                  @endforeach
                </td>
                <td><span class="badge {{ $badge($ret->status) }}">{{ $ret->status }}</span></td>
                <td>{!! $who($ret->verifier, $ret->verified_at) !!}</td>
                <td class="text-end">
                  @if($ret->status === 'Recorded')
                    <div class="d-inline-flex gap-1">
                      @if($canVerify)
                        <form method="POST" action="{{ route('erp.goods-returns.verify', $ret) }}" onsubmit="return confirm('Barang sudah diterima kembali di gudang? Stok akan ditambah.')">
                          @csrf<button class="btn btn-success btn-sm"><i class="bx bx-check"></i> Verifikasi</button>
                        </form>
                      @endif
                      @if($canDelete)
                        <form method="POST" action="{{ route('erp.goods-returns.destroy', $ret) }}" onsubmit="return confirm('Hapus pengembalian ini?')">
                          @csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bx bx-trash"></i></button>
                        </form>
                      @endif
                    </div>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>
</div>

@if($issue->isIssued() && $canCreate && $returnable->isNotEmpty())
<div class="modal fade" id="modalReturn" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="{{ route('erp.goods-returns.store', $issue) }}" class="modal-content">
      @csrf
      <div class="modal-header"><h5 class="modal-title">Catat Pengembalian</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label small text-uppercase text-muted">Tanggal <span class="text-danger">*</span></label>
            <input type="date" name="date" class="form-control" required value="{{ old('date', now()->toDateString()) }}">
          </div>
          <div class="col-md-8">
            <label class="form-label small text-uppercase text-muted">Dikembalikan Oleh <span class="text-danger">*</span></label>
            <input type="text" name="returned_by" class="form-control" required maxlength="150" value="{{ old('returned_by', $issue->receiver_name) }}">
          </div>
        </div>
        <table class="table table-sm align-middle">
          <thead><tr><th>Barang</th><th class="text-end">Bisa Dikembalikan</th><th style="width:160px">Qty Kembali</th></tr></thead>
          <tbody>
            @foreach($returnable->values() as $k => $item)
              @php $left = $item->qty - $item->returned_all; @endphp
              <tr>
                <td>{{ $item->product?->name }} <div class="small text-muted">{{ $item->supplier?->name ?? 'Tanpa supplier' }}</div></td>
                <td class="text-end">{{ $qty($left) }} {{ $item->product?->uom?->uom_name }}</td>
                <td>
                  <input type="hidden" name="items[{{ $k }}][issue_item_id]" value="{{ $item->id }}">
                  <input type="number" name="items[{{ $k }}][qty]" class="form-control" min="0" max="{{ $left }}" step="0.01" placeholder="0">
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
        <label class="form-label small text-uppercase text-muted">Keterangan</label>
        <textarea name="remarks" class="form-control" rows="2">{{ old('remarks') }}</textarea>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan (Recorded)</button></div>
    </form>
  </div>
</div>
@endif
@endsection

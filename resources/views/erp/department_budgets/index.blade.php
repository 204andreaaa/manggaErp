@extends('layouts.home')

@section('title', 'Anggaran Departemen')

@section('content')
@php $money = fn ($v) => number_format((float) $v, 0, ',', '.'); @endphp
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="mb-3">
    <h4 class="fw-bold mb-1"><i class="bx bx-wallet text-primary me-2"></i>Anggaran Departemen</h4>
    <small class="text-muted">Anggaran RF Non Project per departemen, tahun dan jenis biaya, diisi head divisi masing-masing. <b>Terpakai</b> = PO Non Project Approved / Completed departemen itu (tanggal PO, jenis biaya RF-nya). Lewat anggaran hanya <b>peringatan</b> di RF, tidak memblokir.</small>
  </div>

  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

  <form method="GET" class="card shadow-sm border-0 mb-3">
    <div class="card-body row g-2 align-items-end">
      <div class="col-md-6">
        <label class="form-label small text-muted mb-1">Departemen</label>
        <select name="department_id" class="form-select" @if($departments->count() < 2) disabled @endif>
          @foreach($departments as $d)<option value="{{ $d->id }}" @selected($department?->id === $d->id)>{{ $d->name }}</option>@endforeach
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Tahun</label>
        <input type="number" name="year" class="form-control" min="2000" max="2100" value="{{ $year }}">
      </div>
      <div class="col-md-3"><button class="btn btn-outline-primary w-100"><i class="bx bx-search me-1"></i>Tampilkan</button></div>
    </div>
  </form>

  @if(!$department)
    <div class="alert alert-warning">Belum ada departemen yang bisa ditampilkan.</div>
  @else
  <form method="POST" action="{{ route('erp.department-budgets.store') }}" class="card shadow-sm border-0">
    @csrf
    <input type="hidden" name="department_id" value="{{ $department->id }}">
    <input type="hidden" name="year" value="{{ $year }}">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h6 class="fw-bold mb-0">{{ $department->name }} · {{ $year }}</h6>
      @unless($canEdit)<span class="badge bg-label-secondary">Lihat saja</span>@endunless
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr><th>Jenis Biaya</th><th class="text-end" style="width:240px">Anggaran</th><th class="text-end">Terpakai</th><th class="text-end">Sisa</th></tr>
        </thead>
        <tbody>
          @php $tb = 0; $ts = 0; @endphp
          @foreach($types as $type)
            @php
              $b = $budget[$type->id] ?? null; $s = $spent[$type->id] ?? 0;
              $tb += $b ?? 0; $ts += $s;
            @endphp
            <tr>
              <td>{{ $type->name }}@if($type->status !== 'active') <span class="badge bg-label-secondary">nonaktif</span>@endif</td>
              <td class="text-end">
                @if($canEdit)
                  <input type="number" name="amounts[{{ $type->id }}]" class="form-control form-control-sm text-end" min="0" step="0.01" value="{{ $b !== null ? (float) $b : '' }}" placeholder="belum diisi">
                @else
                  {{ $b !== null ? $money($b) : '-' }}
                @endif
              </td>
              <td class="text-end">{{ $money($s) }}</td>
              <td class="text-end fw-semibold">
                @if($b === null)
                  <span class="text-muted">{{ $s > 0 ? 'belum ada anggaran' : '-' }}</span>
                @else
                  <span class="{{ $b - $s < 0 ? 'text-danger' : 'text-success' }}">{{ $money($b - $s) }}</span>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
        <tfoot class="table-light fw-bold">
          <tr><td>Total</td><td class="text-end">{{ $money($tb) }}</td><td class="text-end">{{ $money($ts) }}</td><td class="text-end {{ $tb - $ts < 0 ? 'text-danger' : '' }}">{{ $money($tb - $ts) }}</td></tr>
        </tfoot>
      </table>
    </div>
    @if($canEdit)
      <div class="card-footer d-flex justify-content-between align-items-center">
        <small class="text-muted">Kosongkan untuk menghapus anggaran jenis itu.</small>
        <button class="btn btn-primary"><i class="bx bx-save me-1"></i>Simpan Anggaran</button>
      </div>
    @endif
  </form>
  @endif
</div>
@endsection

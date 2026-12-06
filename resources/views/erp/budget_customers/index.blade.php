@extends('layouts.home')

@section('title', 'Budget Customer')

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $money = fn ($v) => 'IDR '.number_format((float) $v, 0, ',', '.');
  $activeParents = $parents->where('status', 'Active');
  $activeCustomers = $customers->where('status', 'active');
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #3aa0e0">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-buildings"></i></span>
      <div><div class="sf-object">Budget Parent → Customer</div><div class="sf-name">Budget Customer</div></div>
    </div>
    @if($canShare)
      <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalShare"><i class="bx bx-plus me-1"></i>Tambah Jatah Customer</button>
    @endif
  </div>

  <div class="sf-card">
    <form method="GET" class="row g-2 p-3 align-items-end">
      <div class="col-md-5">
        <label class="form-label small text-uppercase text-muted">Budget Parent</label>
        <select name="budget_parent_id" class="form-select">
          <option value="">Semua Budget Parent</option>
          @foreach($parents as $p)
            <option value="{{ $p->id }}" @selected((string) request('budget_parent_id') === (string) $p->id)>{{ $p->name }}{{ $p->year ? ' ('.$p->year.')' : '' }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-5">
        <label class="form-label small text-uppercase text-muted">Customer</label>
        <select name="customer_id" class="form-select">
          <option value="">Semua customer</option>
          @foreach($customers as $c)
            <option value="{{ $c->id }}" @selected((string) request('customer_id') === (string) $c->id)>{{ $c->customer_code }} - {{ $c->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2"><button class="btn btn-outline-primary w-100"><i class="bx bx-search me-1"></i>Tampilkan</button></div>
    </form>
  </div>

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-buildings me-1"></i>Jatah Customer ({{ $shares->count() }})</h6></div>
    @if(session('success'))<div class="alert alert-success m-3 mb-0">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger m-3 mb-0">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger m-3 mb-0"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($shares->isEmpty())
      <div class="sf-empty">Belum ada jatah customer. Klik "Tambah Jatah Customer", pilih Budget Parent dan customernya, lalu isi jatahnya.</div>
    @else
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>Budget Parent</th><th>Customer</th><th>KAM</th><th class="text-end">Jatah</th><th class="text-end">Dialokasikan ke WID</th><th class="text-end">Sisa</th><th class="text-end">Projects</th>@if($canShare)<th class="text-end">Aksi</th>@endif</tr></thead>
          <tbody>
            @foreach($shares as $share)
              <tr>
                <td><a href="{{ route('erp.budget-parents.show', $share->budget_parent_id) }}">{{ $share->budgetParent?->name }}</a>@if($share->budgetParent?->year)<div class="small text-muted">{{ $share->budgetParent->year }}</div>@endif</td>
                <td class="fw-semibold">{{ $share->customer?->customer_code }} - {{ $share->customer?->name }}</td>
                <td>{{ $share->customer?->kam?->name ?? '-' }}</td>
                <td class="text-end">{{ $money($share->allocated_budget) }}</td>
                <td class="text-end">{{ $money((float) $share->allocated_budget - (float) $share->remaining_budget) }}</td>
                <td class="text-end fw-semibold {{ (float) $share->remaining_budget <= 0 ? 'text-danger' : 'text-success' }}">{{ $money($share->remaining_budget) }}</td>
                <td class="text-end">{{ $share->sub_projects_count }}</td>
                @if($canShare)
                  <td class="text-end text-nowrap">
                    <form method="POST" action="{{ route('erp.budget-customers.update', $share) }}" class="d-inline-flex gap-1 align-items-center">
                      @csrf @method('PUT')
                      <input type="number" name="allocated_budget" class="form-control form-control-sm" style="width:150px" min="0" step="0.01" value="{{ (float) $share->allocated_budget }}" title="Ubah jatah">
                      <button class="btn btn-sm btn-warning text-white" title="Simpan jatah"><i class="bx bx-save"></i></button>
                    </form>
                    <form method="POST" action="{{ route('erp.budget-customers.destroy', $share) }}" class="d-inline" onsubmit="return confirm('Hapus jatah {{ e($share->customer?->name) }}? Ditolak bila masih dipakai Sub Project.')">
                      @csrf @method('DELETE')
                      <button class="btn btn-sm btn-danger"><i class="bx bx-trash"></i></button>
                    </form>
                  </td>
                @endif
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>

  @if($canShare)
  <div class="modal fade" id="modalShare" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="POST" action="{{ route('erp.budget-customers.add') }}" class="modal-content">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title fw-bold">Tambah Jatah Customer</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-semibold">Budget Parent <span class="text-danger">*</span></label>
            <select name="budget_parent_id" id="shareParent" class="form-select" required>
              <option value="">-- Pilih Budget Parent --</option>
              @foreach($activeParents as $p)
                <option value="{{ $p->id }}" data-remaining="{{ $money($p->remaining_budget) }}" @selected((string) old('budget_parent_id', request('budget_parent_id')) === (string) $p->id)>{{ $p->name }}{{ $p->year ? ' ('.$p->year.')' : '' }}</option>
              @endforeach
            </select>
            <div class="form-text" id="shareRemaining"></div>
            @if($activeParents->isEmpty())<div class="form-text text-danger">Belum ada Budget Parent aktif (menu Budget Parents).</div>@endif
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Customer <span class="text-danger">*</span></label>
            <select name="customer_id" class="form-select" required>
              <option value="">-- Pilih customer --</option>
              @foreach($activeCustomers as $c)
                <option value="{{ $c->id }}" @selected((string) old('customer_id') === (string) $c->id)>{{ $c->customer_code }} - {{ $c->name }}</option>
              @endforeach
            </select>
            @if($activeCustomers->isEmpty())<div class="form-text text-danger">Belum ada customer aktif (menu Finance → Customer).</div>@endif
          </div>
          <div class="mb-1">
            <label class="form-label fw-semibold">Jatah <span class="text-danger">*</span></label>
            <input type="number" name="allocated_budget" class="form-control" required min="0" step="0.01" value="{{ old('allocated_budget') }}">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i>Simpan</button>
        </div>
      </form>
    </div>
  </div>
  @endif
</div>
@endsection

@if($canShare)
@push('scripts')
<script>
  (function () {
    const parent = document.getElementById('shareParent');
    const info = document.getElementById('shareRemaining');
    const show = () => {
      const opt = parent.options[parent.selectedIndex];
      info.textContent = opt && opt.dataset.remaining ? 'Sisa yang bisa dibagi: ' + opt.dataset.remaining : '';
    };
    parent.addEventListener('change', show);
    show();
    @if($errors->any() || old('budget_parent_id'))
      document.addEventListener('DOMContentLoaded', () => new bootstrap.Modal(document.getElementById('modalShare')).show());
    @endif
  })();
</script>
@endpush
@endif

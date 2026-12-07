@extends('layouts.home')

@section('title', 'Budget Parent - ' . $budgetParent->name)

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $bp = $budgetParent;
  $money = fn ($v) => 'IDR '.number_format((float) $v, 0, ',', '.');
  $allocated = (float) $workItems->sum('allocated_budget');
  $shared = (float) $bp->budgetCustomers->sum('allocated_budget');
  $left = [
    ['Nama', '<b>'.e($bp->name).'</b>'],
    ['Budget Code', e($bp->budget_code)],
    ['Tahun', e($bp->year ?? '-')],
    ['Status', '<span class="badge '.($bp->status === 'Active' ? 'bg-label-success' : 'bg-label-secondary').'">'.e($bp->status).'</span>'],
  ];
  $right = [
    ['Terakhir Diubah', e($bp->updated_at?->format('d M Y H:i') ?? '-')],
  ];
  $stats = [
    ['Total Budget', $money($bp->total_budget), 'primary', 'Budget tahun '.($bp->year ?? '-')],
    ['Dibagi ke Customer', $money($shared), 'info', $bp->budgetCustomers->count().' customer'],
    ['Dialokasikan ke WID', $money($allocated), 'warning', $workItems->count().' WID'],
    ['Sisa Budget', $money($bp->remaining_budget), (float) $bp->remaining_budget <= 0 ? 'danger' : 'success', 'Belum dibagi'],
  ];
  $sections = [
    'customers' => ['Budget per Customer', $bp->budgetCustomers->count()],
    'projects' => ['Projects', $bp->subProjects->count()],
    'works' => ['Works (WID)', $workItems->count()],
  ] + \App\Services\WorkItemUsage::sections($usage);
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #e0a63a">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-buildings"></i></span>
      <div><div class="sf-object">Budget Parent</div><div class="sf-name">{{ $bp->name }}</div></div>
    </div>
    <a href="{{ route('erp.budget-parents.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
  </div>

  @include('erp.budget.partials.stat-cards', ['stats' => $stats, 'progress' => [(float) $bp->total_budget - (float) $bp->remaining_budget, $bp->total_budget, 'Budget terbagi']])

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-info-circle"></i>Info Budget Parent</h6></div>
    @include('erp.budget.partials.sf-fields', ['left' => $left, 'right' => $right])
  </div>

  @include('erp.budget.partials.jump-bar', ['sections' => $sections])

  {{-- Budget per Customer --}}
  @php $canShare = auth()->user()->hasPermission('budget_parents.update') || auth()->user()->hasPermission('budgets.update'); @endphp
  <div class="sf-card" id="rel-customers" style="--sf-accent: #3aa0e0">
    <div class="sf-card-head">
      <h6><i class="bx bx-buildings me-1"></i>Budget per Customer</h6>
      @if($canShare)
        <div class="sf-actions"><button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalShare"><i class="bx bx-plus me-1"></i>Tambah Jatah Customer</button></div>
      @endif
    </div>
    @if(session('success'))<div class="alert alert-success m-3 mb-0">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger m-3 mb-0">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger m-3 mb-0"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @if($bp->budgetCustomers->isEmpty())
      <div class="sf-empty">Belum ada jatah customer. Budget tahun ini dibagi ke customer dulu, lalu code project (Sub Project) memilih jatah customernya.</div>
    @else
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>Customer</th><th>KAM</th><th class="text-end">Jatah</th><th class="text-end">Dialokasikan ke WID</th><th class="text-end">Sisa</th><th class="text-end">Projects</th>@if($canShare)<th class="text-end">Aksi</th>@endif</tr></thead>
          <tbody>
            @foreach($bp->budgetCustomers->sortBy(fn ($b) => $b->customer?->name) as $share)
              <tr>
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
      <form method="POST" action="{{ route('erp.budget-customers.store', $bp) }}" class="modal-content">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title fw-bold">Tambah Jatah Customer</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-semibold">Customer <span class="text-danger">*</span></label>
            <select name="customer_id" class="form-select" required>
              <option value="">-- Pilih customer --</option>
              @foreach($customers as $c)
                <option value="{{ $c->id }}" @selected((string) old('customer_id') === (string) $c->id)>{{ $c->customer_code }} - {{ $c->name }}</option>
              @endforeach
            </select>
            @if($customers->isEmpty())<div class="form-text text-danger">Semua customer aktif sudah punya jatah, atau belum ada customer (menu Finance → Customer).</div>@endif
          </div>
          <div class="mb-1">
            <label class="form-label fw-semibold">Jatah <span class="text-danger">*</span></label>
            <input type="number" name="allocated_budget" class="form-control" required min="0" step="0.01" value="{{ old('allocated_budget') }}">
            <div class="form-text">Sisa yang bisa dibagi: {{ $money($bp->remaining_budget) }}</div>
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

  {{-- Projects (Sub Projects) --}}
  <div class="sf-card" id="rel-projects" style="--sf-accent: #7f8de1">
    <div class="sf-card-head">
      <h6><i class="bx bx-git-branch me-1"></i>Projects</h6>
      @if(auth()->user()->hasPermission('sub_projects.view') || auth()->user()->hasPermission('budgets.view'))
        <div class="sf-actions"><a href="{{ route('erp.sub-projects.index') }}" class="btn btn-primary btn-sm"><i class="bx bx-plus me-1"></i>New Project</a></div>
      @endif
    </div>
    @if($bp->subProjects->isEmpty())
      <div class="sf-empty">No records to display</div>
    @else
      <div class="table-responsive">
        <table class="sf-table">
          <thead><tr><th>Project Code</th><th>Project Name</th><th>Customer</th><th class="text-end">Works (WID)</th></tr></thead>
          <tbody>
            @foreach($bp->subProjects as $sp)
              <tr>
                <td><a class="sf-link fw-semibold" href="{{ route('erp.sub-projects.show', $sp) }}">{{ $sp->sub_project_code }}</a></td>
                <td>{{ $sp->name }}</td>
                <td>{{ $sp->customer?->name ?? '-' }}</td>
                <td class="text-end">{{ $sp->work_items_count }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>

  @include('erp.budget.partials.wid-list', ['workItems' => $workItems, 'money' => $money])

  @include('erp.budget.partials.wid-related', ['usage' => $usage, 'money' => $money])
</div>

@push('scripts')
<script>
  // Another user changing anything listed here refreshes the page.
  window.addEventListener('erp-live-update', function (e) {
    if (['budget_parent', 'annual_budget_plan', 'sub_project', 'work_item', 'request_form', 'purchase_order', 'advance_request', 'expense_declaration'].includes(e.detail.record_type)) {
      location.reload();
    }
  });
</script>
@endpush
@endsection

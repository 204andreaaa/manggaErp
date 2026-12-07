@extends('layouts.home')

@section('title', 'Project - ' . $subProject->name)

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $sp = $subProject;
  $bp = $sp->budgetParent;
  $money = fn ($v) => 'IDR '.number_format((float) $v, 0, ',', '.');
  $allocated = (float) $workItems->sum('allocated_budget');
  $remaining = (float) $workItems->sum('remaining_budget');
  $left = [
    ['Kode Project', '<b>'.e($sp->sub_project_code).'</b>'],
    ['Nama Project', e($sp->name)],
    ['Budget Parent', $bp ? '<a class="sf-link" href="'.e(route('erp.budget-parents.show', $bp)).'">'.e($bp->name).'</a>' : '-'],
    ['Customer', e($sp->customer ? $sp->customer->customer_code.' - '.$sp->customer->name : '-')],
    ['KAM', e($sp->customer?->kam?->name ?? '-')],
  ];
  $right = [
    ['Terakhir Diubah', e($sp->updated_at?->format('d M Y H:i') ?? '-')],
  ];
  $pool = $sp->budgetCustomer;
  $stats = array_values(array_filter([
    $pool ? ['Jatah Customer', $money($pool->allocated_budget), 'info', 'Sisa jatah '.$money($pool->remaining_budget)] : null,
    ['Dialokasikan ke WID', $money($allocated), 'primary', $workItems->count().' WID'],
    ['Terpakai', $money($allocated - $remaining), 'warning', 'Realisasi semua WID'],
    ['Sisa (semua WID)', $money($remaining), $remaining <= 0 ? 'danger' : 'success', null],
  ]));
  $sections = ['works' => ['Works (WID)', $workItems->count()]] + \App\Services\WorkItemUsage::sections($usage);
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #7f8de1">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-git-branch"></i></span>
      <div><div class="sf-object">Sub Project</div><div class="sf-name">{{ $sp->name }}</div></div>
    </div>
    <a href="{{ route('erp.sub-projects.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
  </div>

  @include('erp.budget.partials.stat-cards', ['stats' => $stats, 'progress' => [$allocated - $remaining, $allocated, 'Pemakaian budget WID']])

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-info-circle"></i>Info Sub Project</h6></div>
    @include('erp.budget.partials.sf-fields', ['left' => $left, 'right' => $right])
  </div>

  @include('erp.budget.partials.jump-bar', ['sections' => $sections])

  @include('erp.budget.partials.wid-list', ['workItems' => $workItems, 'money' => $money, 'showProject' => false])

  @include('erp.budget.partials.wid-related', ['usage' => $usage, 'money' => $money])
</div>

@push('scripts')
<script>
  // Another user changing anything listed here refreshes the page.
  window.addEventListener('erp-live-update', function (e) {
    if (['sub_project', 'work_item', 'annual_budget_plan', 'request_form', 'purchase_order', 'advance_request', 'expense_declaration'].includes(e.detail.record_type)) {
      location.reload();
    }
  });
</script>
@endpush
@endsection

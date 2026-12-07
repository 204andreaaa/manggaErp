@extends('layouts.home')

@section('title', 'Work (WID) - ' . $workItem->wid_code)

@include('erp.budget.partials.sf-style')

@section('content')
@php
  $w = $workItem;
  $money = fn ($v) => 'IDR '.number_format((float) $v, 0, ',', '.');
  $sp = $w->subProject;
  $bp = $sp?->budgetParent;
  $left = [
    ['Kode WID', '<b>'.e($w->wid_code).'</b>'],
    ['Nama WID', e($w->name)],
    ['Sub Project', $sp ? '<a class="sf-link" href="'.e(route('erp.sub-projects.show', $sp)).'">'.e($sp->sub_project_code.' - '.$sp->name).'</a>' : '-'],
    ['Budget Parent', $bp ? '<a class="sf-link" href="'.e(route('erp.budget-parents.show', $bp)).'">'.e($bp->name).'</a>' : '-'],
  ];
  $right = [
    ['Customer', e($sp?->customer ? $sp->customer->customer_code.' - '.$sp->customer->name : '-')],
    ['Terakhir Diubah', e($w->updated_at?->format('d M Y H:i') ?? '-')],
  ];
  $used = (float) $w->allocated_budget - (float) $w->remaining_budget;
  $stats = [
    ['Alokasi Budget', $money($w->allocated_budget), 'primary', null],
    ['Terpakai', $money($used), 'warning', null],
    ['Sisa Budget', $money($w->remaining_budget), (float) $w->remaining_budget <= 0 ? 'danger' : 'success', null],
  ];
@endphp
<div class="container-xxl flex-grow-1 container-p-y sf-wrap" style="--sf-accent: #4bc076">

  <div class="sf-head">
    <div class="d-flex align-items-center">
      <span class="sf-icon"><i class="bx bx-task"></i></span>
      <div><div class="sf-object">Work Item (WID)</div><div class="sf-name">{{ $w->wid_code }} &middot; {{ $w->name }}</div></div>
    </div>
    <a href="{{ route('erp.work-items.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
  </div>

  @include('erp.budget.partials.stat-cards', ['stats' => $stats, 'progress' => [$used, $w->allocated_budget, 'Pemakaian budget WID']])

  <div class="sf-card">
    <div class="sf-card-head"><h6><i class="bx bx-info-circle"></i>Info WID</h6></div>
    @include('erp.budget.partials.sf-fields', ['left' => $left, 'right' => $right])
  </div>

  @include('erp.budget.partials.jump-bar', ['sections' => \App\Services\WorkItemUsage::sections($usage)])

  @include('erp.budget.partials.wid-related', ['usage' => $usage, 'money' => $money, 'showWid' => false])
</div>

@push('scripts')
<script>
  // Another user changing anything listed here refreshes the page.
  window.addEventListener('erp-live-update', function (e) {
    if (['work_item', 'annual_budget_plan', 'request_form', 'purchase_order', 'advance_request', 'expense_declaration'].includes(e.detail.record_type)) {
      location.reload();
    }
  });
</script>
@endpush
@endsection

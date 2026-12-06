@extends('layouts.home')

@section('title', 'Rekap Budget')

@section('content')
@php
  $money = fn ($v) => number_format((float) $v, 0, ',', '.');
  // plan / used / left of a set of WIDs, from the per WID x type figures
  $sumTypes = function ($wids) use ($types) {
      $t = ['plan' => 0.0, 'used' => 0.0, 'left' => 0.0];
      foreach ($wids as $w) {
          foreach ($types[$w->id] ?? [] as $row) {
              $t['plan'] += (float) $row->plan;
              $t['left'] += (float) $row->remaining;
              $t['used'] += (float) $row->plan - (float) $row->remaining;
          }
      }
      return $t;
  };
  $leftClass = fn ($v) => (float) $v < 0 ? 'text-danger' : ((float) $v == 0 ? 'text-muted' : 'text-success');
@endphp
<style>
  .recap-table td, .recap-table th { white-space: nowrap; vertical-align: middle; }
  .recap-table .lvl-0 { background: rgba(105,108,255,.08); font-weight: 700; }
  .recap-table .lvl-1 { background: rgba(3,195,236,.06); font-weight: 600; }
  .recap-table .lvl-2 { font-weight: 600; }
  .recap-table .lvl-4 td:first-child { color: var(--bs-secondary-color); }
  .recap-toggle { cursor: pointer; user-select: none; }
  .recap-toggle .bx { transition: transform .15s; }
  .recap-toggle.collapsed .bx { transform: rotate(-90deg); }
</style>
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
      <h4 class="fw-bold mb-1"><i class="bx bx-sitemap text-primary me-2"></i>Rekap Budget</h4>
      <small class="text-muted">Budget Parent → Customer → Code project → WID → Jenis Biaya. <b>Budget</b> = total / jatah / alokasi, <b>Dibagi</b> = yang sudah turun ke level bawah, <b>Plan</b> = Budget Plan Detail, <b>Terpakai</b> = kasbon, deklarasi dan PO (termasuk yang sedang diajukan).</small>
    </div>
    <div class="d-flex gap-2">
      <button type="button" class="btn btn-outline-secondary btn-sm" onclick="recapAll(true)"><i class="bx bx-expand-vertical me-1"></i>Buka semua</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" onclick="recapAll(false)"><i class="bx bx-collapse-vertical me-1"></i>Tutup semua</button>
    </div>
  </div>

  <form method="GET" class="card shadow-sm border-0 mb-3">
    <div class="card-body row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Tahun</label>
        <select name="year" class="form-select">
          <option value="all" @selected($year === null)>Semua</option>
          @foreach($years as $y)<option value="{{ $y }}" @selected((int) $year === (int) $y)>{{ $y }}</option>@endforeach
        </select>
      </div>
      <div class="col-md-6">
        <label class="form-label small text-muted mb-1">Budget Parent</label>
        <select name="budget_parent_id" class="form-select">
          <option value="">-- Semua --</option>
          @foreach($allParents as $p)<option value="{{ $p->id }}" @selected((string) request('budget_parent_id') === (string) $p->id)>{{ $p->name }}{{ $p->year ? ' ('.$p->year.')' : '' }}</option>@endforeach
        </select>
      </div>
      <div class="col-md-3"><button class="btn btn-outline-primary w-100"><i class="bx bx-search me-1"></i>Tampilkan</button></div>
    </div>
  </form>

  <div class="card shadow-sm border-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover mb-0 recap-table">
        <thead class="table-light">
          <tr>
            <th>Nama</th><th>KAM</th>
            <th class="text-end">Budget</th><th class="text-end">Dibagi</th><th class="text-end">Belum dibagi</th>
            <th class="text-end">Plan</th><th class="text-end">Terpakai</th><th class="text-end">Sisa Plan</th>
          </tr>
        </thead>
        <tbody>
        @forelse($parents as $parent)
          @php
            $pPath = 'p'.$parent->id;
            $parentWids = $parent->subProjects->flatMap->workItems;
            $pt = $sumTypes($parentWids);
            $groups = $parent->subProjects->groupBy(fn ($sp) => $sp->budget_customer_id ?: 0);
          @endphp
          <tr class="lvl-0" data-path="{{ $pPath }}">
            <td><span class="recap-toggle" data-target="{{ $pPath }}"><i class="bx bx-chevron-down"></i></span>
              <a href="{{ route('erp.budget-parents.show', $parent) }}">{{ $parent->name }}</a>
              <span class="text-muted small">{{ $parent->budget_code }}{{ $parent->year ? ' · '.$parent->year : '' }}</span></td>
            <td></td>
            <td class="text-end">{{ $money($parent->total_budget) }}</td>
            <td class="text-end">{{ $money((float) $parent->total_budget - (float) $parent->remaining_budget) }}</td>
            <td class="text-end {{ $leftClass($parent->remaining_budget) }}">{{ $money($parent->remaining_budget) }}</td>
            <td class="text-end">{{ $money($pt['plan']) }}</td>
            <td class="text-end">{{ $money($pt['used']) }}</td>
            <td class="text-end {{ $leftClass($pt['left']) }}">{{ $money($pt['left']) }}</td>
          </tr>

          @php
            // every customer share, also the ones without a code project yet; older code projects without customer last
            $blocks = $parent->budgetCustomers->sortBy(fn ($b) => $b->customer?->name)->map(fn ($b) => ['share' => $b, 'subs' => $groups->get($b->id, collect())])->values();
            if ($groups->has(0)) { $blocks->push(['share' => null, 'subs' => $groups->get(0)]); }
          @endphp
          @if($blocks->isEmpty())
            <tr data-path="{{ $pPath }}/empty"><td colspan="8" class="ps-5 text-muted small">Belum ada jatah customer.</td></tr>
          @endif
          @foreach($blocks as $block)
            @php
              $share = $block['share'];
              $cPath = $pPath.'/c'.($share?->id ?? 0);
              $ct = $sumTypes($block['subs']->flatMap->workItems);
              $widAllocated = (float) $block['subs']->flatMap->workItems->sum('allocated_budget');
            @endphp
            <tr class="lvl-1" data-path="{{ $cPath }}">
              <td class="ps-4"><span class="recap-toggle" data-target="{{ $cPath }}"><i class="bx bx-chevron-down"></i></span>
                @if($share)<i class="bx bx-buildings me-1"></i>{{ $share->customer?->customer_code }} - {{ $share->customer?->name }}
                @else<span class="text-muted fst-italic">Tanpa customer (Sub Project lama)</span>@endif</td>
              <td>{{ $share?->customer?->kam?->name ?? '' }}</td>
              <td class="text-end">{{ $share ? $money($share->allocated_budget) : '' }}</td>
              <td class="text-end">{{ $money($widAllocated) }}</td>
              <td class="text-end {{ $share ? $leftClass($share->remaining_budget) : '' }}">{{ $share ? $money($share->remaining_budget) : '' }}</td>
              <td class="text-end">{{ $money($ct['plan']) }}</td>
              <td class="text-end">{{ $money($ct['used']) }}</td>
              <td class="text-end {{ $leftClass($ct['left']) }}">{{ $money($ct['left']) }}</td>
            </tr>
            @if($block['subs']->isEmpty())
              <tr data-path="{{ $cPath }}/empty"><td colspan="8" class="ps-5 text-muted small">Belum ada code project.</td></tr>
            @endif
            @foreach($block['subs'] as $sp)
              @php $sPath = $cPath.'/s'.$sp->id; $st = $sumTypes($sp->workItems); @endphp
              <tr class="lvl-2" data-path="{{ $sPath }}">
                <td style="padding-left:3rem"><span class="recap-toggle" data-target="{{ $sPath }}"><i class="bx bx-chevron-down"></i></span>
                  <a href="{{ route('erp.sub-projects.show', $sp) }}">{{ $sp->sub_project_code }}</a> <span class="text-muted small">{{ $sp->name }}</span></td>
                <td></td>
                <td class="text-end">{{ $money($sp->workItems->sum('allocated_budget')) }}</td>
                <td></td><td></td>
                <td class="text-end">{{ $money($st['plan']) }}</td>
                <td class="text-end">{{ $money($st['used']) }}</td>
                <td class="text-end {{ $leftClass($st['left']) }}">{{ $money($st['left']) }}</td>
              </tr>
              @foreach($sp->workItems as $wid)
                @php $wPath = $sPath.'/w'.$wid->id; $wt = $sumTypes([$wid]); $rows = $types[$wid->id] ?? collect(); @endphp
                <tr class="lvl-3" data-path="{{ $wPath }}">
                  <td style="padding-left:4.5rem">@if($rows->isNotEmpty())<span class="recap-toggle" data-target="{{ $wPath }}"><i class="bx bx-chevron-down"></i></span>@endif
                    <a href="{{ route('erp.work-items.show', $wid) }}">{{ $wid->wid_code }}</a> <span class="text-muted small">{{ $wid->name }}</span></td>
                  <td></td>
                  <td class="text-end">{{ $money($wid->allocated_budget) }}</td>
                  <td class="text-end">{{ $money((float) $wid->allocated_budget - (float) $wid->remaining_budget) }}</td>
                  <td class="text-end {{ $leftClass($wid->remaining_budget) }}">{{ $money($wid->remaining_budget) }}</td>
                  <td class="text-end">{{ $money($wt['plan']) }}</td>
                  <td class="text-end">{{ $money($wt['used']) }}</td>
                  <td class="text-end {{ $leftClass($wt['left']) }}">{{ $money($wt['left']) }}</td>
                </tr>
                @foreach($rows->sortBy(fn ($r) => $typeNames[$r->expense_type_id] ?? '') as $row)
                  <tr class="lvl-4" data-path="{{ $wPath }}/t{{ $row->expense_type_id }}">
                    <td style="padding-left:6.5rem">{{ $typeNames[$row->expense_type_id] ?? 'Jenis #'.$row->expense_type_id }}</td>
                    <td></td><td></td><td></td><td></td>
                    <td class="text-end">{{ $money($row->plan) }}</td>
                    <td class="text-end">{{ $money((float) $row->plan - (float) $row->remaining) }}</td>
                    <td class="text-end {{ $leftClass($row->remaining) }}">{{ $money($row->remaining) }}</td>
                  </tr>
                @endforeach
              @endforeach
            @endforeach
          @endforeach
        @empty
          <tr><td colspan="8" class="text-center text-muted py-4">Belum ada Budget Parent{{ $year ? ' tahun '.$year : '' }}.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
  const rows = () => Array.from(document.querySelectorAll('.recap-table tbody tr[data-path]'));
  // a row shows when none of its ancestors is collapsed
  function refresh() {
    const collapsed = Array.from(document.querySelectorAll('.recap-toggle.collapsed')).map(t => t.dataset.target + '/');
    rows().forEach(r => { r.style.display = collapsed.some(c => r.dataset.path.startsWith(c)) ? 'none' : ''; });
  }
  document.querySelectorAll('.recap-toggle').forEach(t => t.addEventListener('click', () => { t.classList.toggle('collapsed'); refresh(); }));
  window.recapAll = function (open) {
    document.querySelectorAll('.recap-toggle').forEach(t => t.classList.toggle('collapsed', !open));
    // keep the top level visible when closing everything
    refresh();
  };
  // start with WIDs closed (expense types hidden)
  document.querySelectorAll('tr.lvl-3 .recap-toggle').forEach(t => t.classList.add('collapsed'));
  refresh();
})();
</script>
@endpush

@extends('layouts.home')

@section('title', 'Area & Work Type')

@use('App\Models\BudgetLookup')

@section('content')
@php $label = BudgetLookup::KINDS[$kind]; @endphp
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
      <h4 class="fw-bold mb-1"><i class="bx bx-map-alt text-primary me-2"></i>Area & Work Type</h4>
      <small class="text-muted">Satu daftar untuk semua perusahaan, dipakai sebagai pilihan di Annual Budget Plan. Nilai yang sudah dipakai tidak bisa diganti namanya atau dihapus, cukup dinonaktifkan: tidak muncul lagi di form baru, data lama tetap.</small>
    </div>
    <button type="button" class="btn btn-primary" onclick="openLookupModal()"><i class="bx bx-plus me-1"></i>Tambah {{ $label }}</button>
  </div>

  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())
    <div class="alert alert-danger mb-3"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
  @endif

  <ul class="nav nav-tabs mb-0">
    @foreach(BudgetLookup::KINDS as $k => $name)
      <li class="nav-item">
        <a class="nav-link {{ $k === $kind ? 'active' : '' }}" href="{{ route('erp.budget-lookups.index', ['kind' => $k]) }}">{{ $name }} <span class="badge bg-label-secondary ms-1">{{ $counts[$k] ?? 0 }}</span></a>
      </li>
    @endforeach
  </ul>

  <div class="card shadow-sm border-0 rounded-top-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr><th style="width:60px">#</th><th>{{ $label }}</th><th>Status</th><th class="text-end">Aksi</th></tr>
        </thead>
        <tbody>
          @forelse($items as $item)
            <tr>
              <td>{{ $loop->iteration }}</td>
              <td class="fw-semibold">{{ $item->name }}</td>
              <td><span class="badge {{ $item->status === 'active' ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $item->status === 'active' ? 'Aktif' : 'Nonaktif' }}</span></td>
              @php $itemJson = ['id' => $item->id, 'name' => $item->name, 'status' => $item->status]; @endphp
              <td class="text-end text-nowrap">
                <button type="button" class="btn btn-sm btn-warning text-white" onclick='openLookupModal(@json($itemJson))'><i class="bx bx-edit-alt"></i></button>
                <form method="POST" action="{{ route('erp.budget-lookups.destroy', $item) }}" class="d-inline"
                      onsubmit="return confirm('Hapus {{ e($item->name) }}? Kalau sudah dipakai, sistem akan menolak.')">
                  @csrf @method('DELETE')
                  <button class="btn btn-sm btn-danger"><i class="bx bx-trash"></i></button>
                </form>
              </td>
            </tr>
          @empty
            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada {{ $label }}.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal fade" id="lookupModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('erp.budget-lookups.store') }}" class="modal-content" id="lookupForm">
      @csrf
      <input type="hidden" name="_method" id="lookupMethod" value="POST">
      <input type="hidden" name="kind" value="{{ $kind }}">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="lookupTitle">Tambah {{ $label }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">{{ $label }} <span class="text-danger">*</span></label>
          <input type="text" name="name" class="form-control" maxlength="150" required value="{{ old('name') }}"
                 placeholder="{{ $kind === BudgetLookup::AREA ? 'mis. Sumatra, Jabodetabek' : 'mis. CME, FO, ITC' }}">
        </div>
        <div class="mb-1">
          <label class="form-label fw-semibold">Status</label>
          <select name="status" class="form-select">
            <option value="active" @selected(old('status', 'active') === 'active')>Aktif</option>
            <option value="inactive" @selected(old('status') === 'inactive')>Nonaktif</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i>Simpan</button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
  const form = document.getElementById('lookupForm');
  const storeUrl = @json(route('erp.budget-lookups.store'));
  const updateUrl = @json(route('erp.budget-lookups.update', ['budget_lookup' => '__ID__']));
  const label = @json($label);

  window.openLookupModal = function (item) {
    form.reset();
    if (item) {
      form.action = updateUrl.replace('__ID__', item.id);
      document.getElementById('lookupMethod').value = 'PUT';
      document.getElementById('lookupTitle').textContent = 'Edit ' + label;
      form.querySelector('[name="name"]').value = item.name;
      form.querySelector('[name="status"]').value = item.status;
    } else {
      form.action = storeUrl;
      document.getElementById('lookupMethod').value = 'POST';
      document.getElementById('lookupTitle').textContent = 'Tambah ' + label;
    }
    new bootstrap.Modal(document.getElementById('lookupModal')).show();
  };

  @if($errors->any())
    new bootstrap.Modal(document.getElementById('lookupModal')).show();
  @endif
})();
</script>
@endpush

@extends('layouts.home')

@section('title', 'Jenis Biaya')

@use('App\Models\ExpenseType')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
      <h4 class="fw-bold mb-1"><i class="bx bx-purchase-tag text-warning me-2"></i>Jenis Biaya</h4>
      <small class="text-muted">Satu daftar untuk semua perusahaan. Dipakai di Budget Plan Detail, Kasbon dan Expense Declaration. Jenis yang sudah dipakai tidak bisa dihapus, cukup dinonaktifkan: tidak muncul lagi di form baru, data lama tetap.</small>
    </div>
    <button type="button" class="btn btn-primary" onclick="openTypeModal()"><i class="bx bx-plus me-1"></i>Tambah Jenis Biaya</button>
  </div>

  @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
  @endif
  @if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger mb-3"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
  @endif

  <div class="card shadow-sm border-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width:60px">#</th>
            <th>Kode</th>
            <th>Nama</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @forelse($types as $type)
            <tr>
              <td>{{ $loop->iteration }}</td>
              <td class="fw-semibold">{{ $type->code }}
                @if($type->isOther())
                  <i class="bx bx-lock-alt text-muted" title="Kasbon jenis ini boleh dideklarasikan ke jenis lain; kode dan status dikunci."></i>
                @endif
              </td>
              <td>{{ $type->name }}</td>
              <td>
                <span class="badge {{ $type->status === 'active' ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $type->status === 'active' ? 'Aktif' : 'Nonaktif' }}</span>
              </td>
              @php $typeJson = ['id' => $type->id, 'code' => $type->code, 'name' => $type->name, 'status' => $type->status, 'locked' => $type->isOther()]; @endphp
              <td class="text-end text-nowrap">
                <button type="button" class="btn btn-sm btn-warning text-white"
                        onclick='openTypeModal(@json($typeJson))'>
                  <i class="bx bx-edit-alt"></i>
                </button>
                @unless($type->isOther())
                  <form method="POST" action="{{ route('erp.expense-types.destroy', $type) }}" class="d-inline"
                        onsubmit="return confirm('Hapus jenis biaya {{ e($type->name) }}? Kalau sudah dipakai, sistem akan menolak.')">
                    @csrf @method('DELETE')
                    <button class="btn btn-sm btn-danger"><i class="bx bx-trash"></i></button>
                  </form>
                @endunless
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada jenis biaya.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal fade" id="typeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="{{ route('erp.expense-types.store') }}" class="modal-content" id="typeForm">
      @csrf
      <input type="hidden" name="_method" id="typeMethod" value="POST">
      <input type="hidden" name="_expense_type_id" id="typeId" value="">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="typeTitle">Tambah Jenis Biaya</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Kode <span class="text-danger">*</span></label>
          <input type="text" name="code" class="form-control text-uppercase" maxlength="30" required value="{{ old('code') }}" placeholder="mis. MATERIALS">
          <div class="form-text" id="typeLockNote" style="display:none">Kode dan status jenis ini dikunci karena dipakai aturan kasbon (boleh dideklarasikan ke jenis lain). Namanya boleh diganti.</div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Nama <span class="text-danger">*</span></label>
          <input type="text" name="name" class="form-control" maxlength="100" required value="{{ old('name') }}" placeholder="mis. Materials">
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
  const form = document.getElementById('typeForm');
  const storeUrl = @json(route('erp.expense-types.store'));
  const updateUrl = @json(route('erp.expense-types.update', ['expense_type' => '__ID__']));

  window.openTypeModal = function (type) {
    const code = form.querySelector('[name="code"]');
    const status = form.querySelector('[name="status"]');
    form.reset();
    if (type) {
      form.action = updateUrl.replace('__ID__', type.id);
      document.getElementById('typeMethod').value = 'PUT';
      document.getElementById('typeTitle').textContent = 'Edit Jenis Biaya';
      code.value = type.code;
      form.querySelector('[name="name"]').value = type.name;
      status.value = type.status;
    } else {
      form.action = storeUrl;
      document.getElementById('typeMethod').value = 'POST';
      document.getElementById('typeTitle').textContent = 'Tambah Jenis Biaya';
      code.value = '';
      form.querySelector('[name="name"]').value = '';
      status.value = 'active';
    }
    document.getElementById('typeId').value = type ? type.id : '';
    const locked = !!(type && type.locked);
    code.readOnly = locked;
    status.querySelectorAll('option').forEach(o => o.disabled = locked && o.value !== 'active');
    document.getElementById('typeLockNote').style.display = locked ? '' : 'none';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('typeModal')).show();
  };

  @if($errors->any())
    // a rejected save reopens the dialog with what was typed
    @php $oldType = ['code' => old('code'), 'name' => old('name'), 'status' => old('status', 'active')]; @endphp
    const old = @json($oldType);
    const failedId = @json(old('_expense_type_id'));
    window.openTypeModal(failedId ? {id: failedId, code: old.code, name: old.name, status: old.status} : null);
    form.querySelector('[name="code"]').value = old.code || '';
    form.querySelector('[name="name"]').value = old.name || '';
  @endif
})();
</script>
@endpush

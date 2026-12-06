@extends('layouts.home')

@section('title', 'Customer')

@section('content')
@php
  $canCreate = auth()->user()->hasPermission('customers.create');
  $canUpdate = auth()->user()->hasPermission('customers.update');
  $canDelete = auth()->user()->hasPermission('customers.delete');
@endphp
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
      <h4 class="fw-bold mb-1"><i class="bx bx-buildings text-primary me-2"></i>Customer</h4>
      <small class="text-muted">Daftar customer perusahaan ini beserta KAM-nya. Customer yang sudah dipakai tidak bisa dihapus, cukup dinonaktifkan: tidak muncul lagi di pilihan baru, data lama tetap.</small>
    </div>
    @if($canCreate)
      <button type="button" class="btn btn-primary" onclick="openCustomerModal()"><i class="bx bx-plus me-1"></i>Tambah Customer</button>
    @endif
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

  <form method="GET" class="card shadow-sm border-0 mb-3">
    <div class="card-body row g-2 align-items-end">
      <div class="col-md-6">
        <label class="form-label small text-muted mb-1">Cari</label>
        <input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Kode, nama, NPWP atau nama kontak">
      </div>
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Status</label>
        <select name="status" class="form-select">
          <option value="active" @selected($status === 'active')>Aktif</option>
          <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
          <option value="all" @selected($status === 'all')>Semua</option>
        </select>
      </div>
      <div class="col-md-3">
        <button class="btn btn-outline-primary w-100"><i class="bx bx-search me-1"></i>Tampilkan</button>
      </div>
    </div>
  </form>

  <div class="card shadow-sm border-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Kode</th>
            <th>Nama</th>
            <th>NPWP</th>
            <th>Kontak</th>
            <th>KAM</th>
            <th>Status</th>
            @if($canUpdate || $canDelete)<th class="text-end">Aksi</th>@endif
          </tr>
        </thead>
        <tbody>
          @forelse($customers as $customer)
            <tr>
              <td class="fw-semibold">{{ $customer->customer_code }}</td>
              <td>
                {{ $customer->name }}
                @if($customer->address)<div class="small text-muted text-truncate" style="max-width:280px" title="{{ $customer->address }}">{{ $customer->address }}</div>@endif
              </td>
              <td>{{ $customer->npwp ?: '-' }}</td>
              <td class="small">
                @if($customer->contact_name || $customer->contact_phone || $customer->contact_email)
                  <div>{{ $customer->contact_name ?: '-' }}</div>
                  <div class="text-muted">{{ collect([$customer->contact_phone, $customer->contact_email])->filter()->join(' · ') }}</div>
                @else
                  -
                @endif
              </td>
              <td>{{ $customer->kam?->name ?? '-' }}</td>
              <td>
                <span class="badge {{ $customer->isActive() ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $customer->isActive() ? 'Aktif' : 'Nonaktif' }}</span>
              </td>
              @if($canUpdate || $canDelete)
                @php
                  $customerJson = $customer->only(['id', 'customer_code', 'name', 'npwp', 'address', 'contact_name', 'contact_phone', 'contact_email', 'kam_user_id', 'status']);
                @endphp
                <td class="text-end text-nowrap">
                  @if($canUpdate)
                    <button type="button" class="btn btn-sm btn-warning text-white" onclick='openCustomerModal(@json($customerJson))'>
                      <i class="bx bx-edit-alt"></i>
                    </button>
                  @endif
                  @if($canDelete)
                    <form method="POST" action="{{ route('erp.customers.destroy', $customer) }}" class="d-inline"
                          onsubmit="return confirm('Hapus customer {{ e($customer->name) }}? Kalau sudah dipakai, sistem akan menolak.')">
                      @csrf @method('DELETE')
                      <button class="btn btn-sm btn-danger"><i class="bx bx-trash"></i></button>
                    </form>
                  @endif
                </td>
              @endif
            </tr>
          @empty
            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada customer.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>

@if($canCreate || $canUpdate)
<div class="modal fade" id="customerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form method="POST" action="{{ route('erp.customers.store') }}" class="modal-content" id="customerForm">
      @csrf
      <input type="hidden" name="_method" id="customerMethod" value="POST">
      <input type="hidden" name="_customer_id" id="customerId" value="">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="customerTitle">Tambah Customer</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label fw-semibold">Kode <span class="text-danger">*</span></label>
            <input type="text" name="customer_code" class="form-control text-uppercase" maxlength="30" required placeholder="mis. IFT">
          </div>
          <div class="col-md-8">
            <label class="form-label fw-semibold">Nama <span class="text-danger">*</span></label>
            <input type="text" name="name" class="form-control" maxlength="150" required placeholder="mis. PT Infrastruktur Telekomunikasi">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">NPWP</label>
            <input type="text" name="npwp" class="form-control" maxlength="30">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">KAM (Key Account Manager) <span class="text-danger">*</span></label>
            <select name="kam_user_id" class="form-select" required>
              <option value="">-- Pilih KAM --</option>
              @foreach($users as $u)
                <option value="{{ $u->id }}">{{ $u->name }}{{ $u->status !== 'active' ? ' (nonaktif)' : '' }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-12">
            <label class="form-label fw-semibold">Alamat</label>
            <textarea name="address" class="form-control" rows="2" maxlength="1000"></textarea>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold">Nama Kontak</label>
            <input type="text" name="contact_name" class="form-control" maxlength="120">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold">Telepon Kontak</label>
            <input type="text" name="contact_phone" class="form-control" maxlength="40">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold">Email Kontak</label>
            <input type="email" name="contact_email" class="form-control" maxlength="150">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold">Status</label>
            <select name="status" class="form-select">
              <option value="active">Aktif</option>
              <option value="inactive">Nonaktif</option>
            </select>
          </div>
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
@endsection

@if($canCreate || $canUpdate)
@push('scripts')
<script>
(function () {
  const form = document.getElementById('customerForm');
  const storeUrl = @json(route('erp.customers.store'));
  const updateUrl = @json(route('erp.customers.update', ['customer' => '__ID__']));
  const fields = ['customer_code', 'name', 'npwp', 'address', 'contact_name', 'contact_phone', 'contact_email', 'kam_user_id', 'status'];

  window.openCustomerModal = function (customer) {
    form.reset();
    const editing = !!(customer && customer.id);
    form.action = editing ? updateUrl.replace('__ID__', customer.id) : storeUrl;
    document.getElementById('customerMethod').value = editing ? 'PUT' : 'POST';
    document.getElementById('customerTitle').textContent = editing ? 'Edit Customer' : 'Tambah Customer';
    document.getElementById('customerId').value = editing ? customer.id : '';
    fields.forEach(name => {
      const el = form.querySelector('[name="' + name + '"]');
      el.value = customer && customer[name] != null ? customer[name] : (name === 'status' ? 'active' : '');
    });
    bootstrap.Modal.getOrCreateInstance(document.getElementById('customerModal')).show();
  };

  @if($errors->any())
    // a rejected save reopens the dialog with what was typed
    @php
      $oldCustomer = collect(['customer_code', 'name', 'npwp', 'address', 'contact_name', 'contact_phone', 'contact_email', 'kam_user_id', 'status'])
        ->mapWithKeys(fn ($f) => [$f => old($f)])->all();
      $oldCustomer['id'] = old('_customer_id');
    @endphp
    window.openCustomerModal(@json($oldCustomer));
  @endif
})();
</script>
@endpush
@endif

@extends('layouts.home')

@php
  $e = $employee;
  $editing = $e->exists;
  $v = fn ($field) => old($field, $e->{$field} instanceof \Carbon\CarbonInterface ? $e->{$field}->format('Y-m-d') : $e->{$field});
  $statuses = ['permanent' => 'Tetap', 'contract' => 'Kontrak', 'probation' => 'Probation', 'internship' => 'Magang', 'freelance' => 'Freelance'];
@endphp

@section('title', $editing ? 'Edit Karyawan - '.$e->name : 'Tambah Karyawan')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="{{ route('erp.hr.employees.index') }}">Data Karyawan</a></li>
        @if($editing)<li class="breadcrumb-item"><a href="{{ route('erp.hr.employees.show', $e) }}">{{ $e->name }}</a></li>@endif
        <li class="breadcrumb-item active fw-semibold">{{ $editing ? 'Edit' : 'Tambah Karyawan' }}</li>
      </ol>
    </nav>
    <a href="{{ $editing ? route('erp.hr.employees.show', $e) : route('erp.hr.employees.index') }}" class="btn btn-sm btn-label-secondary"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
  </div>

  @if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">
      <div class="fw-semibold mb-1">Data belum lengkap:</div>
      <ul class="mb-0">@foreach($errors->all() as $msg)<li>{{ $msg }}</li>@endforeach</ul>
    </div>
  @endif

  <form method="POST" action="{{ $editing ? route('erp.hr.employees.update', $e) : route('erp.hr.employees.store') }}" enctype="multipart/form-data">
    @csrf
    @if($editing) @method('PUT') @endif

    <div class="card shadow-sm border-0 mb-4">
      <div class="card-header"><h5 class="mb-0 fw-bold"><i class="bx bx-briefcase me-2 text-primary"></i>Data Kepegawaian</h5></div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">NIK Karyawan</label>
            <input type="text" name="nik" class="form-control" value="{{ $v('nik') }}" maxlength="50" placeholder="Kosongkan untuk nomor otomatis (EMP-xxxx)">
          </div>
          <div class="col-md-8">
            <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
            <input type="text" name="name" class="form-control" value="{{ $v('name') }}" required maxlength="255">
          </div>
          <div class="col-md-4">
            <label class="form-label">Perusahaan (kontrak & gaji) <span class="text-danger">*</span></label>
            <select name="project_id" class="form-select" required>
              <option value="">- Pilih PT -</option>
              @foreach($companies as $c)
                <option value="{{ $c->id }}" @selected((string) $v('project_id') === (string) $c->id)>{{ $c->letterheadName() }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Departemen <span class="text-danger">*</span></label>
            <select name="department" class="form-select" required>
              <option value="">- Pilih Departemen -</option>
              @foreach($departments->when($e->department && ! $departments->contains($e->department), fn ($d) => $d->push($e->department)) as $d)
                <option value="{{ $d }}" @selected($v('department') === $d)>{{ $d }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Jabatan <span class="text-danger">*</span></label>
            <input type="text" name="position" class="form-control" value="{{ $v('position') }}" maxlength="100" required>
          </div>
          <div class="col-md-4">
            <label class="form-label">Status Kepegawaian <span class="text-danger">*</span></label>
            <select name="employment_status" class="form-select" required>
              @foreach($statuses as $key => $label)
                <option value="{{ $key }}" @selected($v('employment_status') === $key)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Tanggal Bergabung</label>
            <input type="date" name="join_date" class="form-control" value="{{ $v('join_date') }}">
          </div>
          <div class="col-md-4">
            <label class="form-label">Akhir Kontrak / Probation</label>
            <input type="date" name="end_contract_date" class="form-control" value="{{ $v('end_contract_date') }}">
          </div>
          <div class="col-md-6">
            <label class="form-label">Email perusahaan</label>
            <input type="text" class="form-control" value="{{ $e->email ?: '' }}" placeholder="Diisi IT saat membuatkan akun" disabled>
            <div class="form-text">Dibuat dan diatur IT, tidak diisi HRD.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">No. HP</label>
            <input type="text" name="phone" class="form-control" value="{{ $v('phone') }}" maxlength="25">
          </div>
          <div class="col-md-6">
            <label class="form-label">Foto</label>
            <div class="d-flex align-items-center gap-3">
              @if($e->photoUrl())
                <img src="{{ $e->photoUrl() }}" alt="Foto" class="rounded" style="width:56px;height:56px;object-fit:cover">
              @endif
              <div class="flex-grow-1">
                <input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                <div class="form-text">JPG/PNG/WEBP, maks 2 MB.</div>
                @if($e->photoUrl())
                  <div class="form-check mt-1">
                    <input class="form-check-input" type="checkbox" name="remove_photo" value="1" id="remove_photo">
                    <label class="form-check-label small" for="remove_photo">Hapus foto</label>
                  </div>
                @endif
              </div>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Catatan</label>
            <textarea name="notes" class="form-control" rows="2" maxlength="2000">{{ $v('notes') }}</textarea>
          </div>
        </div>
      </div>
    </div>

    @if($showSensitive)
      <div class="card shadow-sm border-0 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
          <h5 class="mb-0 fw-bold"><i class="bx bx-lock-alt me-2 text-danger"></i>Data Pribadi & Sensitif</h5>
          <span class="badge bg-label-danger">Hanya HRD, CEO & superadmin</span>
        </div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Jenis Kelamin</label>
              <select name="gender" class="form-select">
                <option value="">-</option>
                <option value="male" @selected($v('gender') === 'male')>Laki-laki</option>
                <option value="female" @selected($v('gender') === 'female')>Perempuan</option>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Tempat Lahir</label>
              <input type="text" name="place_of_birth" class="form-control" value="{{ $v('place_of_birth') }}" maxlength="100">
            </div>
            <div class="col-md-4">
              <label class="form-label">Tanggal Lahir</label>
              <input type="date" name="date_of_birth" class="form-control" value="{{ $v('date_of_birth') }}">
            </div>
            <div class="col-md-3">
              <label class="form-label">No. KTP</label>
              <input type="text" name="id_card_number" class="form-control" value="{{ $v('id_card_number') }}" maxlength="30">
            </div>
            <div class="col-md-3">
              <label class="form-label">NPWP</label>
              <input type="text" name="tax_id" class="form-control" value="{{ $v('tax_id') }}" maxlength="30">
            </div>
            <div class="col-md-3">
              <label class="form-label">BPJS Ketenagakerjaan</label>
              <input type="text" name="bpjs_tk" class="form-control" value="{{ $v('bpjs_tk') }}" maxlength="30">
            </div>
            <div class="col-md-3">
              <label class="form-label">BPJS Kesehatan</label>
              <input type="text" name="bpjs_kes" class="form-control" value="{{ $v('bpjs_kes') }}" maxlength="30">
            </div>
            <div class="col-md-4">
              <label class="form-label">Bank</label>
              <input type="text" name="bank_name" class="form-control" value="{{ $v('bank_name') }}" maxlength="50">
            </div>
            <div class="col-md-4">
              <label class="form-label">No. Rekening</label>
              <input type="text" name="bank_account_number" class="form-control" value="{{ $v('bank_account_number') }}" maxlength="50">
            </div>
            <div class="col-md-4">
              <label class="form-label">Atas Nama Rekening</label>
              <input type="text" name="bank_account_holder" class="form-control" value="{{ $v('bank_account_holder') }}" maxlength="100">
            </div>
            <div class="col-md-4">
              <label class="form-label">Gaji Pokok (IDR)</label>
              <input type="number" name="basic_salary" class="form-control" value="{{ $v('basic_salary') }}" min="0" step="1">
            </div>
            <div class="col-md-4">
              <label class="form-label">Kontak Darurat (Nama)</label>
              <input type="text" name="emergency_contact_name" class="form-control" value="{{ $v('emergency_contact_name') }}" maxlength="100">
            </div>
            <div class="col-md-4">
              <label class="form-label">Kontak Darurat (No. HP)</label>
              <input type="text" name="emergency_contact_phone" class="form-control" value="{{ $v('emergency_contact_phone') }}" maxlength="25">
            </div>
            <div class="col-12">
              <label class="form-label">Alamat Domisili</label>
              <textarea name="address" class="form-control" rows="2" maxlength="2000">{{ $v('address') }}</textarea>
            </div>
          </div>
        </div>
      </div>
    @endif

    @unless($editing)
      <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
          <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="request_account" value="1" id="request_account" @checked(old('request_account'))
                   onchange="document.getElementById('account_notes_box').classList.toggle('d-none', !this.checked)">
            <label class="form-check-label fw-semibold" for="request_account">
              <i class="bx bx-key me-1 text-primary"></i>Ajukan akun login & email perusahaan ke IT
            </label>
            <div class="form-text">IT dapat notifikasi, lalu membuatkan akun dan email perusahaan untuk karyawan ini.</div>
          </div>
          <div id="account_notes_box" class="{{ old('request_account') ? '' : 'd-none' }}">
            <label class="form-label">Catatan untuk IT</label>
            <label class="form-label d-block mt-1">Butuh akses ke perusahaan</label>
            @foreach($companies as $c)
              <div class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" name="account_projects[]" value="{{ $c->id }}" id="acc_proj{{ $c->id }}"
                       @checked(in_array($c->id, array_map('intval', old('account_projects', [])), true))>
                <label class="form-check-label" for="acc_proj{{ $c->id }}">{{ $c->name }}</label>
              </div>
            @endforeach
            <div class="form-text mb-2">Perusahaan kontraknya selalu ikut. Centang yang lain bila ia juga bekerja di sana.</div>
            <label class="form-label">Catatan untuk IT</label>
            <textarea name="account_notes" class="form-control" rows="2" maxlength="2000" placeholder="Misal: butuh akses RF & kasbon, mulai kerja 1 Des">{{ old('account_notes') }}</textarea>
          </div>
        </div>
      </div>
    @endunless

    <div class="d-flex justify-content-end gap-2">
      <a href="{{ $editing ? route('erp.hr.employees.show', $e) : route('erp.hr.employees.index') }}" class="btn btn-label-secondary">Batal</a>
      <button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i>{{ $editing ? 'Simpan Perubahan' : 'Simpan Karyawan' }}</button>
    </div>
  </form>
</div>
@endsection

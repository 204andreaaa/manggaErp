@extends('layouts.home')

@section('title', 'Pengajuan Akun - '.($employee?->name ?? ''))

@use('App\Models\AccountRequest')
@php
  $r = $accountRequest;
  $e = $employee;
  $oldRoles = old('roles', $suggestedRole ? [$suggestedRole] : []);
  $oldProjects = array_map('intval', old('projects', $r->requested_projects ?: ($e->project_id ? [$e->project_id] : [])));
@endphp

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="{{ route('erp.account-requests.index') }}">Pengajuan Akun</a></li>
        <li class="breadcrumb-item active fw-semibold">{{ $e->name }}</li>
      </ol>
    </nav>
    <a href="{{ route('erp.account-requests.index') }}" class="btn btn-sm btn-label-secondary"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
  </div>

  @if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm">{{ session('error') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">
      <ul class="mb-0">@foreach($errors->all() as $msg)<li>{{ $msg }}</li>@endforeach</ul>
    </div>
  @endif

  <div class="row g-4">
    <div class="col-lg-4">
      <div class="card shadow-sm border-0">
        <div class="card-header d-flex justify-content-between align-items-center">
          <h6 class="mb-0 fw-bold">{{ AccountRequest::TYPE_LABELS[$r->type] ?? 'Pengajuan' }}</h6>
          <span class="badge bg-label-{{ AccountRequest::STATUS_COLORS[$r->status] ?? 'secondary' }}">{{ AccountRequest::STATUS_LABELS[$r->status] ?? $r->status }}</span>
        </div>
        <div class="card-body">
          <dl class="mb-0">
            <dt class="small text-muted">Karyawan</dt><dd>{{ $e->name }} <small class="text-muted">({{ $e->nik }})</small></dd>
            <dt class="small text-muted">Perusahaan (kontrak & gaji)</dt><dd>{{ $e->project?->letterheadName() ?? '-' }}</dd>
            @if($r->type === 'create')
              <dt class="small text-muted">Akses diminta HRD</dt><dd>{{ $requestedProjects->pluck('name')->implode(', ') ?: '-' }}</dd>
            @endif
            <dt class="small text-muted">Departemen / Jabatan</dt><dd>{{ $e->department ?? '-' }} / {{ $e->position ?? '-' }}</dd>
            <dt class="small text-muted">No. HP</dt><dd>{{ $e->phone ?? '-' }}</dd>
            <dt class="small text-muted">Mulai kerja</dt><dd>{{ $e->join_date?->format('d M Y') ?? '-' }}</dd>
            <dt class="small text-muted">Diajukan</dt><dd>{{ $r->requester?->name ?? '-' }}, {{ $r->created_at->format('d M Y H:i') }}</dd>
            @if($r->type === 'deactivate')
              <dt class="small text-muted">Akun</dt><dd>{{ $e->user?->username ?? '-' }}</dd>
              <dt class="small text-muted">Keluar</dt><dd>{{ \App\Models\Employee::STATUS_LABELS[$r->exit_status] ?? '-' }} per {{ $r->exit_date?->format('d M Y') ?? '-' }}</dd>
            @endif
            <dt class="small text-muted">Catatan HRD</dt><dd class="mb-0">{{ $r->notes ?: '-' }}</dd>
          </dl>
        </div>
      </div>
    </div>

    <div class="col-lg-8">
      @if(! $r->isPending())
        <div class="card shadow-sm border-0">
          <div class="card-body">
            <p class="mb-1">Diproses oleh <strong>{{ $r->processor?->name ?? '-' }}</strong> pada {{ $r->processed_at?->format('d M Y H:i') }}.</p>
            @if($r->user)<p class="mb-0">{{ $r->type === 'deactivate' ? 'Akun dinonaktifkan' : 'Akun dibuat' }}: <strong>{{ $r->user->username }}</strong> · {{ $r->user->email }}</p>@endif
            @if($r->reject_reason)<p class="mb-0 text-danger">Alasan ditolak: {{ $r->reject_reason }}</p>@endif
          </div>
        </div>
      @elseif($r->type === 'reactivate')
        <form method="POST" action="{{ route('erp.account-requests.complete', $r) }}" class="card shadow-sm border-0 mb-4" autocomplete="off">
          @csrf
          <div class="card-header"><h6 class="mb-0 fw-bold"><i class="bx bx-revision me-1 text-success"></i>Aktifkan Kembali Akun</h6></div>
          <div class="card-body">
            <p class="mb-2">Akun lama <strong>{{ $e->user?->username ?? '-' }}</strong> akan aktif lagi dengan role dan akses perusahaan seperti sebelumnya. Bila email lamanya sudah ditutup, buat ulang atau ganti dengan email baru.</p>
            <div class="row g-3">
              <div class="col-md-12">
                <label class="form-label">Email perusahaan <span class="text-danger">*</span></label>
                <input type="email" name="email" class="form-control" value="{{ old('email', $e->user?->email) }}" required>
              </div>
              <div class="col-md-6">
                <label class="form-label">Password baru</label>
                <input type="password" name="password" class="form-control" minlength="6" autocomplete="new-password" placeholder="Kosongkan bila tetap">
              </div>
              <div class="col-md-6">
                <label class="form-label">Ulangi password baru</label>
                <input type="password" name="password_confirmation" class="form-control" minlength="6" autocomplete="new-password">
              </div>
            </div>
          </div>
          <div class="card-footer text-end">
            <button type="submit" class="btn btn-success"><i class="bx bx-check me-1"></i>Aktifkan & Selesaikan</button>
          </div>
        </form>
      @elseif($r->type === 'deactivate')
        <form method="POST" action="{{ route('erp.account-requests.complete', $r) }}" class="card shadow-sm border-0 mb-4"
              onsubmit="return confirm('Nonaktifkan akun {{ $e->user?->username }}? Akun langsung tidak bisa login.')">
          @csrf
          <div class="card-header"><h6 class="mb-0 fw-bold"><i class="bx bx-user-x me-1 text-danger"></i>Nonaktifkan Akun</h6></div>
          <div class="card-body">
            <p class="mb-2">Akun <strong>{{ $e->user?->username ?? '-' }}</strong> akan dinonaktifkan (langsung tidak bisa login dan yang sedang login keluar), lalu {{ $e->name }} tercatat <strong>{{ \App\Models\Employee::STATUS_LABELS[$r->exit_status] ?? 'Resign' }}</strong> per {{ $r->exit_date?->format('d M Y') }}.</p>
            <div class="alert alert-info small py-2 mb-0">Jangan lupa menutup juga email perusahaannya ({{ $e->user?->email ?? '-' }}) di layanan email kantor. Data dan dokumen karyawan tetap tersimpan.</div>
          </div>
          <div class="card-footer text-end">
            <button type="submit" class="btn btn-danger"><i class="bx bx-check me-1"></i>Nonaktifkan & Selesaikan</button>
          </div>
        </form>
      @endif
      @if($r->isPending() && in_array($r->type, ['deactivate', 'reactivate'], true))
        <form method="POST" action="{{ route('erp.account-requests.reject', $r) }}" class="card shadow-sm border-0">
          @csrf
          <div class="card-body">
            <label class="form-label fw-semibold text-danger">Tolak pengajuan</label>
            <textarea name="reject_reason" class="form-control mb-2" rows="2" maxlength="2000" required></textarea>
            <button type="submit" class="btn btn-label-danger btn-sm">Tolak & beri tahu HRD</button>
          </div>
        </form>
      @elseif($r->isPending())
        <form method="POST" action="{{ route('erp.account-requests.complete', $r) }}" class="card shadow-sm border-0 mb-4" autocomplete="off">
          @csrf
          <div class="card-header"><h6 class="mb-0 fw-bold"><i class="bx bx-user-plus me-1 text-primary"></i>Buat Akun</h6></div>
          <div class="card-body">
            <div class="alert alert-info small py-2">Buat dulu email perusahaannya di layanan email kantor, lalu tulis alamatnya di sini. Password disampaikan ke karyawan secara langsung, tidak dikirim lewat notifikasi.</div>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Username <span class="text-danger">*</span></label>
                <input type="text" name="username" class="form-control" value="{{ old('username', $suggestedUsername) }}" required>
              </div>
              <div class="col-md-6">
                <label class="form-label">Email perusahaan <span class="text-danger">*</span></label>
                <input type="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="nama@mandau.id" required>
              </div>
              <div class="col-md-4">
                <label class="form-label">No. HP</label>
                <input type="text" name="phone" class="form-control" value="{{ old('phone', $e->phone) }}">
              </div>
              <div class="col-md-4">
                <label class="form-label">Password <span class="text-danger">*</span></label>
                <input type="password" name="password" class="form-control" minlength="6" required autocomplete="new-password">
              </div>
              <div class="col-md-4">
                <label class="form-label">Ulangi password <span class="text-danger">*</span></label>
                <input type="password" name="password_confirmation" class="form-control" minlength="6" required autocomplete="new-password">
              </div>
              <div class="col-md-6">
                <label class="form-label">Role <span class="text-danger">*</span></label>
                <select name="roles[]" class="form-select" required>
                  <option value="">- Pilih role -</option>
                  @foreach($roles as $role)
                    <option value="{{ $role->slug }}" @selected(in_array($role->slug, $oldRoles, true))>{{ $role->name }}{{ $role->slug === $suggestedRole ? ' (usulan dari departemen)' : '' }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label d-block">Akses Perusahaan <span class="text-danger">*</span></label>
                @foreach($projects as $p)
                  <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="projects[]" value="{{ $p->id }}" id="proj{{ $p->id }}" @checked(in_array($p->id, $oldProjects, true))>
                    <label class="form-check-label" for="proj{{ $p->id }}">{{ $p->name }}</label>
                  </div>
                @endforeach
              </div>
            </div>
          </div>
          <div class="card-footer text-end">
            <button type="submit" class="btn btn-primary"><i class="bx bx-check me-1"></i>Buat Akun & Selesaikan</button>
          </div>
        </form>

        <form method="POST" action="{{ route('erp.account-requests.reject', $r) }}" class="card shadow-sm border-0">
          @csrf
          <div class="card-body">
            <label class="form-label fw-semibold text-danger">Tolak pengajuan</label>
            <textarea name="reject_reason" class="form-control mb-2" rows="2" maxlength="2000" placeholder="Alasan, misal: data jabatan belum diisi" required></textarea>
            <button type="submit" class="btn btn-label-danger btn-sm">Tolak & beri tahu HRD</button>
          </div>
        </form>
      @endif
    </div>
  </div>
</div>
@endsection

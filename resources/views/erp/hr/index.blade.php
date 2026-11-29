@extends('layouts.home')

@section('title', 'HRIS - Data Karyawan')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    {{-- Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <h4 class="fw-bold mb-1"><i class="bx bx-user-pin text-primary me-2"></i>Human Resource Information System (HRIS)</h4>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                    <li class="breadcrumb-item text-muted">HRIS</li>
                    <li class="breadcrumb-item active fw-semibold">Data Karyawan</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex gap-2">
            @if(auth()->user()->hasPermission('employees.create'))
                <a href="{{ route('erp.hr.employees.create') }}" class="btn btn-primary"><i class="bx bx-plus me-1"></i>Tambah Karyawan</a>
            @endif
        </div>
    </div>

    @include('erp.partials.all_companies_note', ['what' => 'Data karyawan'])

    {{-- Stats Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="card card-border-shadow-primary h-100 shadow-sm border-0">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2 pb-1">
                        <div class="avatar me-2">
                            <span class="avatar-initial rounded bg-label-primary"><i class="bx bx-group"></i></span>
                        </div>
                        <h4 class="ms-1 mb-0">{{ $totalEmployees }}</h4>
                    </div>
                    <p class="mb-0 text-muted small fw-semibold">Total Karyawan Terdaftar</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card card-border-shadow-success h-100 shadow-sm border-0">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2 pb-1">
                        <div class="avatar me-2">
                            <span class="avatar-initial rounded bg-label-success"><i class="bx bx-user-check"></i></span>
                        </div>
                        <h4 class="ms-1 mb-0">{{ $activeEmployees }}</h4>
                    </div>
                    <p class="mb-0 text-muted small fw-semibold">Karyawan Aktif</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card card-border-shadow-info h-100 shadow-sm border-0">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2 pb-1">
                        <div class="avatar me-2">
                            <span class="avatar-initial rounded bg-label-info"><i class="bx bx-key"></i></span>
                        </div>
                        <h4 class="ms-1 mb-0">{{ $linkedUsers }}</h4>
                    </div>
                    <p class="mb-0 text-muted small fw-semibold">Terhubung Akun Login</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card card-border-shadow-warning h-100 shadow-sm border-0">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2 pb-1">
                        <div class="avatar me-2">
                            <span class="avatar-initial rounded bg-label-warning"><i class="bx bx-buildings"></i></span>
                        </div>
                        <h4 class="ms-1 mb-0">{{ $departmentCount }}</h4>
                    </div>
                    <p class="mb-0 text-muted small fw-semibold">Divisi / Departemen</p>
                </div>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible border-0 shadow-sm" role="alert">
            <i class="bx bx-check-circle me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Filters --}}
    <form method="GET" action="{{ route('erp.hr.employees.index') }}" class="card shadow-sm border-0 mb-3" id="employee-filters">
        <div class="card-body py-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small mb-1">Cari</label>
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Nama, NIK, jabatan atau departemen">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Perusahaan</label>
                    <select name="project_id" class="form-select">
                        <option value="">Semua perusahaan</option>
                        @foreach($companies as $c)
                            <option value="{{ $c->id }}" @selected((string) $filters['project_id'] === (string) $c->id)>{{ $c->letterheadName() }}</option>
                        @endforeach
                        <option value="none" @selected($filters['project_id'] === 'none')>Belum diisi</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Status</label>
                    <select name="status" class="form-select">
                        @foreach(\App\Models\Employee::STATUS_LABELS as $key => $label)
                            <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                        @endforeach
                        <option value="all" @selected($filters['status'] === 'all')>Semua status</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bx bx-search me-1"></i>Cari</button>
                    <a href="{{ route('erp.hr.employees.index') }}" class="btn btn-label-secondary" title="Reset"><i class="bx bx-reset"></i></a>
                </div>
            </div>
        </div>
    </form>

    {{-- Employees Table --}}
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0 fw-bold"><i class="bx bx-id-card me-2 text-primary"></i>Direktori Karyawan (Master Employees)</h5>
            <span class="badge bg-label-primary px-3 py-2 rounded-pill">{{ count($employees) }} Karyawan</span>
        </div>
        <div class="table-responsive text-nowrap">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:60px" class="text-center">No</th>
                        <th>NIK</th>
                        <th>Nama Karyawan</th>
                        <th>Perusahaan</th>
                        <th>Departemen & Jabatan</th>
                        <th>Kontak</th>
                        <th class="text-center">Akun Login</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($employees as $index => $emp)
                        <tr>
                            <td class="text-center text-muted fw-semibold">{{ $index + 1 }}</td>
                            <td>
                                <span class="badge bg-label-secondary font-monospace px-2 py-1">{{ $emp->nik ?? '-' }}</span>
                            </td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="avatar avatar-sm me-2">
                                        @if($emp->photoUrl())
                                            <img src="{{ $emp->photoUrl() }}" alt="" class="rounded-circle" style="object-fit:cover">
                                        @else
                                            <span class="avatar-initial rounded-circle bg-label-primary fw-bold">
                                                {{ strtoupper(substr($emp->name, 0, 1)) }}
                                            </span>
                                        @endif
                                    </div>
                                    <div>
                                        <a class="fw-bold" href="{{ route('erp.hr.employees.show', $emp) }}">{{ $emp->name }}</a>
                                        <small class="text-muted">{{ $emp->email ?? '-' }}</small>
                                    </div>
                                </div>
                            </td>
                            <td><small class="fw-semibold">{{ $emp->project?->letterheadName() ?? '-' }}</small></td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $emp->position ?? 'Staff' }}</div>
                                <span class="badge bg-label-info font-monospace" style="font-size: 0.72rem;">{{ $emp->department ?? '-' }}</span>
                            </td>
                            <td>
                                <small class="text-muted"><i class="bx bx-phone me-1"></i>{{ $emp->phone ?? '-' }}</small>
                            </td>
                            <td class="text-center">
                                @if($emp->user)
                                    <span class="badge bg-label-success px-2 py-1" title="Username: {{ $emp->user->username }}">
                                        <i class="bx bx-check-circle me-1"></i>{{ $emp->user->username }}
                                    </span>
                                @else
                                    <span class="badge bg-label-secondary px-2 py-1">
                                        <i class="bx bx-x-circle me-1"></i>Non-Login
                                    </span>
                                @endif
                            </td>
                            <td class="text-center">
                                <span class="badge bg-label-{{ $emp->status === 'active' ? 'success' : 'danger' }}">{{ $emp->statusLabel() }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">Belum ada data karyawan</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

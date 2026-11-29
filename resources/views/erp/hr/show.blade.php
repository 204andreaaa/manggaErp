@extends('layouts.home')

@section('title', 'Karyawan - ' . $employee->name)

@include('erp.hr.partials.style')

@section('content')
@php
  $e = $employee;
  $money = fn ($v) => $v === null ? '-' : 'IDR '.number_format((float) $v, 0, ',', '.');
  $canEdit = auth()->user()->hasPermission('employees.update');
  $sensitive = $e->sensitiveVisibleTo(auth()->user());
  $genders = ['male' => 'Laki-laki', 'female' => 'Perempuan'];
  $born = collect([$e->place_of_birth, $e->date_of_birth?->format('d M Y')])->filter()->implode(', ');
  $private = [
    ['Jenis Kelamin', $genders[$e->gender] ?? '-'],
    ['Tempat, Tanggal Lahir', $born ?: '-'],
    ['No. KTP', $e->id_card_number ?: '-'],
    ['NPWP', $e->tax_id ?: '-'],
    ['BPJS Ketenagakerjaan', $e->bpjs_tk ?: '-'],
    ['BPJS Kesehatan', $e->bpjs_kes ?: '-'],
    ['Gaji Pokok', $money($e->basic_salary)],
    ['Alamat Domisili', $e->address ?: '-'],
    ['Kontak Darurat', collect([$e->emergency_contact_name, $e->emergency_contact_phone])->filter()->implode(' · ') ?: '-'],
  ];
  $badge = fn ($s) => match ($s) {
      'Approved', 'Completed', 'Paid', 'Closed' => 'success',
      'Rejected', 'Cancelled' => 'danger',
      'Submitted', 'Pending', 'Waiting Approval', 'Unpaid' => 'warning',
      default => 'secondary',
  };
  $years = $e->join_date ? number_format($e->join_date->floatDiffInYears(now()), 1, ',', '.').' tahun' : '-';
  $bank = collect([$e->bank_name, $e->bank_account_number])->filter()->implode(' · ');
  $info = [
    ['bx-buildings', 'info', 'Perusahaan (kontrak & gaji)', $e->project?->letterheadName() ?? '-'],
    ($alsoAt = $e->user?->projects->where('id', '!=', $e->project_id)->pluck('name')->implode(', '))
        ? ['bx-transfer', 'info', 'Juga bekerja di', $alsoAt] : null,
    ['bx-envelope', 'primary', 'Email', $e->email ?: '-'],
    ['bx-phone', 'success', 'Telepon', $e->phone ?: '-'],
    ['bx-calendar-check', 'info', 'Tanggal Bergabung', $e->join_date?->format('d M Y') ?? '-'],
    ['bx-time-five', 'warning', 'Masa Kerja', $years],
    ['bx-calendar-x', 'danger', 'Akhir Kontrak / Probation', $e->end_contract_date?->format('d M Y') ?? '-'],
    $sensitive ? ['bx-credit-card', 'secondary', 'Rekening Bank', $bank ? $bank.($e->bank_account_holder ? ' a.n '.$e->bank_account_holder : '') : '-'] : null,
    ['bx-key', 'primary', 'Akun Login', $e->user
        ? $e->user->username.($e->user->status === 'active' ? '' : ' (nonaktif)')
        : ($accountRequests->where('type', 'create')->contains('status', 'pending') ? 'Menunggu dibuatkan IT' : 'Belum terhubung')],
    $e->status !== 'active' ? ['bx-log-out', 'danger', 'Keluar', $e->statusLabel().' per '.($e->exit_date?->format('d M Y') ?? '-').($e->exit_reason ? ' · '.$e->exit_reason : '')] : null,
    $accountRequests->where('type', 'deactivate')->contains('status', 'pending')
        ? ['bx-time', 'warning', 'Keluar', 'Menunggu IT menonaktifkan akun'] : null,
  ];
  $info = array_filter($info);
  $declarationCount = $kasbons->sum(fn ($k) => $k->expenseDeclarations->count()) + $standaloneDeclarations->count();
  // [tab key, label, icon, colour, count]; only tabs the viewer may see
  $tabList = collect([
    ['summary', 'Ringkasan', 'bx-grid-alt', 'primary', null],
    ['rf', 'Request Form', 'bx-file', 'info', $requestForms->count()],
    ['kasbon', 'Kasbon Project', 'bx-wallet', 'warning', $kasbons->count() + $standaloneDeclarations->count()],
    ['advexnpj', 'ADVEXNPJ Non Project', 'bx-money', 'success', $advances->count()],
    ['leave', 'Cuti', 'bx-calendar-event', 'secondary', null],
  ])->filter(fn ($t) => $t[0] === 'summary' || $tabs[$t[0]]);
  $kinds = [
    'rf' => ['Request Form', 'bx-file', 'info'],
    'kasbon' => ['Advance Request', 'bx-wallet', 'warning'],
    'declaration' => ['Expense Declaration', 'bx-receipt', 'primary'],
    'advexnpj' => ['ADVEXNPJ', 'bx-money', 'success'],
  ];
  $year = now()->year;
  $cards = collect([
    $tabs['rf'] ? ['bx-file', 'info', 'Request Form '.$year, $requestForms->filter(fn ($r) => $r->rf_date?->year === $year)->count().' RF', $money($requestForms->filter(fn ($r) => $r->rf_date?->year === $year)->sum('total_amount'))] : null,
    $tabs['kasbon'] ? ['bx-wallet', 'warning', 'Kasbon Project', $kasbons->count().' kasbon', $declarationCount.' deklarasi'] : null,
    $tabs['advexnpj'] ? ['bx-money', 'success', 'ADVEXNPJ', $money($advances->where('status', '!=', 'Cancelled')->sum('advance_amount')), $advances->count().' record'] : null,
    ['bx-calendar-event', 'secondary', 'Sisa Cuti', 'Soon', 'Leave Request segera hadir'],
  ])->filter();
@endphp
<div class="container-xxl flex-grow-1 container-p-y">

  @if(session('success'))
    <div class="alert alert-success alert-dismissible d-flex align-items-center border-0 shadow-sm" role="alert">
      <i class="bx bx-check-circle fs-4 me-2"></i>{{ session('success') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  @endif
  @if(session('error'))
    <div class="alert alert-danger alert-dismissible d-flex align-items-center border-0 shadow-sm" role="alert">
      <i class="bx bx-error-circle fs-4 me-2"></i>{{ session('error') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  @endif

  <div class="d-flex justify-content-between align-items-center mb-3">
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0">
        @if(auth()->user()->hasPermission('employees.view'))<li class="breadcrumb-item"><a href="{{ route('erp.hr.employees.index') }}">Data Karyawan</a></li>@endif
        <li class="breadcrumb-item active fw-semibold">{{ $e->name }}</li>
      </ol>
    </nav>
    <div class="d-flex gap-2">
      @if($canRequestAccount)
        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#accountRequestModal"><i class="bx bx-key me-1"></i>Ajukan Akun ke IT</button>
      @endif
      @if($canRehire)
        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#rehireModal"><i class="bx bx-revision me-1"></i>Aktifkan Kembali</button>
      @endif
      @if($canReactivate)
        <form method="POST" action="{{ route('erp.hr.employees.reactivate-account', $e) }}" class="d-inline"
              onsubmit="return confirm('Ajukan ke IT agar akun {{ $e->user?->username }} diaktifkan kembali?')">
          @csrf
          <button type="submit" class="btn btn-sm btn-success"><i class="bx bx-key me-1"></i>Ajukan Aktifkan Akun</button>
        </form>
      @endif
      @if($canExit)
        <button type="button" class="btn btn-sm btn-label-danger" data-bs-toggle="modal" data-bs-target="#exitModal"><i class="bx bx-log-out me-1"></i>Resign / Keluar</button>
      @endif
      @if($canDelete)
        <form method="POST" action="{{ route('erp.hr.employees.destroy', $e) }}" class="d-inline"
              onsubmit="return confirm('Hapus data karyawan {{ addslashes($e->name) }}? Hanya untuk data yang salah input.')">
          @csrf @method('DELETE')
          <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bx bx-trash me-1"></i>Hapus</button>
        </form>
      @endif
      @if($canEdit)
        <a href="{{ route('erp.hr.employees.edit', $e) }}" class="btn btn-sm btn-primary"><i class="bx bx-edit me-1"></i>Edit Data</a>
      @endif
      @if(auth()->user()->hasPermission('employees.view'))
        <a href="{{ route('erp.hr.employees.index') }}" class="btn btn-sm btn-label-secondary"><i class="bx bx-arrow-back me-1"></i>Kembali</a>
      @endif
    </div>
  </div>

  {{-- Profile header + tabs --}}
  <div class="card hr-hero shadow-sm mb-4">
    <div class="hr-hero-banner"></div>
    <div class="hr-hero-body d-flex flex-wrap align-items-start gap-3">
      @if($e->photoUrl())
        <img src="{{ $e->photoUrl() }}" alt="{{ $e->name }}" class="hr-avatar" style="object-fit:cover;padding:0">
      @else
        <div class="hr-avatar">{{ strtoupper(mb_substr($e->name, 0, 1)) }}</div>
      @endif
      <div class="flex-grow-1">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
          <h4 class="fw-bold mb-0">{{ $e->name }}</h4>
          <span class="badge bg-label-{{ $e->status === 'active' ? 'success' : 'danger' }} rounded-pill">{{ $e->statusLabel() }}</span>
          <span class="badge bg-label-primary rounded-pill">{{ ucfirst($e->employment_status ?? '-') }}</span>
        </div>
        <div class="hr-meta">
          <span><i class="bx bx-id-card"></i>{{ $e->nik ?? '-' }}</span>
          <span><i class="bx bx-briefcase"></i>{{ $e->position ?: 'Staff' }}</span>
          <span><i class="bx bx-buildings"></i>{{ $e->department ?: 'Departemen belum diisi' }}</span>
          @if($e->project)<span><i class="bx bx-building-house"></i>{{ $e->project->letterheadName() }}</span>@endif
        </div>
      </div>
    </div>
    <div class="hr-tabs px-3">
      <ul class="nav nav-tabs border-0" role="tablist">
        @foreach($tabList as [$key, $label, $icon, $color, $count])
          <li class="nav-item" role="presentation">
            <button class="nav-link {{ $loop->first ? 'active' : '' }}" id="tab-{{ $key }}-btn" data-bs-toggle="tab" data-bs-target="#tab-{{ $key }}" data-hash="{{ $key }}" type="button" role="tab">
              <i class="bx {{ $icon }} me-1"></i>{{ $label }}
              @if($count !== null)<span class="badge rounded-pill bg-label-{{ $color }} ms-1">{{ $count }}</span>@endif
              @if($key === 'leave')<span class="badge rounded-pill bg-label-secondary ms-1">Soon</span>@endif
            </button>
          </li>
        @endforeach
      </ul>
    </div>
  </div>

  <div class="tab-content p-0 bg-transparent shadow-none">

    {{-- ===== Ringkasan ===== --}}
    <div class="tab-pane fade show active" id="tab-summary" role="tabpanel">
      <div class="row g-4">
        <div class="col-xl-4 col-lg-5">
          <div class="card shadow-sm border-0 h-100">
            <div class="card-header pb-2">
              <h6 class="hr-section-title"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-primary"><i class="bx bx-user"></i></span></span>Informasi Karyawan</h6>
            </div>
            <div class="card-body pt-0">
              <ul class="hr-info-list">
                @foreach($info as [$icon, $color, $label, $value])
                  <li>
                    <span class="hr-info-icon bg-label-{{ $color }}"><i class="bx {{ $icon }}"></i></span>
                    <div class="min-w-0"><div class="hr-info-label">{{ $label }}</div><div class="hr-info-value">{{ $value }}</div></div>
                  </li>
                @endforeach
              </ul>
              @if($sensitive)
                <h6 class="hr-section-title mt-4"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-danger"><i class="bx bx-lock-alt"></i></span></span>Data Pribadi & Sensitif</h6>
                <ul class="hr-info-list" id="employee-private-data">
                  @foreach($private as [$label, $value])
                    <li><div class="min-w-0"><div class="hr-info-label">{{ $label }}</div><div class="hr-info-value">{{ $value }}</div></div></li>
                  @endforeach
                </ul>
              @endif
              @if($sensitive)
                @php $canManageDocs = \App\Http\Controllers\Erp\EmployeeDocumentController::canManage(auth()->user()); @endphp
                <h6 class="hr-section-title mt-4" id="documents"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-warning"><i class="bx bx-folder"></i></span></span>Dokumen Karyawan</h6>
                <ul class="hr-info-list" id="employee-documents">
                  @forelse($e->documents as $doc)
                    <li class="d-flex align-items-center gap-2">
                      <div class="min-w-0 flex-grow-1">
                        <div class="hr-info-label">{{ $doc->typeLabel() }} · {{ $doc->created_at->format('d M Y') }}</div>
                        <div class="hr-info-value text-truncate"><a href="{{ route('erp.hr.employees.documents.show', [$e, $doc]) }}" target="_blank">{{ $doc->original_name }}</a></div>
                        @if($doc->notes)<div class="small text-muted">{{ $doc->notes }}</div>@endif
                      </div>
                      @if($canManageDocs)
                        <form method="POST" action="{{ route('erp.hr.employees.documents.destroy', [$e, $doc]) }}" onsubmit="return confirm('Hapus dokumen ini?')">
                          @csrf @method('DELETE')
                          <button type="submit" class="btn btn-sm btn-icon btn-label-danger" title="Hapus"><i class="bx bx-trash"></i></button>
                        </form>
                      @endif
                    </li>
                  @empty
                    <li class="text-muted small">Belum ada dokumen.</li>
                  @endforelse
                </ul>
                @if($canManageDocs)
                  <form method="POST" action="{{ route('erp.hr.employees.documents.store', $e) }}" enctype="multipart/form-data" class="border rounded p-2 mt-2">
                    @csrf
                    <div class="row g-2">
                      <div class="col-5">
                        <select name="type" class="form-select form-select-sm" required>
                          @foreach(\App\Models\EmployeeDocument::TYPES as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                          @endforeach
                        </select>
                      </div>
                      <div class="col-7"><input type="text" name="notes" class="form-control form-control-sm" placeholder="Keterangan (opsional)" maxlength="255"></div>
                      <div class="col-12"><input type="file" name="file" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.webp" required></div>
                      <div class="col-12 d-flex justify-content-between align-items-center">
                        <small class="text-muted">PDF atau gambar, maks 5 MB</small>
                        <button type="submit" class="btn btn-sm btn-primary"><i class="bx bx-upload me-1"></i>Unggah</button>
                      </div>
                    </div>
                  </form>
                  @error('file')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
                @endif
              @endif
              @if($e->employmentPeriods->isNotEmpty())
                <h6 class="hr-section-title mt-4"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-secondary"><i class="bx bx-history"></i></span></span>Riwayat Masa Kerja</h6>
                <ul class="hr-info-list" id="employee-periods">
                  @foreach($e->employmentPeriods as $period)
                    <li>
                      <div class="min-w-0">
                        <div class="hr-info-label">{{ $period->join_date?->format('d M Y') ?? '?' }} – {{ $period->exit_date?->format('d M Y') ?? '?' }}</div>
                        <div class="hr-info-value">{{ $period->position ?? '-' }} · {{ $period->department ?? '-' }}</div>
                        <div class="small text-muted">{{ \App\Models\Employee::STATUS_LABELS[$period->exit_status] ?? $period->exit_status }}{{ $period->exit_reason ? ' · '.$period->exit_reason : '' }}</div>
                      </div>
                    </li>
                  @endforeach
                </ul>
              @endif
              @if($accountRequests->isNotEmpty())
                <h6 class="hr-section-title mt-4"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-success"><i class="bx bx-key"></i></span></span>Pengajuan Akun ke IT</h6>
                <ul class="hr-info-list" id="employee-account-requests">
                  @foreach($accountRequests as $ar)
                    <li>
                      <div class="min-w-0">
                        <div class="hr-info-label">{{ \App\Models\AccountRequest::TYPE_LABELS[$ar->type] ?? $ar->type }} · {{ $ar->created_at->format('d M Y H:i') }} · oleh {{ $ar->requester?->name ?? '-' }}</div>
                        <div class="hr-info-value">
                          <span class="badge bg-label-{{ \App\Models\AccountRequest::STATUS_COLORS[$ar->status] ?? 'secondary' }}">{{ \App\Models\AccountRequest::STATUS_LABELS[$ar->status] ?? $ar->status }}</span>
                          @if($ar->processor)<small class="text-muted ms-1">{{ $ar->processor->name }}, {{ $ar->processed_at?->format('d M Y') }}</small>@endif
                        </div>
                        @if($ar->notes)<div class="small text-muted">Catatan: {{ $ar->notes }}</div>@endif
                        @if($ar->reject_reason)<div class="small text-danger">Alasan ditolak: {{ $ar->reject_reason }}</div>@endif
                      </div>
                    </li>
                  @endforeach
                </ul>
              @endif
            </div>
          </div>
        </div>

        <div class="col-xl-8 col-lg-7">
          <div class="row g-3 mb-4">
            @foreach($cards as [$icon, $color, $label, $value, $note])
              <div class="col-sm-6 col-xxl-3">
                <div class="card hr-stat card-border-shadow-{{ $color }} shadow-sm">
                  <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-2">
                      <div class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-{{ $color }}"><i class="bx {{ $icon }}"></i></span></div>
                      <span class="hr-stat-label">{{ $label }}</span>
                    </div>
                    <p class="hr-stat-value text-{{ $color === 'secondary' ? 'muted' : $color }}" style="font-size:1.1rem">{{ $value }}</p>
                    <small class="text-muted">{{ $note }}</small>
                  </div>
                </div>
              </div>
            @endforeach
          </div>

          <div class="card shadow-sm border-0">
            <div class="card-header pb-2">
              <h6 class="hr-section-title"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-info"><i class="bx bx-pulse"></i></span></span>Aktivitas Terbaru</h6>
            </div>
            <div class="card-body pt-2">
              @forelse($activity as [$kind, $date, $code, $desc, $amount, $status, $url])
                @php [$kindLabel, $kindIcon, $kindColor] = $kinds[$kind]; @endphp
                <a href="{{ $url }}" class="hr-activity d-flex align-items-center gap-3 text-reset">
                  <div class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded-circle bg-label-{{ $kindColor }}"><i class="bx {{ $kindIcon }}"></i></span></div>
                  <div class="flex-grow-1 min-w-0">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                      <span class="hr-code text-{{ $kindColor }}">{{ $code }}</span>
                      <small class="text-muted">{{ $kindLabel }}</small>
                    </div>
                    <div class="small text-truncate text-body">{{ $desc ?: '-' }}</div>
                  </div>
                  <div class="text-end flex-shrink-0">
                    <div class="small fw-semibold">{{ $money($amount) }}</div>
                    <span class="badge bg-label-{{ $badge($status) }}" style="font-size:.66rem">{{ $status }}</span>
                  </div>
                  <small class="text-muted flex-shrink-0 d-none d-md-block" style="width:72px;text-align:right">{{ $date?->format('d M y') }}</small>
                </a>
              @empty
                <div class="text-center text-muted py-4"><i class="bx bx-ghost fs-2 d-block mb-1"></i>Belum ada aktivitas</div>
              @endforelse
            </div>
          </div>
        </div>
      </div>
    </div>

    {{-- ===== Request Form ===== --}}
    @if($tabs['rf'])
      <div class="tab-pane fade" id="tab-rf" role="tabpanel">
        <div class="card shadow-sm border-0">
          <div class="card-header">
            <h6 class="hr-section-title"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-info"><i class="bx bx-file"></i></span></span>Request Form</h6>
            <small class="text-muted">RF yang dibuat oleh {{ $e->name }}</small>
          </div>
          @if(! $e->user_id)
            @include('erp.hr.partials.empty', ['icon' => 'bx-key', 'title' => 'Belum punya akun login', 'text' => 'RF hanya bisa dibuat lewat akun login.'])
          @elseif($requestForms->isEmpty())
            @include('erp.hr.partials.empty', ['icon' => 'bx-file', 'title' => 'Belum ada Request Form', 'text' => 'No records to display'])
          @else
            <div class="table-responsive">
              <table class="table table-hover hr-table mb-0">
                <thead class="table-light"><tr><th>RF No</th><th>Tanggal</th><th>Tipe</th><th>Keterangan</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                <tbody>
                  @foreach($requestForms as $rf)
                    <tr>
                      <td class="text-nowrap"><a class="hr-code" href="{{ route('erp.request-form.show', $rf) }}">{{ $rf->rf_no }}</a></td>
                      <td class="text-nowrap">{{ $rf->rf_date?->format('d M Y') ?? '-' }}</td>
                      <td class="text-nowrap"><span class="badge bg-label-{{ $rf->record_type === 'project' ? 'primary' : 'info' }}">{{ $rf->record_type_label }}</span>
                        @if($rf->project_code || $rf->department_name)<div class="small text-muted mt-1">{{ $rf->project_code ?: $rf->department_name }}</div>@endif</td>
                      <td><div class="hr-clamp small" title="{{ $rf->remark }}">{{ $rf->remark ?: '-' }}</div></td>
                      <td class="text-end text-nowrap fw-semibold">{{ $money($rf->total_amount) }}</td>
                      <td><span class="badge bg-label-{{ $badge($rf->status) }}">{{ $rf->status }}</span></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </div>
    @endif

    {{-- ===== Kasbon Project: advance requests with their declarations underneath ===== --}}
    @if($tabs['kasbon'])
      <div class="tab-pane fade" id="tab-kasbon" role="tabpanel">
        <div class="card shadow-sm border-0">
          <div class="card-header">
            <h6 class="hr-section-title"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-warning"><i class="bx bx-wallet"></i></span></span>Kasbon Project</h6>
            <small class="text-muted">Advance Request &amp; Expense Declaration yang diajukan oleh {{ $e->name }}</small>
          </div>
          @if(! $e->user_id)
            @include('erp.hr.partials.empty', ['icon' => 'bx-key', 'title' => 'Belum punya akun login', 'text' => 'Kasbon project hanya bisa diajukan lewat akun login.'])
          @elseif($kasbons->isEmpty() && $standaloneDeclarations->isEmpty())
            @include('erp.hr.partials.empty', ['icon' => 'bx-wallet', 'title' => 'Belum ada kasbon project', 'text' => 'No records to display'])
          @else
            <div class="table-responsive">
              <table class="table table-hover hr-table mb-0">
                <thead class="table-light"><tr><th>Kode</th><th>Tanggal</th><th>Keterangan</th><th class="text-end">Nominal</th><th>Status</th></tr></thead>
                <tbody>
                  @foreach($kasbons as $k)
                    <tr>
                      <td class="text-nowrap">
                        <div class="d-flex align-items-center gap-2">
                          <div class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-warning"><i class="bx bx-wallet"></i></span></div>
                          <div><a class="hr-code" href="{{ route('erp.advance-requests.show', $k) }}">{{ $k->code }}</a><div class="small text-muted">Advance Request</div></div>
                        </div>
                      </td>
                      <td class="text-nowrap">{{ $k->advance_request_date?->format('d M Y') ?? '-' }}</td>
                      <td><div class="hr-clamp small" title="{{ $k->description }}">{{ $k->description ?: '-' }}</div></td>
                      <td class="text-end text-nowrap">
                        <div class="fw-semibold">{{ $money($k->total_amount_advance) }}</div>
                        {{-- the declarations themselves are listed on the advance request's page --}}
                        <div class="small text-muted">{{ $k->expenseDeclarations->count() ? $k->expenseDeclarations->count().' deklarasi' : 'Belum ada deklarasi' }}</div>
                      </td>
                      <td class="text-nowrap"><span class="badge bg-label-{{ $badge($k->status) }}">{{ $k->status }}</span>
                        @if($k->payment_status)<div class="mt-1"><span class="badge rounded-pill bg-label-{{ $badge($k->payment_status) }}" style="font-size:.66rem">{{ $k->payment_status }}</span>
                          @if($k->settled_at)<span class="badge rounded-pill bg-label-dark" style="font-size:.66rem">Closed</span>@endif</div>@endif</td>
                    </tr>
                  @endforeach
                  @foreach($standaloneDeclarations as $d)
                    <tr>
                      <td class="text-nowrap">
                        <div class="d-flex align-items-center gap-2">
                          <div class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-primary"><i class="bx bx-receipt"></i></span></div>
                          <div><a class="hr-code" href="{{ route('erp.expense-declarations.show', $d) }}">{{ $d->code }}</a><div class="small text-muted">Expense Declaration · tanpa kasbon</div></div>
                        </div>
                      </td>
                      <td class="text-nowrap">{{ $d->request_date?->format('d M Y') ?? '-' }}</td>
                      <td><div class="hr-clamp small" title="{{ $d->description }}">{{ $d->description ?: '-' }}</div></td>
                      <td class="text-end text-nowrap fw-semibold">{{ $money($d->amount_declaration) }}</td>
                      <td><span class="badge bg-label-{{ $badge($d->status) }}">{{ $d->status }}</span></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </div>
      </div>
    @endif

    {{-- ===== ADVEXNPJ ===== --}}
    @if($tabs['advexnpj'])
      <div class="tab-pane fade" id="tab-advexnpj" role="tabpanel">
        <div class="card shadow-sm border-0" id="advexnpj">
          <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
              <h6 class="hr-section-title"><span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-success"><i class="bx bx-money"></i></span></span>Advance-Expense Declaration Non Project</h6>
              <small class="text-muted">Pinjaman, tunjangan, klaim &amp; pengeluaran lain untuk karyawan ini</small>
            </div>
            @if($canEdit)
              <a href="{{ route('erp.hr.employee-advances.create', ['employee_id' => $e->id]) }}" class="btn btn-primary btn-sm"><i class="bx bx-plus me-1"></i>Buat Baru</a>
            @endif
          </div>
          @if($advances->isEmpty())
            @include('erp.hr.partials.empty', ['icon' => 'bx-receipt', 'title' => 'Belum ada record', 'text' => 'No records to display'])
          @else
            <div class="table-responsive">
              <table class="table table-hover hr-table mb-0">
                <thead class="table-light">
                  <tr><th>ID &amp; Jenis</th><th>Keterangan</th><th class="text-end">Advance / Deklarasi</th><th>Status</th>@if($canEdit)<th class="text-end"></th>@endif</tr>
                </thead>
                <tbody>
                  @foreach($advances as $a)
                    @php [$typeColor, $typeIcon] = $a->typeStyle(); @endphp
                    <tr>
                      <td class="text-nowrap">
                        <div class="d-flex align-items-center gap-2">
                          <div class="avatar avatar-sm flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $typeColor }}"><i class="bx {{ $typeIcon }}"></i></span></div>
                          <div><a class="hr-code" href="{{ route('erp.hr.employee-advances.show', $a) }}">{{ $a->code }}</a><div class="small text-muted">{{ $a->expense_type ?: 'Tanpa jenis' }}</div></div>
                        </div>
                      </td>
                      <td>
                        <div class="hr-clamp small" title="{{ $a->description }}">{{ $a->description ?: '-' }}</div>
                        @if($a->advance_request_date)<div class="small text-muted mt-1"><i class="bx bx-calendar me-1"></i>{{ $a->advance_request_date->format('d M Y') }}</div>@endif
                      </td>
                      <td class="text-end text-nowrap">
                        <div class="fw-semibold">{{ $money($a->advance_amount) }}</div>
                        @if($a->declaration_amount !== null)
                          <div class="small text-success fw-semibold"><i class="bx bx-check-circle me-1"></i>{{ $money($a->declaration_amount) }}</div>
                        @else
                          <div class="small text-muted">Belum dideklarasikan</div>
                        @endif
                      </td>
                      <td class="text-nowrap">
                        <span class="badge bg-label-{{ $a->statusColor() }}">{{ $a->status }}</span>
                        @if($a->payment_status)<div class="mt-1"><span class="badge bg-label-{{ $a->paymentColor() }} rounded-pill" style="font-size:.68rem">{{ $a->payment_status }}</span></div>@endif
                      </td>
                      @if($canEdit)
                        <td class="text-end text-nowrap">
                          <a href="{{ route('erp.hr.employee-advances.edit', $a) }}" class="btn btn-icon btn-sm btn-label-primary" title="Edit"><i class="bx bx-edit-alt"></i></a>
                          <form method="POST" action="{{ route('erp.hr.employee-advances.destroy', $a) }}" class="d-inline" onsubmit="return confirm('Hapus {{ $a->code }}?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-icon btn-sm btn-label-danger" title="Del"><i class="bx bx-trash"></i></button>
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
      </div>
    @endif

    {{-- ===== Cuti (coming soon) ===== --}}
    <div class="tab-pane fade" id="tab-leave" role="tabpanel">
      <div class="card shadow-sm border-0">
        <div class="card-body text-center py-5">
          <div class="avatar avatar-xl mx-auto mb-3"><span class="avatar-initial rounded-circle bg-label-secondary"><i class="bx bx-calendar-event fs-2"></i></span></div>
          <h5 class="mb-1">Leave Request segera hadir</h5>
          <p class="text-muted mb-0">Pengajuan cuti, sisa cuti, dan riwayatnya akan tampil di tab ini.</p>
        </div>
      </div>
    </div>
  </div>
</div>

@if($canRehire)
<div class="modal fade" id="rehireModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="{{ route('erp.hr.employees.rehire', $e) }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title"><i class="bx bx-revision me-1 text-success"></i>Aktifkan Kembali</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted">Data lama {{ $e->name }} (NIK, dokumen, riwayat) dipakai lagi. Masa kerja sebelumnya ({{ $e->join_date?->format('d M Y') ?? '?' }} – {{ $e->exit_date?->format('d M Y') ?? '?' }}) disimpan di Riwayat Masa Kerja.</p>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label">Mulai kerja lagi <span class="text-danger">*</span></label>
            <input type="date" name="join_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
          </div>
          <div class="col-6">
            <label class="form-label">Status kepegawaian <span class="text-danger">*</span></label>
            <select name="employment_status" class="form-select" required>
              @foreach(['permanent' => 'Tetap', 'contract' => 'Kontrak', 'probation' => 'Probation', 'internship' => 'Magang', 'freelance' => 'Freelance'] as $key => $label)
                <option value="{{ $key }}" @selected($e->employment_status === $key)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-6">
            <label class="form-label">Departemen <span class="text-danger">*</span></label>
            <select name="department" class="form-select" required>
              <option value="">- Pilih -</option>
              @foreach($departments as $d)
                <option value="{{ $d }}" @selected($e->department === $d)>{{ $d }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-6">
            <label class="form-label">Jabatan <span class="text-danger">*</span></label>
            <input type="text" name="position" class="form-control" value="{{ $e->position }}" maxlength="100" required>
          </div>
          <div class="col-6">
            <label class="form-label">Akhir kontrak</label>
            <input type="date" name="end_contract_date" class="form-control">
          </div>
        </div>
        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" name="request_account" value="1" id="rehire_request_account">
          <label class="form-check-label fw-semibold" for="rehire_request_account">
            {{ $e->user ? 'Ajukan ke IT agar akun lama ('.$e->user->username.') diaktifkan kembali' : 'Ajukan akun login & email perusahaan ke IT' }}
          </label>
        </div>
        <textarea name="account_notes" class="form-control mt-2" rows="2" maxlength="2000" placeholder="Catatan untuk IT (opsional)"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success">Aktifkan Kembali</button>
      </div>
    </form>
  </div>
</div>
@endif

@if($canExit)
<div class="modal fade" id="exitModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="{{ route('erp.hr.employees.exit', $e) }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title"><i class="bx bx-log-out me-1 text-danger"></i>Resign / Keluar</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        @if($e->user && $e->user->status === 'active')
          <div class="alert alert-warning small py-2">{{ $e->name }} punya akun login <strong>{{ $e->user->username }}</strong>. Pengajuan nonaktif dikirim ke IT; status karyawan berubah setelah IT menonaktifkan akunnya.</div>
        @else
          <div class="alert alert-info small py-2">Karyawan ini tidak punya akun login aktif, jadi statusnya langsung berubah.</div>
        @endif
        <div class="mb-3">
          <label class="form-label">Jenis <span class="text-danger">*</span></label>
          <select name="exit_status" class="form-select" required>
            <option value="resigned">Resign (mengundurkan diri)</option>
            <option value="terminated">Diberhentikan</option>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">Tanggal terakhir kerja <span class="text-danger">*</span></label>
          <input type="date" name="exit_date" class="form-control" value="{{ now()->format('Y-m-d') }}" required>
        </div>
        <label class="form-label">Alasan / catatan</label>
        <textarea name="exit_reason" class="form-control" rows="2" maxlength="2000"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger">{{ $e->user && $e->user->status === 'active' ? 'Kirim ke IT' : 'Simpan' }}</button>
      </div>
    </form>
  </div>
</div>
@endif

@if($canRequestAccount)
<div class="modal fade" id="accountRequestModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="{{ route('erp.hr.employees.account-request', $e) }}" class="modal-content">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title"><i class="bx bx-key me-1 text-success"></i>Ajukan Akun ke IT</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2">IT akan membuatkan akun login dan email perusahaan untuk <strong>{{ $e->name }}</strong>, lalu akunnya tersambung otomatis ke data karyawan ini.</p>
        <label class="form-label">Catatan untuk IT</label>
        <label class="form-label d-block">Butuh akses ke perusahaan</label>
        @foreach($companies as $c)
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="checkbox" name="projects[]" value="{{ $c->id }}" id="req_proj{{ $c->id }}" @checked($c->id === $e->project_id)>
            <label class="form-check-label" for="req_proj{{ $c->id }}">{{ $c->name }}</label>
          </div>
        @endforeach
        <div class="form-text mb-2">Perusahaan kontraknya selalu ikut.</div>
        <label class="form-label">Catatan untuk IT</label>
        <textarea name="notes" class="form-control" rows="3" maxlength="2000" placeholder="Misal: butuh akses RF & kasbon"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success">Kirim ke IT</button>
      </div>
    </form>
  </div>
</div>
@endif

@push('scripts')
<script>
  // Keep the open tab in the address (#rf, #kasbon, ...) so refresh and Back return to it.
  (function () {
    const buttons = document.querySelectorAll('[data-hash]');
    const open = (hash) => {
      const btn = document.querySelector('[data-hash="' + hash + '"]');
      if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
    };
    buttons.forEach((btn) => btn.addEventListener('shown.bs.tab', () => history.replaceState(null, '', '#' + btn.dataset.hash)));
    if (location.hash) open(location.hash.slice(1));
  })();
</script>
@endpush
@endsection

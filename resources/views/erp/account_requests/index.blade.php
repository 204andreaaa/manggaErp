@extends('layouts.home')

@section('title', 'Pengajuan Akun')

@use('App\Models\AccountRequest')
@php
  $tabs = ['pending' => 'Menunggu', 'done' => 'Selesai', 'rejected' => 'Ditolak', 'all' => 'Semua'];
@endphp

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
      <h4 class="fw-bold mb-1"><i class="bx bx-key text-primary me-2"></i>Pengajuan Akun</h4>
      <small class="text-muted">Pengajuan akun login & email perusahaan dari HRD. Buat dulu email-nya di layanan email kantor, lalu proses di sini.</small>
    </div>
  </div>

  @include('erp.partials.all_companies_note', ['what' => 'Akun login yang dibuat dari pengajuan'])

  @if(session('success'))
    <div class="alert alert-success alert-dismissible border-0 shadow-sm" role="alert">
      <i class="bx bx-check-circle me-1"></i>{{ session('success') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  @endif

  <ul class="nav nav-pills mb-3">
    @foreach($tabs as $key => $label)
      <li class="nav-item">
        <a class="nav-link {{ $status === $key ? 'active' : '' }}" href="{{ route('erp.account-requests.index', ['status' => $key]) }}">
          {{ $label }}
          @if($key !== 'all' && ($counts[$key] ?? 0) > 0)<span class="badge rounded-pill bg-label-{{ AccountRequest::STATUS_COLORS[$key] }} ms-1">{{ $counts[$key] }}</span>@endif
        </a>
      </li>
    @endforeach
  </ul>

  <div class="card shadow-sm border-0">
    <div class="table-responsive text-nowrap">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Tanggal</th>
            <th>Jenis</th>
            <th>Karyawan</th>
            <th>Perusahaan</th>
            <th>Departemen & Jabatan</th>
            <th>Diajukan oleh</th>
            <th>Status</th>
            <th class="text-end"></th>
          </tr>
        </thead>
        <tbody>
          @forelse($requests as $r)
            <tr>
              <td><small>{{ $r->created_at->format('d M Y H:i') }}</small></td>
              <td><span class="badge bg-label-{{ ['deactivate' => 'danger', 'reactivate' => 'success'][$r->type] ?? 'primary' }}">{{ AccountRequest::TYPE_LABELS[$r->type] ?? $r->type }}</span></td>
              <td>
                <div class="fw-semibold">{{ $r->employee?->name ?? '-' }}</div>
                <small class="text-muted">{{ $r->employee?->nik }}</small>
              </td>
              <td><small>{{ $r->employee?->project?->letterheadName() ?? '-' }}</small></td>
              <td>
                <div>{{ $r->employee?->position ?? '-' }}</div>
                <small class="text-muted">{{ $r->employee?->department ?? '-' }}</small>
              </td>
              <td><small>{{ $r->requester?->name ?? '-' }}</small></td>
              <td>
                <span class="badge bg-label-{{ AccountRequest::STATUS_COLORS[$r->status] ?? 'secondary' }}">{{ AccountRequest::STATUS_LABELS[$r->status] ?? $r->status }}</span>
                @if($r->user)<div><small class="text-muted">Akun: {{ $r->user->username }}</small></div>@endif
              </td>
              <td class="text-end">
                <a href="{{ route('erp.account-requests.show', $r) }}" class="btn btn-sm {{ $r->isPending() ? 'btn-primary' : 'btn-label-secondary' }}">
                  {{ $r->isPending() ? 'Proses' : 'Lihat' }}
                </a>
              </td>
            </tr>
          @empty
            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada pengajuan</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
</div>
@endsection

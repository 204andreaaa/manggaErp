@extends('layouts.home')

@section('title', 'Log Aktivitas')

@use('App\Models\ActivityLog')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
      <h4 class="fw-bold mb-1"><i class="bx bx-history text-primary me-2"></i>Log Aktivitas</h4>
      <small class="text-muted">Semua perubahan data (dibuat / diubah / dihapus) dan login di semua perusahaan. Hanya superadmin; tidak bisa diubah atau dihapus dari aplikasi.</small>
    </div>
  </div>

  <form method="GET" action="{{ route('erp.activity-logs.index') }}" class="card shadow-sm border-0 mb-3" id="activity-filters">
    <div class="card-body py-3">
      <div class="row g-2 align-items-end">
        <div class="col-md-3">
          <label class="form-label small mb-1">Cari</label>
          <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control" placeholder="Nomor / nama data, user, ID">
        </div>
        <div class="col-md-2">
          <label class="form-label small mb-1">User</label>
          <select name="user_id" class="form-select">
            <option value="">Semua</option>
            @foreach($users as $u)
              <option value="{{ $u->id }}" @selected((string) $filters['user_id'] === (string) $u->id)>{{ $u->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small mb-1">Perusahaan</label>
          <select name="project_id" class="form-select">
            <option value="">Semua</option>
            @foreach($companies as $c)
              <option value="{{ $c->id }}" @selected((string) $filters['project_id'] === (string) $c->id)>{{ $c->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small mb-1">Data</label>
          <select name="entity_type" class="form-select">
            <option value="">Semua</option>
            @foreach($entityTypes as $type)
              <option value="{{ $type }}" @selected($filters['entity_type'] === $type)>{{ \Illuminate\Support\Str::headline($type) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small mb-1">Aksi</label>
          <select name="action" class="form-select">
            <option value="">Semua</option>
            @foreach(ActivityLog::ACTION_LABELS as $key => $label)
              <option value="{{ $key }}" @selected($filters['action'] === $key)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label small mb-1">Dari tanggal</label>
          <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control">
        </div>
        <div class="col-md-2">
          <label class="form-label small mb-1">Sampai tanggal</label>
          <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control">
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="btn btn-primary flex-grow-1"><i class="bx bx-search me-1"></i>Cari</button>
          <a href="{{ route('erp.activity-logs.index') }}" class="btn btn-label-secondary" title="Reset"><i class="bx bx-reset"></i></a>
        </div>
      </div>
    </div>
  </form>

  <div class="card shadow-sm border-0">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h6 class="mb-0 fw-bold">{{ number_format($logs->total(), 0, ',', '.') }} catatan</h6>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th style="width:140px">Waktu</th>
            <th>User</th>
            <th>Perusahaan</th>
            <th>Aksi</th>
            <th>Data</th>
            <th>Perubahan</th>
          </tr>
        </thead>
        <tbody>
          @forelse($logs as $log)
            <tr>
              <td><small>{{ $log->created_at->format('d M Y') }}<br><span class="text-muted">{{ $log->created_at->format('H:i:s') }}</span></small></td>
              <td>
                <div class="fw-semibold">{{ $log->user_name ?? 'Sistem' }}</div>
                @if($log->ip_address)<small class="text-muted">{{ $log->ip_address }}</small>@endif
              </td>
              <td><small>{{ $log->project_name ?? '-' }}</small></td>
              <td><span class="badge bg-label-{{ ActivityLog::ACTION_COLORS[$log->action] ?? 'secondary' }}">{{ $log->actionLabel() }}</span></td>
              <td>
                <div>{{ \Illuminate\Support\Str::headline($log->entity_type) }}</div>
                <small class="text-muted">{{ $log->entity_label ?? '' }}{{ $log->entity_id ? ' #'.$log->entity_id : '' }}</small>
                @if($log->description)<div class="small">{{ $log->description }}</div>@endif
              </td>
              <td style="min-width:280px">
                @if($log->changes)
                  <details>
                    <summary class="small text-primary" style="cursor:pointer">{{ count($log->changes) }} field</summary>
                    <table class="table table-sm table-borderless small mb-0 mt-1">
                      @foreach($log->changes as $field => $change)
                        <tr>
                          <td class="text-muted pe-2" style="white-space:nowrap">{{ $field === 'list' ? 'Daftar' : $field }}</td>
                          <td style="word-break:break-word">
                            @if(array_key_exists('old', $change))<span class="text-danger text-decoration-line-through">{{ $change['old'] ?? '(kosong)' }}</span>@endif
                            @if(array_key_exists('old', $change) && array_key_exists('new', $change)) &rarr; @endif
                            @if(array_key_exists('new', $change))<span class="text-success">{{ $change['new'] ?? '(kosong)' }}</span>@endif
                          </td>
                        </tr>
                      @endforeach
                    </table>
                  </details>
                @else
                  <small class="text-muted">-</small>
                @endif
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada catatan</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    @if($logs->hasPages())
      <div class="card-footer">{{ $logs->links() }}</div>
    @endif
  </div>
</div>
@endsection

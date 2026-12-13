@extends('layouts.home')

@section('title', $rf->rf_no)

@section('content')
<style>
  .rf-nav-tabs .nav-link {
    color: #64748b;
    border: none;
    border-bottom: 3px solid transparent;
    border-radius: 0;
    transition: all 0.2s ease;
  }
  .rf-nav-tabs .nav-link:hover {
    color: #4f46e5;
    background: #f8fafc;
  }
  .rf-nav-tabs .nav-link.active {
    color: #4f46e5 !important;
    background: #ffffff !important;
    border-bottom-color: #4f46e5 !important;
    font-weight: 700 !important;
  }
  .expense-box {
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px;
    background-color: #f8fafc;
  }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
  @if(session('success'))
    <div class="alert alert-success alert-dismissible shadow-sm mb-4" role="alert">
      <i class="bx bx-check-circle me-1"></i> {{ session('success') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  @endif

  @if(session('error'))
    <div class="alert alert-danger alert-dismissible shadow-sm mb-4" role="alert">
      <i class="bx bx-error-circle me-1"></i> {{ session('error') }}
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  @endif

  @php $deptBudgetWarning = \App\Services\DepartmentBudget::warningFor($rf); @endphp
  @if($deptBudgetWarning)
    <div class="alert alert-warning shadow-sm mb-4" role="alert">
      <i class="bx bx-error me-1"></i><b>Anggaran Departemen:</b> {{ \App\Services\DepartmentBudget::message($deptBudgetWarning) }}
    </div>
  @endif

  @php $openRevision = $rf->openRevision(); @endphp
  @if($openRevision)
    <div class="alert alert-warning shadow-sm mb-4" role="alert" id="rfRevisionNotice">
      <i class="bx bx-revision me-1"></i><b>Revisi {{ $openRevision->revision_no }}:</b>
      RF ini dibuka lagi oleh {{ $openRevision->openedBy?->name ?? '-' }} pada {{ $openRevision->created_at?->format('d/m/Y H:i') }}.
      Alasan: {{ $openRevision->reason }}.
      Riwayat approval sebelumnya tetap disimpan; setelah diedit, ajukan ulang untuk approval baru dari awal.
    </div>
  @endif

  {{-- Header & Actions --}}
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <div>
      <h4 class="mb-1 fw-bold text-dark"><i class="bx bx-file text-primary me-2"></i>Detail Request Form</h4>
      <div class="text-muted small">RF No: <span class="fw-bold text-primary">{{ $rf->rf_no }}</span> • Tipe: <span class="badge bg-label-primary fs-7">{{ $rf->record_type_label }}</span></div>
    </div>
    
    <div class="d-flex align-items-center gap-2">
      <a href="{{ route('erp.request-form.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="bx bx-arrow-back me-1"></i>Back to List
      </a>

      @if(auth()->user()->hasRole('superadmin') && !in_array($rf->status, ['Draft', 'Rejected'], true))
        <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#unlockRfModal">
          <i class="bx bx-lock-open-alt me-1"></i>Unlock Record
        </button>
      @endif

      @php $canManageRf = $rf->isManageableBy(auth()->user()); @endphp
      @if(in_array($rf->status, ['Draft', 'Rejected'], true) && $canManageRf)
        <a href="{{ route('erp.request-form.edit', $rf) }}" class="btn btn-sm btn-outline-primary">
          <i class="bx bx-edit me-1"></i>Edit RF
        </a>
      @endif

      @if(auth()->user()->hasPermission('request_forms.create'))
      <a href="{{ route('erp.request-form.clone', $rf) }}" class="btn btn-sm btn-outline-primary">
        <i class="bx bx-copy-alt me-1"></i>Clone
      </a>
      @endif

      @if($rf->status !== 'Approved' && $canManageRf)
        <form action="{{ route('erp.approvals.submit', $rf) }}" method="POST" class="d-inline">
          @csrf
          @php $rfOpenRevision = $rf->openRevision(); @endphp
          <button class="btn btn-sm btn-primary" {{ $rf->approvals->count() > 0 && $rf->status !== 'Rejected' && !($rf->status === 'Draft' && $rfOpenRevision) ? 'disabled' : '' }}>
            <i class="bx bx-paper-plane me-1"></i>{{ $rf->status === 'Rejected' || ($rf->status === 'Draft' && $rfOpenRevision) ? 'Ajukan Ulang' : 'Submit for Approval' }}
          </button>
        </form>
      @endif
      
      @php
        $authUser = auth()->user();
        // Satu RF hanya satu PR (PR kedua hanya untuk tambahan dari revisi RF yang sudah di-approve)
        $canCreatePr = $authUser->hasPermission('request_forms.create_pr') && $rf->needsPr();
        $isExtraPr = $canCreatePr && $rf->activePurchaseRequests()->exists();
        // Sama dengan syarat halaman Create PO: ada item di PR aktif yang belum masuk PO aktif (selain Cancelled)
        $canCreatePo = $rf->status === 'Approved'
          && $authUser->hasPermission('purchase_orders.create')
          && $rf->items()->whereHas('purchaseRequestItems', fn ($q) => $q->whereHas('purchaseRequest', fn ($pr) => $pr->active()))
               ->whereDoesntHave('purchaseOrderItems', fn ($q) => $q->whereHas('purchaseOrder', fn ($po) => $po->where('status', '!=', 'Cancelled')))->exists();
        // PR tidak bisa dihapus selama ada PO aktif
        $hasActivePo = $rf->purchaseOrders()->where('status', '!=', 'Cancelled')->exists();
      @endphp
      
      @if($canCreatePr)
        <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#createPrModal">
          <i class="bx bx-plus me-1"></i>Create PR
        </button>
      @endif

      @if($canCreatePo)
        <a href="{{ route('erp.purchase-orders.create', $rf) }}" class="btn btn-sm btn-success">
          <i class="bx bx-cart me-1"></i>Create PO
        </a>
      @endif

      @if(auth()->user()->hasRole('superadmin'))
        @if($deleteBlockReason = $rf->deleteBlockReason())
          <span class="d-inline-block" tabindex="0" data-bs-toggle="tooltip" title="{{ $deleteBlockReason }}">
            <button type="button" class="btn btn-sm btn-outline-danger" disabled>
              <i class="bx bx-trash me-1"></i>Hapus RF
            </button>
          </span>
        @else
          <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteRfModal">
            <i class="bx bx-trash me-1"></i>Hapus RF
          </button>
        @endif
      @endif
    </div>
  </div>

  {{-- Main Tabbed Container --}}
  <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
    
    {{-- Top Header Widget --}}
    <div class="card-header bg-primary bg-opacity-10 py-3 border-bottom">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
          <span class="text-uppercase fw-bold text-white opacity-75 small">Nomor RF</span>
          <h4 class="mb-0 fw-extrabold text-white">{{ $rf->rf_no }}</h4>
        </div>
        <div class="d-flex align-items-center gap-3">
          <div class="text-end">
            <span class="small d-block text-white opacity-75">Total RF Amount</span>
            <span class="fw-extrabold text-white fs-5">IDR {{ number_format($rf->total_amount, 0, ',', '.') }}</span>
          </div>
          <div>
            @if($rf->status === 'Approved')
              <span class="badge bg-success px-3 py-2 fs-7"><i class="bx bx-check-circle me-1"></i>Approved</span>
            @elseif($rf->status === 'Submitted')
              <span class="badge bg-warning px-3 py-2 fs-7"><i class="bx bx-time-five me-1"></i>Submitted</span>
            @elseif($rf->status === 'Rejected')
              <span class="badge bg-danger px-3 py-2 fs-7"><i class="bx bx-x-circle me-1"></i>Rejected</span>
            @else
              <span class="badge bg-secondary px-3 py-2 fs-7">{{ $rf->status }}</span>
            @endif
          </div>
        </div>
      </div>
    </div>

    {{-- Tab Navigation Bar --}}
    <div class="bg-white border-bottom">
      <ul class="nav nav-tabs nav-fill rf-nav-tabs border-0" id="rfTab" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active py-3" id="tab-general-btn" data-bs-toggle="tab" data-bs-target="#tab-general" type="button" role="tab">
            <i class="bx bx-detail me-2 fs-5"></i>1. General & Supplier
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-items-btn" data-bs-toggle="tab" data-bs-target="#tab-items" type="button" role="tab">
            <i class="bx bx-package me-2 fs-5"></i>2. Line Items (Produk) <span class="badge bg-primary rounded-pill ms-1">{{ $rf->items->count() }}</span>
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-notes-btn" data-bs-toggle="tab" data-bs-target="#tab-notes" type="button" role="tab">
            <i class="bx bx-paperclip me-2 fs-5"></i>3. Notes & Attachments <span class="badge bg-secondary rounded-pill ms-1">{{ $rf->notesAttachments->count() }}</span>
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-approval-btn" data-bs-toggle="tab" data-bs-target="#tab-approval" type="button" role="tab">
            <i class="bx bx-shield-check me-2 fs-5"></i>4. Approval & PR
          </button>
        </li>
      </ul>
    </div>

    {{-- Tab Content Panes --}}
    <div class="card-body p-4 tab-content" id="rfTabContent">
      
      {{-- ================= TAB 1: GENERAL & SUPPLIER ================= --}}
      <div class="tab-pane fade show active" id="tab-general" role="tabpanel">
        <div class="row g-4">
          {{-- Left Column --}}
          <div class="col-lg-6">
            <div class="d-flex align-items-center gap-2 mb-3">
              <div class="bg-primary bg-opacity-10 rounded p-1">
                <i class="bx bx-info-circle text-primary fs-5"></i>
              </div>
              <h6 class="fw-bold mb-0 text-primary">Request Information</h6>
            </div>

            @if($rf->record_type === 'project')
              <div class="mb-3">
                <label class="form-label fw-semibold small text-uppercase text-muted">Project Code</label>
                <input class="form-control bg-white" value="{{ $rf->project_code ?: '-' }}" readonly>
              </div>
            @else
              <div class="mb-3">
                <label class="form-label fw-semibold small text-uppercase text-muted">Departemen</label>
                @if($rf->department_id && auth()->user()->hasPermission('department_spending.view'))
                  <a href="{{ route('erp.department-spending.show', $rf->department_id) }}" class="form-control bg-white text-decoration-none">{{ $rf->department_name }}</a>
                @else
                  <input class="form-control bg-white" value="{{ $rf->department_name ?: '-' }}" readonly>
                @endif
              </div>
            @endif

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Requestor</label>
                <input class="form-control bg-white" value="{{ $rf->requestor ?: '-' }}" readonly>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Owner</label>
                <input class="form-control bg-white" value="{{ $rf->owner ?: '-' }}" readonly>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Priority</label>
                <input class="form-control bg-white" value="{{ $rf->priority }}" readonly>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Date</label>
                <input class="form-control bg-white" value="{{ $rf->rf_date?->format('Y-m-d') ?: '-' }}" readonly>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">RF Type</label>
                <input class="form-control bg-white" value="{{ $rf->rf_type ?: '-' }}" readonly>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Status</label>
                <input class="form-control bg-white fw-bold" value="{{ $rf->status }}" readonly>
              </div>
            </div>
          </div>

          {{-- Right Column --}}
          <div class="col-lg-6">
            <div class="d-flex align-items-center gap-2 mb-3">
              <div class="bg-primary bg-opacity-10 rounded p-1">
                <i class="bx bx-message-square-detail text-primary fs-5"></i>
              </div>
              <h6 class="fw-bold mb-0 text-primary">Remarks & Supplier Information</h6>
            </div>

            <div class="mb-3">
              <label class="form-label fw-semibold small text-uppercase text-muted">Short Remark</label>
              <textarea class="form-control bg-white" rows="2" readonly>{{ $rf->remark ?: '-' }}</textarea>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold small text-uppercase text-muted">Long Remark (Detail Request)</label>
              <textarea class="form-control bg-white" rows="3" readonly>{{ $rf->long_remark ?: '-' }}</textarea>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold small text-uppercase text-muted">Recommended Supplier</label>
              <input class="form-control bg-white" value="{{ $rf->recommend_supplier ?: '-' }}" readonly>
            </div>
          </div>
        </div>

        {{-- Expense Types Section --}}
        <div class="mt-4 pt-3 border-top">
          <div class="d-flex align-items-center gap-2 mb-3">
            <div class="bg-warning bg-opacity-10 rounded p-1">
              <i class="bx bx-purchase-tag text-warning fs-5"></i>
            </div>
            <h6 class="fw-bold mb-0 text-dark">Jenis Biaya</h6>
          </div>

          <div class="expense-box">
            <span class="badge bg-label-warning fs-6">{{ $rf->expense_type_name ?? 'Belum dipilih' }}</span>
            @if($rf->record_type === 'project')
              <div class="form-text mt-2">PO dari RF ini memotong Budget Plan Detail jenis ini (WID + Area / Jenis Pekerjaan tiap line, bulan tanggal PO).</div>
            @endif
          </div>
        </div>
      </div>

      {{-- ================= TAB 2: LINE ITEMS (PRODUCTS) ================= --}}
      <div class="tab-pane fade" id="tab-items" role="tabpanel">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
          <div>
            <h6 class="fw-bold text-primary mb-0"><i class="bx bx-list-plus me-1"></i>Daftar Barang / Produk (RF Line Items)</h6>
            <div class="text-muted small">Rincian item produk yang diajukan dalam RF ini.</div>
          </div>
        </div>

        <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
          <table class="table table-hover align-middle mb-0" id="lineItemsTable">
            <thead class="table-light">
              <tr>
                <th>RF Detail No</th>
                <th>Product Name</th>
                <th>WID</th>
                <th>Currency</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Qty Fulfilled</th>
                <th class="text-end">Actual Cost (Real Price)</th>
                <th class="text-end">Total Amount</th>
                <th>Date Required</th>
                <th>PIC</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              @forelse($rf->items as $item)
                @php
                  $effectiveCost = $item->actual_cost > 0 ? $item->actual_cost : $item->unit_cost;
                  $totalCost = $item->original_total_cost > 0 ? $item->original_total_cost : ($item->qty * $effectiveCost);
                @endphp
                <tr>
                  <td class="fw-semibold">
                    @if($item->rf_detail_no)
                      <a href="{{ route('erp.request-form-items.show', $item) }}" class="text-primary text-decoration-none fw-bold">{{ $item->rf_detail_no }}</a>
                    @else
                      -
                    @endif
                  </td>
                  <td class="fw-bold text-dark">{{ $item->product_name }}
                    @if($item->vehicle)
                      <div class="small fw-normal mt-1">
                        <a href="{{ auth()->user()->hasPermission('vehicles.view') ? route('erp.vehicles.show', $item->vehicle) : '#' }}" class="badge bg-label-dark"><i class="bx bx-car me-1"></i>{{ $item->vehicle->plate_number }} · {{ $item->vehicle_cost_type }}</a>
                        @if($item->rental_start_date)<span class="text-muted">{{ $item->rental_start_date->format('d M Y') }} – {{ $item->rental_end_date?->format('d M Y') }}</span>@endif
                      </div>
                    @endif
                  </td>
                  <td>{{ $item->wid ?: '-' }}
                    @if($item->area)
                      <div class="text-muted small">{{ $item->area }} / {{ $item->work_type }}{{ $item->work_subtype ? ' / '.$item->work_subtype : '' }}</div>
                    @endif
                  </td>
                  <td>{{ $item->currency }}</td>
                  <td class="text-end fw-semibold">{{ number_format((float) $item->qty, 2, ',', '.') }}</td>
                  <td class="text-end text-muted">{{ number_format((float) $item->qty_fulfilled, 2, ',', '.') }}</td>
                  <td class="text-end fw-bold text-success">{{ $item->currency }} {{ number_format($effectiveCost, 0, ',', '.') }}</td>
                  <td class="text-end fw-extrabold text-primary">{{ $item->currency }} {{ number_format($totalCost, 0, ',', '.') }}</td>
                  <td>{{ $item->date_required?->format('Y-m-d') ?: '-' }}</td>
                  <td>{{ $item->pic ?: '-' }}</td>
                  <td><span class="badge bg-label-info">{{ $item->status }}</span></td>
                </tr>
              @empty
                <tr><td colspan="11" class="text-center text-muted py-5">Belum ada item produk dalam RF ini.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      {{-- ================= TAB 3: NOTES & ATTACHMENTS ================= --}}
      <div class="tab-pane fade" id="tab-notes" role="tabpanel">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
          <div>
            <h6 class="fw-bold text-primary mb-0"><i class="bx bx-paperclip me-1"></i>Catatan & Lampiran Berkas (Notes & Attachments)</h6>
            <div class="text-muted small">Catatan internal dan berkas lampiran yang diunggah.</div>
          </div>
          <div class="d-flex align-items-center gap-2">
            <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newNoteModal">
              <i class="bx bx-plus me-1"></i>New Note
            </button>
            <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#attachFileModal">
              <i class="bx bx-upload me-1"></i>Attach File
            </button>
          </div>
        </div>

        <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width:10%;">Tipe</th>
                <th>Konten / Nama Berkas</th>
                <th>Pengunggah</th>
                <th>Tanggal</th>
              </tr>
            </thead>
            <tbody>
              @forelse($rf->notesAttachments as $na)
                <tr>
                  <td>
                    @if($na->type === 'note')
                      <span class="badge bg-label-info"><i class="bx bx-note me-1"></i>Note</span>
                    @else
                      <span class="badge bg-label-success"><i class="bx bx-file me-1"></i>File</span>
                    @endif
                  </td>
                  <td>
                    @if($na->type === 'note')
                      <div class="text-dark">{{ $na->content }}</div>
                    @else
                      <a href="javascript:void(0);" onclick="showAttachmentModal('{{ Storage::url($na->file_path) }}', '{{ $na->file_name }}')" class="text-primary fw-bold text-decoration-none d-inline-flex align-items-center">
                        <i class="bx bx-paperclip me-2 fs-5"></i> {{ $na->file_name }}
                      </a>
                    @endif
                  </td>
                  <td>{{ $na->user?->name ?: '-' }}</td>
                  <td>{{ $na->created_at->format('Y-m-d H:i') }}</td>
                </tr>
              @empty
                <tr><td colspan="4" class="text-center text-muted py-5">Belum ada catatan atau lampiran berkas.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      {{-- ================= TAB 4: APPROVAL & PR (STACKED VERTICALLY) ================= --}}
      <div class="tab-pane fade" id="tab-approval" role="tabpanel">
        <div class="row g-4">
          
          {{-- 1. Approval History (Atas) --}}
          <div class="col-12">
            <div class="d-flex align-items-center justify-content-between mb-3">
              <div class="d-flex align-items-center gap-2">
                <div class="bg-primary bg-opacity-10 rounded p-1">
                  <i class="bx bx-check-shield text-primary fs-5"></i>
                </div>
                <h6 class="fw-bold mb-0 text-primary">Approval History & Workflow</h6>
              </div>
              @if($rf->status !== 'Approved' && $rf->isManageableBy(auth()->user()))
                <form action="{{ route('erp.approvals.submit', $rf) }}" method="POST" class="d-inline">
                  @csrf
                  <button class="btn btn-sm btn-primary" {{ $rf->approvals->count() > 0 && $rf->status !== 'Rejected' ? 'disabled' : '' }}>
                    <i class="bx bx-paper-plane me-1"></i>{{ $rf->status === 'Rejected' ? 'Ajukan Ulang' : 'Submit for Approval' }}
                  </button>
                </form>
              @endif
            </div>

            <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
              <table class="table table-hover align-middle mb-0 text-nowrap">
                <thead class="table-light">
                  <tr class="text-muted text-uppercase small">
                    <th style="width: 110px;">ACTION</th>
                    <th>DATE</th>
                    <th>STATUS</th>
                    <th>ASSIGNED TO</th>
                    <th>ACTUAL APPROVER</th>
                    <th>COMMENTS</th>
                    <th style="width: 140px;" class="text-center">OVERALL STATUS</th>
                  </tr>
                </thead>
                <tbody>
                  @if($rf->approvals->count() === 0)
                    <tr>
                      <td colspan="7" class="text-muted text-center py-4 bg-light">
                        <i class="bx bx-info-circle me-1"></i> Approval flow belum di-submit. Klik tombol <strong>Submit for Approval</strong> di atas untuk memulai persetujuan.
                      </td>
                    </tr>
                  @else
                    @foreach($rf->approvalRounds() as $round)
                    {{-- One block per approval round, oldest round first, in the order they happened --}}
                    @php $roundSubmitter = $round->submitter?->name ?: $rf->requestor; @endphp
                    <tr class="bg-light">
                      <td colspan="6" class="fw-bold py-2 px-3 text-primary">
                        <i class="bx bx-paper-plane me-2"></i>Approval Request Submitted
                        <span class="badge bg-label-primary ms-2">Round {{ $round->round }}</span>
                      </td>
                      <td class="bg-success text-white fw-bold text-center py-2">
                        <i class="bx bx-check-circle me-1"></i> Submitted
                      </td>
                    </tr>
                    <tr class="bg-white">
                      <td>-</td>
                      <td>{{ $round->submitted_at ? $round->submitted_at->format('Y-m-d H:i') : '-' }}</td>
                      <td><span class="badge bg-label-info">Submitted</span></td>
                      <td>{{ $roundSubmitter }}</td>
                      <td>{{ $roundSubmitter }}</td>
                      <td>RF Submitted for approval</td>
                      <td class="text-center"></td>
                    </tr>
                    @foreach($round->approvals as $approval)
                      @php
                        $statusBg = 'bg-secondary';
                        $statusIcon = 'bx-minus';
                        if ($approval->status === 'Approved') {
                            $statusBg = 'bg-success';
                            $statusIcon = 'bx-check-circle';
                        } elseif ($approval->status === 'Pending') {
                            $statusBg = 'bg-warning';
                            $statusIcon = 'bx-time-five';
                        } elseif ($approval->status === 'Rejected') {
                            $statusBg = 'bg-danger';
                            $statusIcon = 'bx-x-circle';
                        }
                      @endphp
                      <tr class="bg-light">
                        <td colspan="6" class="fw-bold py-2 px-3 text-dark">
                          <i class="bx bx-badge-check me-2 text-primary"></i>Step {{ $approval->level }}: {{ $approval->assignedRole?->name ?: ($approval->assignedUser?->name ?: 'Level '.$approval->level) }}
                        </td>
                        <td class="{{ $statusBg }} text-white fw-bold text-center py-2">
                          <i class="bx {{ $statusIcon }} me-1"></i> {{ $approval->status }}
                        </td>
                      </tr>
                      <tr class="bg-white">
                        <td>
                          @php
                              $canApprove = false;
                              if ($approval->status === 'Pending') {
                                  if (auth()->user()->hasRole('superadmin')) {
                                      $canApprove = true;
                                  } elseif (auth()->id() == $approval->assigned_to_user_id) {
                                      $canApprove = true;
                                  } elseif ($approval->assigned_to_role_id) {
                                      $canApprove = \Illuminate\Support\Facades\DB::connection('master')
                                          ->table('role_user')
                                          ->where('user_id', auth()->id())
                                          ->where('role_id', $approval->assigned_to_role_id)
                                          ->exists();
                                  }
                              }
                          @endphp
                          @if($canApprove)
                            <div class="d-flex align-items-center gap-1">
                              <button class="btn btn-xs btn-success shadow-sm px-2.5 rounded-pill" data-bs-toggle="modal" data-bs-target="#approveModal{{ $approval->id }}">
                                <i class="bx bx-check me-1"></i>Approve
                              </button>
                              <button class="btn btn-xs btn-outline-danger shadow-sm px-2.5 rounded-pill" data-bs-toggle="modal" data-bs-target="#rejectModal{{ $approval->id }}">
                                <i class="bx bx-x me-1"></i>Reject
                              </button>
                            </div>
                            
                            <!-- Modal Approve -->
                            <div class="modal fade" id="approveModal{{ $approval->id }}" tabindex="-1" aria-hidden="true">
                              <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-0 shadow">
                                  <form action="{{ route('erp.approvals.approve', $approval) }}" method="POST">
                                    @csrf
                                    <div class="modal-header bg-success bg-opacity-10 border-bottom border-success border-opacity-25">
                                      <h5 class="modal-title fw-bold text-success"><i class="bx bx-check-shield me-2"></i>Approve Step {{ $approval->level }}</h5>
                                      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body p-4">
                                      <p class="text-muted mb-3">Setujui pengajuan Request Form <strong>{{ $rf->request_no }}</strong> pada tahap Level {{ $approval->level }}.</p>
                                      <div class="mb-3">
                                        <label class="form-label fw-semibold">Catatan / Comments (Opsional)</label>
                                        <textarea name="comments" class="form-control" rows="3" placeholder="Tuliskan catatan persetujuan..."></textarea>
                                      </div>
                                    </div>
                                    <div class="modal-footer border-top bg-light">
                                      <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                                      <button type="submit" class="btn btn-success btn-sm rounded-pill px-4"><i class="bx bx-check me-1"></i>Setujui (Approve)</button>
                                    </div>
                                  </form>
                                </div>
                              </div>
                            </div>

                            <!-- Modal Reject -->
                            <div class="modal fade" id="rejectModal{{ $approval->id }}" tabindex="-1" aria-hidden="true">
                              <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-0 shadow">
                                  <form action="{{ route('erp.approvals.reject', $approval) }}" method="POST">
                                    @csrf
                                    <div class="modal-header bg-danger bg-opacity-10 border-bottom border-danger border-opacity-25">
                                      <h5 class="modal-title fw-bold text-danger"><i class="bx bx-x-circle me-2"></i>Tolak (Reject) Step {{ $approval->level }}</h5>
                                      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body p-4">
                                      <p class="text-muted mb-3">Anda akan menolak pengajuan Request Form <strong>{{ $rf->request_no }}</strong>. Berikan alasan penolakan agar pemohon dapat memperbaiki dokumen.</p>
                                      <div class="mb-3">
                                        <label class="form-label fw-bold">Alasan Penolakan (Reason) <span class="text-danger">*</span></label>
                                        <textarea name="reason" class="form-control" rows="3" placeholder="Tuliskan alasan penolakan secara jelas..." required></textarea>
                                      </div>
                                    </div>
                                    <div class="modal-footer border-top bg-light">
                                      <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                                      <button type="submit" class="btn btn-danger btn-sm rounded-pill px-4"><i class="bx bx-x me-1"></i>Tolak Pengajuan (Reject)</button>
                                    </div>
                                  </form>
                                </div>
                              </div>
                            </div>
                          @else
                            -
                          @endif
                        </td>
                        <td>{{ $approval->approved_at ? $approval->approved_at->format('Y-m-d H:i') : '-' }}</td>
                        <td><span class="badge bg-label-info">{{ $approval->status }}</span></td>
                        <td>{{ $approval->assignedUser?->name ?: ($approval->assignedRole?->name ?: '-') }}</td>
                        <td>{{ $approval->actualApprover?->name ?: '-' }}</td>
                        <td>{{ $approval->comments ?: '-' }}</td>
                        <td class="text-center"></td>
                      </tr>
                    @endforeach
                    @endforeach
                  @endif
                </tbody>
              </table>
            </div>
          </div>

          @php $rfRevisions = $rf->revisions()->with('openedBy')->get(); @endphp
          @if($rfRevisions->isNotEmpty())
            <div class="col-12 mt-4 pt-2" id="rfRevisionHistory">
              <div class="d-flex align-items-center gap-2 mb-3">
                <div class="bg-warning bg-opacity-10 rounded p-1"><i class="bx bx-revision text-warning fs-5"></i></div>
                <h6 class="fw-bold mb-0 text-warning">Riwayat Revisi RF</h6>
              </div>
              @php $rfMoney = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); $rfFieldLabels = ['qty' => 'Qty', 'unit_cost' => 'Harga', 'status' => 'Status', 'name' => 'Nama']; @endphp
              <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
                <table class="table table-sm align-middle mb-0">
                  <thead class="table-light">
                    <tr class="small text-uppercase text-muted"><th>Rev</th><th>Dibuka</th><th>Oleh</th><th>Alasan</th><th class="text-end">Total sebelum</th><th class="text-end">Total sesudah</th><th>Perubahan</th><th>Status</th></tr>
                  </thead>
                  <tbody>
                    @foreach($rfRevisions->sortByDesc('revision_no') as $rev)
                      @php $chg = $rev->changes ?? []; @endphp
                      <tr>
                        <td class="fw-bold">Rev {{ $rev->revision_no }}</td>
                        <td class="small">{{ $rev->created_at?->format('d/m/Y H:i') }}<div class="text-muted">dari {{ $rev->status_before }}</div></td>
                        <td class="small">{{ $rev->openedBy?->name ?? '-' }}</td>
                        <td class="small">{{ $rev->reason }}</td>
                        <td class="text-end small">{{ $rfMoney($rev->before['total'] ?? 0) }}</td>
                        <td class="text-end small fw-semibold">{{ $rev->after ? $rfMoney($rev->after['total'] ?? 0) : '-' }}</td>
                        <td class="small">
                          @foreach(($chg['added'] ?? []) as $c)
                            <div class="text-success">+ {{ $c['name'] }} (qty {{ $c['qty'] + 0 }}, {{ $rfMoney($c['unit_cost']) }})</div>
                          @endforeach
                          @foreach(($chg['removed'] ?? []) as $c)
                            <div class="text-danger">&minus; {{ $c['name'] }} (qty {{ $c['qty'] + 0 }})</div>
                          @endforeach
                          @foreach(($chg['changed'] ?? []) as $c)
                            <div>{{ $c['name'] }}:
                              @foreach($c['fields'] as $field => $v)
                                {{ $rfFieldLabels[$field] ?? $field }} {{ is_numeric($v['before']) && $field === 'unit_cost' ? $rfMoney($v['before']) : (is_numeric($v['before']) ? $v['before'] + 0 : $v['before']) }}
                                &rarr; {{ is_numeric($v['after']) && $field === 'unit_cost' ? $rfMoney($v['after']) : (is_numeric($v['after']) ? $v['after'] + 0 : $v['after']) }}@if(!$loop->last), @endif
                              @endforeach
                            </div>
                          @endforeach
                          @if(!$rev->after)
                            <span class="text-muted">belum diajukan ulang</span>
                          @elseif(empty($chg['added']) && empty($chg['removed']) && empty($chg['changed']))
                            <span class="text-muted">tidak ada perubahan barang</span>
                          @endif
                        </td>
                        <td>
                          @if($rev->status === 'Approved')
                            <span class="badge bg-label-success">Approved</span>
                            <div class="small text-muted">{{ $rev->approved_at?->format('d/m/Y H:i') }}</div>
                          @else
                            <span class="badge bg-label-warning">Dalam revisi</span>
                          @endif
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            </div>
          @endif

          {{-- 2. Purchase Requests (PR) Status (Bawah) --}}
          <div class="col-12 mt-4 pt-2">
            <div class="d-flex align-items-center justify-content-between mb-3">
              <div class="d-flex align-items-center gap-2">
                <div class="bg-danger bg-opacity-10 rounded p-1">
                  <i class="bx bx-book text-danger fs-5"></i>
                </div>
                <h6 class="fw-bold mb-0 text-danger">Purchase Requests (PR) Status</h6>
              </div>

              @php
                $canDeletePr = $authUser->hasPermission('request_forms.delete_pr');
              @endphp

              @if($canCreatePr)
                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#createPrModal">
                  <i class="bx bx-plus me-1"></i>Create PR
                </button>
              @endif
            </div>

            <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    @if($canDeletePr)
                      <th style="width: 80px;">Action</th>
                    @endif
                    <th>PR No</th>
                    <th>Requestor</th>
                    <th>Date</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse($rf->purchaseRequests as $pr)
                    <tr>
                      @if($canDeletePr)
                        <td>
                          @if($pr->status === 'Cancelled')
                            <span class="text-muted small" title="PR dibatalkan, disimpan sebagai riwayat">-</span>
                          @elseif($hasActivePo)
                            <span class="text-muted small" title="Sudah ada PO aktif; cancel PO-nya dulu untuk menghapus PR">-</span>
                          @else
                          <form action="{{ route('erp.purchase-requests.destroy', $pr) }}" method="POST" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus PR ini?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger py-1 px-2"><i class="bx bx-trash me-1"></i>Del</button>
                          </form>
                          @endif
                        </td>
                      @endif
                      <td>
                        <a href="{{ route('erp.purchase-requests.show', $pr) }}" class="fw-bold text-primary text-decoration-none">{{ $pr->pr_no }}</a>
                      </td>
                      <td>{{ $pr->requestor }}</td>
                      <td>{{ $pr->pr_date?->format('Y-m-d') }}</td>
                      <td>
                        @if($pr->status === 'Cancelled')
                          <span class="badge bg-label-secondary">Cancelled</span>
                          <div class="small text-muted">{{ $pr->cancel_reason }}{{ $pr->cancelled_at ? ' · '.$pr->cancelled_at->format('d/m/Y H:i') : '' }}</div>
                        @else
                          <span class="badge bg-label-success">{{ $pr->status }}</span>
                        @endif
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="{{ $canDeletePr ? 5 : 4 }}" class="text-center text-muted py-4">Belum ada Purchase Request (PR) yang dibuat.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>

          {{-- 3. Purchase Orders (PO) Status (Paling Bawah Tab 4) --}}
          <div class="col-12 mt-4 pt-2">
            <div class="d-flex align-items-center justify-content-between mb-3">
              <div class="d-flex align-items-center gap-2">
                <div class="bg-success bg-opacity-10 rounded p-1">
                  <i class="bx bx-cart text-success fs-5"></i>
                </div>
                <h6 class="fw-bold mb-0 text-success">Purchase Orders (PO) Status</h6>
              </div>
            </div>

            <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr class="small text-uppercase text-muted">
                    <th>Action</th>
                    <th>PO Number</th>
                    <th>Supplier</th>
                    <th>PO Date</th>
                    <th class="text-end">Total Amount (Inc Tax)</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse($rf->purchaseOrders as $po)
                    <tr>
                      <td>
                        <a href="{{ route('erp.purchase-orders.show', $po) }}" class="btn btn-xs btn-label-primary">
                          <i class="bx bx-show me-1"></i>View PO
                        </a>
                      </td>
                      <td>
                        <a href="{{ route('erp.purchase-orders.show', $po) }}" class="fw-bold text-primary text-decoration-none">{{ $po->po_no }}</a>
                      </td>
                      <td><span class="fw-bold text-dark">{{ $po->supplier?->name ?: '-' }}</span></td>
                      <td>{{ $po->date ? \Carbon\Carbon::parse($po->date)->format('Y-m-d') : '-' }}</td>
                      <td class="text-end fw-bold text-success">IDR {{ number_format($po->total_po_amount_with_tax, 0, ',', '.') }}</td>
                      <td>
                        @php
                          $poStBadge = match($po->status) {
                            'Approved', 'Completed' => 'bg-success',
                            'Submitted' => 'bg-warning',
                            'Rejected' => 'bg-danger',
                            default => 'bg-secondary',
                          };
                        @endphp
                        <span class="badge {{ $poStBadge }} px-3 py-1 fw-bold">{{ $po->status }}</span>
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada Purchase Order (PO) yang dibuat.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>

        </div>
      </div>

    </div>

    {{-- Bottom Action Footer --}}
    <div class="card-footer border-top bg-light p-3 d-flex align-items-center justify-content-between">
      <button type="button" class="btn btn-outline-secondary" id="btnPrevTab" style="visibility: hidden;">
        <i class="bx bx-chevron-left me-1"></i>Previous Tab
      </button>

      <div class="d-flex align-items-center gap-2">
        <a href="{{ route('erp.request-form.index') }}" class="btn btn-outline-secondary">Back to List</a>
        <button type="button" class="btn btn-primary" id="btnNextTab">
          Next Tab <i class="bx bx-chevron-right ms-1"></i>
        </button>
      </div>
    </div>

  </div>
</div>

{{-- MODALS --}}

{{-- Modal New Note --}}
<div class="modal fade" id="newNoteModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-3 overflow-hidden">
      <form action="{{ route('erp.request-form.notes.store', $rf) }}" method="POST">
        @csrf
        <div class="modal-header bg-light py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <div class="bg-primary bg-opacity-10 rounded p-1">
              <i class="bx bx-note text-primary fs-5"></i>
            </div>
            <h5 class="modal-title fw-bold text-dark mb-0">Add New Note</h5>
          </div>
          <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body p-4 bg-white">
          <div class="mb-3">
            <label class="form-label fw-semibold">Note Content</label>
            <textarea name="content" class="form-control" rows="3" placeholder="Tuliskan catatan..." required></textarea>
          </div>
        </div>
        <div class="modal-footer bg-light border-top py-3 px-4">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary px-4">Save Note</button>
        </div>
      </form>
    </div>
  </div>
</div>

{{-- Modal Attach File --}}
<div class="modal fade" id="attachFileModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-3 overflow-hidden">
      <form action="{{ route('erp.request-form.attachments.store', $rf) }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="modal-header bg-light py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <div class="bg-primary bg-opacity-10 rounded p-1">
              <i class="bx bx-upload text-primary fs-5"></i>
            </div>
            <h5 class="modal-title fw-bold text-dark mb-0">Attach File</h5>
          </div>
          <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body p-4 bg-white">
          <div class="mb-3">
            <label class="form-label fw-semibold">Select File (PDF, Images)</label>
            <div class="paste-dropzone" data-target="#rf_attachment_input">
              <input type="file" name="attachment" id="rf_attachment_input" class="d-none paste-file-input" accept=".pdf,.jpg,.jpeg,.png" required>
              <div class="dropzone-idle py-2">
                <i class="bx bx-cloud-upload dropzone-icon text-primary"></i>
                <div class="fw-semibold text-dark fs-7">Klik untuk Browse File atau <span class="badge bg-primary bg-opacity-10 text-primary px-2 py-0.5"><i class="bx bx-paste me-1"></i>Ctrl + V</span> Paste Screenshot</div>
                <div class="text-muted small" style="font-size: 0.75rem;">Mendukung PDF, JPG, JPEG, PNG (Maks 10MB)</div>
              </div>
              <div class="dropzone-preview d-none text-start"></div>
            </div>
          </div>
        </div>
        <div class="modal-footer bg-light border-top py-3 px-4">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary px-4">Upload File</button>
        </div>
      </form>
    </div>
  </div>
</div>

@if($canCreatePr)
{{-- Modal Create PR --}}
<div class="modal fade" id="createPrModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-3 overflow-hidden">
      <form action="{{ route('erp.purchase-requests.store', $rf) }}" method="POST">
        @csrf
        <input type="hidden" name="request_form_id" value="{{ $rf->id }}">
        
        <div class="modal-header bg-light py-3 px-4 border-bottom d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <div class="bg-primary bg-opacity-10 rounded p-1">
              <i class="bx bx-book text-primary fs-5"></i>
            </div>
            <h5 class="modal-title fw-bold text-dark mb-0">Create Purchase Request (PR)</h5>
          </div>
          <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body p-4 bg-white">
          {{-- Expense Categories --}}
          <div class="mb-4">
            <label class="form-label fw-bold text-dark mb-2">Jenis Biaya</label>
            <div class="p-3 bg-light rounded-3 border">
              <span class="badge bg-label-warning">{{ $rf->expense_type_name ?? 'Belum dipilih' }}</span>
              <span class="text-muted small ms-2">mengikuti RF</span>
            </div>
          </div>

          {{-- PR Items Table --}}
          <div class="mb-2">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <label class="form-label fw-bold text-dark mb-0">Rincian Barang PR (Line Items)</label>
              <span class="text-muted small">Tentukan jumlah qty yang mau dipesan di PR ini.</span>
            </div>
            <div class="alert alert-warning small py-2 mb-2">
              <i class="bx bx-info-circle me-1"></i>
              @if($isExtraPr)
                <b>PR tambahan dari revisi RF.</b> Isinya hanya qty RF yang belum masuk PR aktif. Barang yang sudah ada di PO
                dan qty-nya naik: tambahkan lewat <b>Revisi PO</b> PO tersebut. Barang baru boleh ditambahkan ke PO lama (Revisi PO → Tambah Barang) atau dibuatkan PO baru.
              @else
                Satu RF hanya bisa dibuat <b>satu PR</b>. Qty PR maksimal sama dengan qty RF. Barang yang tidak dicentang,
                atau sisa qty jika qty PR lebih kecil dari qty RF, <b>tidak diajukan dan tidak akan dibeli</b>.
              @endif
            </div>

            <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr class="small text-uppercase fw-bold text-muted">
                    <th style="width:45px;" class="text-center">
                      <input type="checkbox" class="form-check-input" id="selectAllPrItems" checked>
                    </th>
                    <th>Nama Produk</th>
                    <th class="text-end" style="width:110px;">Qty RF</th>
                    <th class="text-end" style="width:110px;">Terpenuhi</th>
                    <th class="text-end" style="width:140px;">Qty Order PR</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($rf->items as $index => $item)
                    @php
                      // qty that is not on a PR in force yet (all of it for the first PR)
                      $openQty = max(0, (float) $item->qty - $item->prQty());
                      $remainingQty = max(0, (float) $item->qty - (float) $item->qty_fulfilled);
                      $isSelected = $isExtraPr ? $openQty > 0 : ($remainingQty > 0 || $rf->items->count() === 1);
                      $maxQty = $isExtraPr ? $openQty : (float) $item->qty;
                    @endphp
                    @continue($isExtraPr && $openQty <= 0)
                    <tr>
                      <td class="text-center">
                        <input type="checkbox" class="form-check-input pr-item-toggle" @checked($isSelected)>
                      </td>
                      <td>
                        <div class="fw-bold text-dark">{{ $item->product_name }}</div>
                        @if($item->wid)
                          <div class="text-muted small">WID: {{ $item->wid }}</div>
                        @endif
                      </td>
                      <td class="text-end fw-semibold text-secondary">{{ number_format($item->qty, 2) }}</td>
                      <td class="text-end text-muted">{{ number_format($item->qty_fulfilled, 2) }}</td>
                      <td class="text-end">
                        <input type="hidden" name="items[{{ $index }}][request_form_item_id]" value="{{ $item->id }}" {{ $isSelected ? '' : 'disabled' }}>
                        <input type="hidden" name="items[{{ $index }}][required_qty]" value="{{ $item->qty }}" {{ $isSelected ? '' : 'disabled' }}>
                        <input type="number" step="0.01" min="0.01" 
                          max="{{ $maxQty }}" data-rf-qty="{{ $maxQty }}" name="items[{{ $index }}][pr_requested_qty]"
                          value="{{ number_format($isExtraPr ? $openQty : ($remainingQty > 0 ? $remainingQty : $item->qty), 2, '.', '') }}"
                          class="form-control form-control-sm text-end fw-bold text-primary pr-qty-input" 
                          {{ $isSelected ? '' : 'disabled' }}>
                        <div class="small text-end mt-1 pr-qty-note"></div>
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="modal-footer bg-light border-top py-3 px-4">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary px-4" id="btnCreatePr">
            <i class="bx bx-check me-1"></i>Buat Purchase Request
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
@endif

{{-- Modal Unlock RF (Revisi) --}}
@if(auth()->user()->hasRole('superadmin') && !in_array($rf->status, ['Draft', 'Rejected'], true))
  @php
    $unlockPos = $rf->purchaseOrders()->where('status', '!=', 'Cancelled')->get();
    $unlockBusy = $unlockPos->filter(fn ($po) => \App\Services\PurchaseOrderPayments::hasActivity($po));
    $unlockPrs = $rf->activePurchaseRequests()->pluck('pr_no');
  @endphp
  <div class="modal fade" id="unlockRfModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow">
        <form action="{{ route('erp.request-form.unlock', $rf) }}" method="POST">
          @csrf
          <div class="modal-header bg-warning bg-opacity-10">
            <h5 class="modal-title fw-bold mb-0"><i class="bx bx-lock-open-alt me-2"></i>Unlock RF untuk Revisi</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            @if($unlockBusy->isNotEmpty())
              <div class="alert alert-danger small mb-0">
                RF tidak bisa di-unlock: PO {{ $unlockBusy->pluck('po_no')->join(', ') }} sudah ada penerimaan barang (GR) atau pembayaran.
                Ubah lewat <b>Revisi PO</b> atau <b>Retur ke Supplier</b>.
              </div>
            @else
              <ul class="small mb-3 ps-3">
                <li>Status RF kembali ke <b>Draft</b> sebagai <b>Revisi {{ (int) $rf->revisions()->max('revision_no') + 1 }}</b>. Riwayat approval yang lama <b>tetap disimpan</b>; ajukan ulang memulai approval baru dari level 1.</li>
                @if($unlockPos->isEmpty() && $unlockPrs->isNotEmpty())
                  <li>PR {{ $unlockPrs->join(', ') }} akan <b>dibatalkan</b> (tetap tercatat). PR baru dibuat setelah RF disetujui lagi.</li>
                @elseif($unlockPos->isNotEmpty())
                  <li>PO {{ $unlockPos->pluck('po_no')->join(', ') }} tetap berjalan. Barang yang sudah di-PO tidak bisa dihapus dan qty-nya tidak bisa di bawah qty PO.
                    Barang baru / tambahan qty dibuatkan PR tambahan setelah RF disetujui lagi.</li>
                @endif
              </ul>
              <label class="form-label fw-semibold">Alasan unlock <span class="text-danger">*</span></label>
              <textarea name="reason" class="form-control" rows="3" required maxlength="1000" placeholder="Misal: qty kurang, tambah barang, harga berubah"></textarea>
            @endif
          </div>
          <div class="modal-footer bg-light">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
            @if($unlockBusy->isEmpty())
              <button type="submit" class="btn btn-warning btn-sm"><i class="bx bx-lock-open-alt me-1"></i>Unlock</button>
            @endif
          </div>
        </form>
      </div>
    </div>
  </div>
@endif

{{-- Modal Delete RF Superadmin --}}
@if(auth()->user()->hasRole('superadmin'))
  <div class="modal fade" id="deleteRfModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow">
        <div class="modal-header bg-danger text-white py-3">
          <h5 class="modal-title fw-bold text-white mb-0"><i class="bx bx-trash me-2"></i>Hapus Request Form</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form action="{{ route('erp.request-form.destroy', $rf) }}" method="POST">
          @csrf
          @method('DELETE')
          <div class="modal-body p-4">
            <div class="text-center mb-3">
              <i class="bx bx-error-circle text-danger display-4 mb-2"></i>
              <h5 class="fw-bold text-dark">Yakin Ingin Menghapus {{ $rf->rf_no }}?</h5>
            </div>
            <div class="alert alert-warning border-0 small">
              <strong class="d-block mb-1"><i class="bx bx-info-circle me-1"></i>Yang akan dihapus:</strong>
              <ul class="mb-0 ps-3">
                <li>Seluruh line item dan approval pada Request Form ini akan dihapus.</li>
                @if($rf->purchaseOrders->count() > 0)
                  <li>Terdapat {{ $rf->purchaseOrders->count() }} PO yang sudah di-cancel dan akan ikut dihapus (budget WID-nya sudah dikembalikan saat cancel).</li>
                @endif
                @if($rf->purchaseRequests->count() > 0)
                  <li>Terdapat {{ $rf->purchaseRequests->count() }} PR terkait yang akan ikut dihapus.</li>
                @endif
              </ul>
            </div>
            <p class="text-muted small mb-0">Tindakan ini hanya dapat dilakukan oleh <strong>Super Admin</strong>.</p>
          </div>
          <div class="modal-footer bg-light py-2.5">
            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
            <button type="submit" class="btn btn-danger btn-sm rounded-pill px-3">
              <i class="bx bx-trash me-1"></i>Ya, Hapus
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
@endif

{{-- Modal View Attachment --}}
<div class="modal fade" id="attachmentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header border-bottom py-2">
        <h6 class="modal-title fw-bold" id="attachmentModalTitle">Preview File</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-0 text-center bg-dark">
        <iframe id="attachmentIframe" src="" style="width:100%; height:500px; border:none;"></iframe>
      </div>
    </div>
  </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  // Tab Navigation JS
  const tabList = ['tab-general', 'tab-items', 'tab-notes', 'tab-approval'];
  const rfTabStorageKey = 'rf-active-tab-{{ $rf->id }}';
  let currentTabIndex = 0;

  const btnPrevTab = document.getElementById('btnPrevTab');
  const btnNextTab = document.getElementById('btnNextTab');

  function updateTabButtons() {
    btnPrevTab.style.visibility = currentTabIndex === 0 ? 'hidden' : 'visible';
    btnNextTab.style.display = currentTabIndex === tabList.length - 1 ? 'none' : 'inline-flex';
  }

  // Restore the tab the user was on before a live-refresh reload (see the
  // erp-live-update listener below), so an approval elsewhere doesn't kick
  // them back to tab 1. Normal navigation to this page has nothing saved,
  // so it still opens on tab 1 as before.
  const savedTab = sessionStorage.getItem(rfTabStorageKey);
  if (savedTab && tabList.includes(savedTab)) {
    sessionStorage.removeItem(rfTabStorageKey);
    const savedIndex = tabList.indexOf(savedTab);
    const triggerEl = document.querySelector(`#rfTab button[data-bs-target="#${savedTab}"]`);
    if (triggerEl) {
      new bootstrap.Tab(triggerEl).show();
      currentTabIndex = savedIndex;
      updateTabButtons();
    }
  }

  btnNextTab.addEventListener('click', function() {
    if (currentTabIndex < tabList.length - 1) {
      currentTabIndex++;
      const triggerEl = document.querySelector(`#rfTab button[data-bs-target="#${tabList[currentTabIndex]}"]`);
      bootstrap.Tab.getInstance(triggerEl) ? bootstrap.Tab.getInstance(triggerEl).show() : new bootstrap.Tab(triggerEl).show();
      updateTabButtons();
    }
  });

  btnPrevTab.addEventListener('click', function() {
    if (currentTabIndex > 0) {
      currentTabIndex--;
      const triggerEl = document.querySelector(`#rfTab button[data-bs-target="#${tabList[currentTabIndex]}"]`);
      bootstrap.Tab.getInstance(triggerEl) ? bootstrap.Tab.getInstance(triggerEl).show() : new bootstrap.Tab(triggerEl).show();
      updateTabButtons();
    }
  });

  document.querySelectorAll('#rfTab button[data-bs-toggle="tab"]').forEach((tabBtn) => {
    tabBtn.addEventListener('shown.bs.tab', function (e) {
      const targetId = e.target.getAttribute('data-bs-target').replace('#', '');
      currentTabIndex = tabList.indexOf(targetId);
      updateTabButtons();
    });
  });

  // PR Item Checkbox toggle logic
  // PR qty per line: over the RF qty turns red and disables Save; less than the RF qty (or an
  // unticked line) shows that the rest is not requested and will not be bought.
  function checkPrQty() {
    let bad = false;
    let any = false;
    document.querySelectorAll('#createPrModal .pr-qty-input').forEach(function(input) {
      const note = input.parentElement.querySelector('.pr-qty-note');
      const rfQty = parseFloat(input.dataset.rfQty) || 0;
      const fmt = (n) => n.toLocaleString('id-ID', { maximumFractionDigits: 2 });
      input.classList.remove('is-invalid');
      note.className = 'small text-end mt-1 pr-qty-note';
      if (input.disabled) {
        note.classList.add('text-muted');
        note.textContent = 'Tidak diajukan, tidak dibeli';
        return;
      }
      any = true;
      const qty = parseFloat(input.value) || 0;
      if (qty <= 0) {
        bad = true;
        input.classList.add('is-invalid');
        note.classList.add('text-danger');
        note.textContent = 'Qty harus lebih dari 0';
      } else if (qty > rfQty + 0.00001) {
        bad = true;
        input.classList.add('is-invalid');
        note.classList.add('text-danger');
        note.textContent = 'Melebihi qty RF (maks ' + fmt(rfQty) + ')';
      } else if (qty < rfQty - 0.00001) {
        note.classList.add('text-warning');
        note.textContent = 'Sisa ' + fmt(rfQty - qty) + ' tidak diajukan / tidak dibeli';
      } else {
        note.textContent = '';
      }
    });
    const btn = document.getElementById('btnCreatePr');
    if (btn) btn.disabled = bad || !any;
  }

  document.querySelectorAll('.pr-item-toggle').forEach(function(checkbox) {
    checkbox.addEventListener('change', function() {
      const row = this.closest('tr');
      const inputs = row.querySelectorAll('input[type="hidden"], input[type="number"]');
      inputs.forEach(input => {
        input.disabled = !this.checked;
      });
      checkPrQty();
    });
  });
  document.querySelectorAll('#createPrModal .pr-qty-input').forEach(function(input) {
    input.addEventListener('input', checkPrQty);
  });
  checkPrQty();

  const selectAllPr = document.getElementById('selectAllPrItems');
  if (selectAllPr) {
    selectAllPr.addEventListener('change', function() {
      document.querySelectorAll('.pr-item-toggle').forEach(cb => {
        cb.checked = this.checked;
        cb.dispatchEvent(new Event('change'));
      });
    });
  }

  // Preview Attachment Modal
  window.showAttachmentModal = function(url, filename) {
    document.getElementById('attachmentModalTitle').textContent = filename;
    document.getElementById('attachmentIframe').src = url;
    new bootstrap.Modal(document.getElementById('attachmentModal')).show();
  };

  // Live refresh: this exact RF got submitted/approved/rejected by someone
  // else while we had it open — reload so status/approval timeline stay current.
  // The active tab is saved first and restored above after reload, so the
  // user stays on whatever tab (e.g. Approval & PR) they were looking at.
  window.addEventListener('erp-live-update', function (e) {
    if (e.detail.record_type === 'request_form' && e.detail.id == {{ $rf->id }}) {
      if (e.detail.status === 'Deleted') {
        // The record is gone — reloading this same URL would just 404.
        window.location.href = "{{ route('erp.request-form.index') }}";
        return;
      }
      sessionStorage.setItem(rfTabStorageKey, tabList[currentTabIndex]);
      location.reload();
    }
  });
});
</script>
@endpush
@endsection

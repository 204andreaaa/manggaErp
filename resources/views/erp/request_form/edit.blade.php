@extends('layouts.home')

@section('title', 'Edit Request Form')

@section('content')
<style>
  .swal2-container{ z-index:20000 !important; }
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
  
  {{-- Header & Breadcrumb --}}
  <div class="d-flex align-items-center justify-content-between mb-4">
    <div>
      <h4 class="mb-1 fw-bold text-dark"><i class="bx bx-edit text-primary me-2"></i>Edit Request Form</h4>
      <div class="text-muted small">RF No: <span class="fw-bold text-primary">{{ $rf->rf_no }}</span> • Tipe: <span class="badge bg-label-primary fs-7">{{ $recordTypeLabel }}</span></div>
    </div>
    <a href="{{ route('erp.request-form.show', $rf) }}" class="btn btn-outline-secondary btn-sm">
      <i class="bx bx-arrow-back me-1"></i>Back to Detail
    </a>
  </div>

  @if($errors->any())
    <div class="alert alert-danger shadow-sm mb-4">
      <div class="fw-bold mb-1"><i class="bx bx-error-circle me-1"></i>Form belum lengkap:</div>
      <ul class="mb-0 small ps-3">
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  <form method="POST" action="{{ route('erp.request-form.update', $rf) }}" class="card shadow-sm border-0 rounded-3 overflow-hidden" id="rfCreateForm" enctype="multipart/form-data" novalidate>
    @csrf
    @method('PUT')
    <input type="hidden" name="record_type" value="{{ $recordType }}">

    {{-- Top Header Widget --}}
    <div class="card-header bg-primary bg-opacity-10 py-3 border-bottom">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
          <span class="text-uppercase fw-bold text-primary small">Nomor RF</span>
          <h4 class="mb-0 fw-extrabold text-primary">{{ $rf->rf_no }}</h4>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-primary px-3 py-2 fs-7">{{ $recordTypeLabel }}</span>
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
            <i class="bx bx-package me-2 fs-5"></i>2. Line Items (Produk) <span class="badge bg-primary rounded-pill ms-1" id="lineItemsCountBadge">{{ $rf->items->count() }}</span>
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-notes-btn" data-bs-toggle="tab" data-bs-target="#tab-notes" type="button" role="tab">
            <i class="bx bx-paperclip me-2 fs-5"></i>3. Notes & Attachments
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3 text-muted" id="tab-approval-btn" data-bs-toggle="tab" data-bs-target="#tab-approval" type="button" role="tab">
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

            @if($recordType === 'project')
              <div class="mb-3">
                <label class="form-label fw-semibold small text-uppercase text-muted">Sub Project <span class="text-danger">*</span></label>
                <select name="project_code" id="headerProjectCode" class="form-select select2" required>
                  <option value="">-- Pilih Sub Project (JSI / Apjatel) --</option>
                  @foreach($subProjects as $sp)
                    <option value="{{ $sp->sub_project_code }}" @selected(old('project_code', $rf->project_code) === $sp->sub_project_code)>
                      {{ $sp->budgetParent?->name ?? 'Mandau' }} - {{ $sp->name }} ({{ $sp->sub_project_code }})
                    </option>
                  @endforeach
                </select>
                <div class="form-text text-muted small">Pilih Sub Project (JSI atau Apjatel). Pilihan WID barang di Tab 2 akan otomatis disaring sesuai Sub Project ini.</div>
              </div>
            @else
              @include('erp.request_form.partials.department-field', [
                'selectedId' => $rf->department_id ?? $myDepartment?->id,
                'lockedName' => $rf->department_name ?? \App\Models\Department::forUser(\App\Models\User::find($rf->created_by_id))?->name,
              ])
            @endif

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Requestor</label>
                <input name="requestor" class="form-control" value="{{ old('requestor', $rf->requestor) }}">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Owner</label>
                <input name="owner" class="form-control" value="{{ old('owner', $rf->owner) }}">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Priority</label>
                <select name="priority" class="form-select">
                  @foreach(['Normal', 'High', 'Urgent', 'Low'] as $priority)
                    <option value="{{ $priority }}" @selected(old('priority', $rf->priority) === $priority)>{{ $priority }}</option>
                  @endforeach
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Date <span class="text-danger">*</span></label>
                <input type="date" name="rf_date" class="form-control" value="{{ old('rf_date', \Carbon\Carbon::parse($rf->rf_date)->format('Y-m-d')) }}" required>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">RF Type</label>
                <select name="rf_type" class="form-select">
                  <option value="">--None--</option>
                  <option value="Fixed Asset" @selected(old('rf_type', $rf->rf_type) === 'Fixed Asset')>Fixed Asset</option>
                  <option value="Non Fixed Asset" @selected(old('rf_type', $rf->rf_type) === 'Non Fixed Asset')>Non Fixed Asset</option>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold small text-uppercase text-muted">Status</label>
                <input type="text" class="form-control bg-light fw-semibold text-secondary" value="{{ $rf->status }}" readonly>
                <div class="form-text text-muted" style="font-size:11px;"><i class="bx bx-lock-alt me-1"></i>Status mengikuti alur approval sistem.</div>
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
              <textarea name="remark" class="form-control" rows="2" placeholder="Ringkasan keperluan permohonan">{{ old('remark', $rf->remark) }}</textarea>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold small text-uppercase text-muted">Long Remark (Detail Request)</label>
              <textarea name="long_remark" class="form-control" rows="3" placeholder="Rincian lengkap dan latar belakang permohonan">{{ old('long_remark', $rf->long_remark) }}</textarea>
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold small text-uppercase text-muted">Recommended Supplier</label>
              <input name="recommend_supplier" class="form-control" value="{{ old('recommend_supplier', $rf->recommend_supplier) }}" placeholder="Nama vendor / supplier rujukan">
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
            <div class="row g-3">
              @foreach($expenseTypes as $type)
                <div class="col-md-4 col-sm-6">
                  <div class="form-check">
                    <input class="form-check-input" type="radio" name="expense_type_id" value="{{ $type->id }}" id="expense_type_{{ $type->id }}" @checked((string) old('expense_type_id', $rf->expense_type_id) === (string) $type->id) @if($loop->first) required @endif>
                    <label class="form-check-label fw-medium text-secondary" for="expense_type_{{ $type->id }}">{{ $type->name }}</label>
                  </div>
                </div>
              @endforeach
              <div class="col-12">
                <div class="form-text">Pilih <b>satu</b> jenis biaya, berlaku untuk semua barang.@if($recordType === 'project') PO dari RF ini memotong Budget Plan Detail jenis ini.@endif</div>
              </div>
            </div>
          </div>
        </div>
      </div>

      {{-- ================= TAB 2: LINE ITEMS (PRODUCTS) ================= --}}
      <div class="tab-pane fade" id="tab-items" role="tabpanel">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
          <div>
            <h6 class="fw-bold text-primary mb-0"><i class="bx bx-list-plus me-1"></i>Daftar Barang / Produk (RF Line Items)</h6>
            <div class="text-muted small">Tambahkan item barang atau produk yang ingin diajukan dalam RF ini.</div>
          </div>
          <button type="button" class="btn btn-primary" id="btnOpenLineModal">
            <i class="bx bx-plus me-1"></i>Add Product / Item
          </button>
        </div>

        @php
          // date_required is cast to a date: toArray() would give a UTC ISO timestamp
          // (a day early in Asia/Jakarta), so hand the page a plain Y-m-d instead.
          $oldItems = old('items', $rf->items->map(fn ($item) => array_merge($item->toArray(), [
              'date_required' => $item->date_required?->toDateString(),
              'rental_start_date' => $item->rental_start_date?->toDateString(),
              'rental_end_date' => $item->rental_end_date?->toDateString(),
          ]))->all());
        @endphp

        <div id="lineHiddenInputs"></div>

        <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
          <table class="table table-hover align-middle mb-0" id="lineItemsTable">
            <thead class="table-light">
              <tr>
                <th style="width:5%;" class="text-center">Action</th>
                <th>Product Name</th>
                <th>WID</th>
                <th>Currency</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Unit Cost</th>
                <th class="text-end">Total Cost</th>
                <th>Date Required</th>
                <th>PIC</th>
                <th>Status</th>
                <th>Remark</th>
              </tr>
            </thead>
            <tbody id="lineItemsBody">
              <tr id="emptyLineRow">
                <td colspan="11" class="text-center text-muted py-5">
                  <i class="bx bx-package fs-1 text-muted opacity-50 mb-2"></i><br>
                  Belum ada item produk yang ditambahkan.<br>
                  <small>Klik tombol <strong>+ Add Product / Item</strong> di atas untuk menambah barang.</small>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      {{-- ================= TAB 3: NOTES & ATTACHMENTS ================= --}}
      <div class="tab-pane fade" id="tab-notes" role="tabpanel">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
          <div>
            <h6 class="fw-bold text-primary mb-0"><i class="bx bx-paperclip me-1"></i>Catatan & Lampiran Berkas (Notes & Attachments)</h6>
            <div class="text-muted small">Tambahkan catatan tambahan atau upload dokumen pendukung (PDF/Gambar).</div>
          </div>
          <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" id="btnAddNote">
              <i class="bx bx-plus me-1"></i>New Note
            </button>
            <button type="button" class="btn btn-outline-primary btn-sm" id="btnAddAttachment">
              <i class="bx bx-upload me-1"></i>Attach File
            </button>
          </div>
        </div>

        <div class="border rounded-3 p-4 bg-light min-height-200" id="notesAttachmentsContainer">
          @foreach($rf->notesAttachments->where('type', 'attachment') as $attachment)
            <div class="d-flex align-items-center gap-2 mb-2 na-item bg-white p-2 rounded border shadow-sm">
              <i class="bx bx-file text-primary fs-5"></i>
              <a href="{{ Storage::url($attachment->file_path) }}" target="_blank" class="small text-dark fw-bold text-truncate" style="max-width:250px;">{{ $attachment->file_name }}</a>
              <span class="badge bg-secondary ms-auto">Existing</span>
            </div>
          @endforeach
          <div id="naEmptyMessage" class="text-center text-muted py-5" style="{{ $rf->notesAttachments->where('type', 'attachment')->count() > 0 ? 'display:none;' : '' }}">
            <i class="bx bx-paperclip fs-1 text-muted opacity-50 mb-2"></i><br>
            Belum ada catatan atau lampiran berkas baru.<br>
            <small>Gunakan tombol di atas untuk menambah Catatan Baru atau Lampirkan Berkas.</small>
          </div>
        </div>
      </div>

      {{-- ================= TAB 4: APPROVAL & PR ================= --}}
      <div class="tab-pane fade" id="tab-approval" role="tabpanel">
        <div class="row g-4">
          {{-- Approval History (Atas) --}}
          <div class="col-12">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <h6 class="fw-bold text-danger mb-0"><i class="bx bx-check-shield me-1"></i>Approval History</h6>
            </div>
            <div class="border border-danger border-opacity-25 rounded-3 p-4 text-center text-muted bg-danger bg-opacity-10">
              <i class="bx bx-info-circle mb-2 fs-3 text-danger"></i><br>
              <strong>Approval History</strong> dapat diakses dari halaman detail Request Form.
            </div>
          </div>

          {{-- Purchase Request (PR) Status (Bawah) --}}
          <div class="col-12">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <h6 class="fw-bold text-danger mb-0"><i class="bx bx-book me-1"></i>Purchase Request (PR) Status</h6>
            </div>
            <div class="border border-danger border-opacity-25 rounded-3 p-4 text-center text-muted bg-danger bg-opacity-10">
              <i class="bx bx-info-circle mb-2 fs-3 text-danger"></i><br>
              <strong>Purchase Request (PR)</strong> dikelola dari halaman detail Request Form.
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
        <a href="{{ route('erp.request-form.show', $rf) }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="button" class="btn btn-primary" id="btnNextTab">
          Next Tab <i class="bx bx-chevron-right ms-1"></i>
        </button>
        <button type="submit" class="btn btn-success px-4" id="btnSubmitForm">
          <i class="bx bx-save me-1"></i>Update RF
        </button>
      </div>
    </div>
  </form>
</div>

{{-- Modal Add Line Item --}}
<div class="modal fade" id="modalLineItem" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content shadow-lg border-0">
      <div class="modal-header bg-primary text-white py-3">
        <h5 class="modal-title fw-bold text-white mb-0">
          <i class="bx bx-list-plus me-2"></i>RF Line Item
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <input type="hidden" id="lineId" name="id">
        <input type="hidden" id="lineProductId">
        <div class="row g-3">
          <div class="{{ $recordType === 'project' ? 'col-md-6' : 'col-md-12' }}">
            <label class="form-label fw-semibold small text-uppercase text-muted">Product / Barang <span class="text-danger">*</span></label>
            <select id="lineProductName" class="form-select select2-modal" required>
              <option value="">-- Cari & Pilih Produk --</option>
              @foreach($products as $product)
                <option value="{{ $product->name }}" data-id="{{ $product->product_code ?: $product->part_number }}" data-cost="{{ $product->buying_price }}">
                  {{ $product->name }} ({{ $product->product_code }})
                </option>
              @endforeach
            </select>
          </div>
          @if($recordType === 'project')
          <div class="col-md-6">
            <label class="form-label fw-semibold small text-uppercase text-muted">WID / Work Item <span class="text-danger">*</span></label>
            <select id="lineWid" class="form-select select2-modal" required>
              <option value="">-- Cari & Pilih WID --</option>
              @foreach($workItems as $wid)
                <option value="{{ $wid->wid_code }}">{{ $wid->wid_code }} - {{ $wid->name }} ({{ $wid->subProject?->name ?? 'SP' }})</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-12">
            <label class="form-label fw-semibold small text-uppercase text-muted">Area / Jenis Pekerjaan / Sub Jenis <span class="text-danger">*</span></label>
            <select id="lineBudgetCombo" class="form-select">
              <option value="">-- Pilih WID dulu --</option>
            </select>
            <div class="form-text">Annual Budget Plan WID ini di tahun tanggal RF. Ini yang menentukan Budget Plan Detail yang dipotong PO.</div>
          </div>
          @else
            <input type="hidden" id="lineWid" value="NON-PROJECT">
          @endif

          <div class="col-md-3">
            <label class="form-label fw-semibold small text-uppercase text-muted">Currency <span class="text-danger">*</span></label>
            <select id="lineCurrency" class="form-select">
              <option value="IDR">IDR (Rp)</option>
              <option value="USD">USD ($)</option>
              <option value="SGD">SGD (S$)</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold small text-uppercase text-muted">Qty <span class="text-danger">*</span></label>
            <input type="number" step="0.01" min="0.01" id="lineQty" class="form-control" value="1">
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold small text-uppercase text-muted">Unit Cost <span class="text-danger">*</span></label>
            <input type="number" min="0" id="lineUnitCost" class="form-control" value="0">
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold small text-uppercase text-muted">Actual Cost</label>
            <input type="number" min="0" id="lineActualCost" class="form-control" value="0">
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold small text-uppercase text-muted">Total Cost (Estimasi)</label>
            <input type="number" min="0" id="lineOriginalTotalCost" class="form-control bg-light fw-bold text-primary" value="0" readonly>
            <input type="hidden" id="lineQtyFulfilled" value="0">
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold small text-uppercase text-muted">Status</label>
            <select id="lineStatus" class="form-select">
              <option value="Requested">Requested</option>
              <option value="Ordered">Ordered</option>
              <option value="Completed">Completed</option>
              <option value="Cancelled">Cancelled</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label fw-semibold small text-uppercase text-muted">Date Required</label>
            <input type="date" id="lineDateRequired" class="form-control" value="{{ old('rf_date', \Carbon\Carbon::parse($rf->rf_date)->format('Y-m-d')) }}">
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold small text-uppercase text-muted">PIC Pengaju / Penanggung Jawab</label>
            <select id="linePic" class="form-select select2-modal">
              <option value="">-- Cari & Pilih PIC --</option>
              @foreach($users as $user)
                <option value="{{ $user->name }}">{{ $user->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-md-6 d-flex align-items-center mt-4">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" id="lineWithinBudget" value="1" checked>
              <label class="form-check-label fw-semibold text-success" for="lineWithinBudget">
                <i class="bx bx-check-shield me-1"></i>Within Budget
              </label>
            </div>
          </div>

          <div class="col-12"><hr class="my-1"></div>
          <div class="col-md-5">
            <label class="form-label fw-semibold small text-uppercase text-muted">Kendaraan (Plat)</label>
            <select id="lineVehicle" class="form-select select2-modal">
              <option value="">-- Bukan untuk kendaraan --</option>
              @foreach($vehicles as $vehicle)
                <option value="{{ $vehicle->id }}" data-ownership="{{ $vehicle->ownership }}">{{ $vehicle->plate_number }} · {{ $vehicle->ownership }}{{ $vehicle->brand ? ' · '.trim($vehicle->brand.' '.$vehicle->model) : '' }}</option>
              @endforeach
            </select>
            <div class="form-text">Isi bila item ini sewa, servis atau biaya lain sebuah kendaraan.</div>
          </div>
          <div class="col-md-3 line-vehicle-only d-none">
            <label class="form-label fw-semibold small text-uppercase text-muted">Jenis Biaya <span class="text-danger">*</span></label>
            <select id="lineVehicleCostType" class="form-select">
              <option value="">-- Pilih --</option>
              @foreach(\App\Models\Erp\Vehicle::COST_TYPES as $costType)<option value="{{ $costType }}">{{ $costType }}</option>@endforeach
            </select>
          </div>
          <div class="col-md-2 line-rent-only d-none">
            <label class="form-label fw-semibold small text-uppercase text-muted">Sewa Mulai <span class="text-danger">*</span></label>
            <input type="date" id="lineRentalStart" class="form-control">
          </div>
          <div class="col-md-2 line-rent-only d-none">
            <label class="form-label fw-semibold small text-uppercase text-muted">Sewa Selesai <span class="text-danger">*</span></label>
            <input type="date" id="lineRentalEnd" class="form-control">
          </div>

          <div class="col-12">
            <label class="form-label fw-semibold small text-uppercase text-muted">Remark / Catatan Tambahan Barang</label>
            <textarea id="lineRemark" class="form-control" rows="2" placeholder="Catatan spesifikasi, keperluan, atau detail lainnya..."></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer border-top bg-light py-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnSaveLineItem">
          <i class="bx bx-save me-1"></i>Save Product
        </button>
      </div>
    </div>
  </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const initialItems = @json($oldItems);
  // Pre-fill the table with the RF's existing lines (or with old() input after a
  // failed validation redirect). Each existing line keeps its `id` so update()
  // edits it in place instead of deleting and recreating it; lines added in this
  // session have no id and are created as new. Fields are normalized to strings
  // the same way collectModalItem() does.
  const lineItems = (Array.isArray(initialItems) ? initialItems : Object.values(initialItems || {})).map((item) => {
    const line = {};
    if (item.id) line.id = String(item.id);
    return Object.assign(line, {
      product_name: item.product_name ?? '',
      product_id_text: item.product_id_text ?? '',
      wid: item.wid ?? '',
      area: item.area ?? '',
      work_type: item.work_type ?? '',
      work_subtype: item.work_subtype ?? '',
      currency: item.currency ?? 'IDR',
      status: item.status ?? 'Requested',
      qty: String(item.qty ?? '1'),
      qty_fulfilled: String(item.qty_fulfilled ?? '0'),
      unit_cost: String(item.unit_cost ?? '0'),
      original_total_cost: String(item.original_total_cost ?? '0'),
      actual_cost: String(item.actual_cost ?? '0'),
      date_required: item.date_required ? String(item.date_required).substring(0, 10) : '',
      pic: item.pic ?? '',
      within_budget: (item.within_budget && item.within_budget !== '0') ? '1' : '0',
      remark: item.remark ?? '',
      vehicle_id: item.vehicle_id ? String(item.vehicle_id) : '',
      vehicle_cost_type: item.vehicle_cost_type ?? '',
      rental_start_date: item.rental_start_date ? String(item.rental_start_date).substring(0, 10) : '',
      rental_end_date: item.rental_end_date ? String(item.rental_end_date).substring(0, 10) : '',
    });
  });
  const body = document.getElementById('lineItemsBody');
  const emptyRow = document.getElementById('emptyLineRow');
  const hiddenInputs = document.getElementById('lineHiddenInputs');
  const modalEl = document.getElementById('modalLineItem');
  const lineModal = new bootstrap.Modal(modalEl);
  const lineItemsCountBadge = document.getElementById('lineItemsCountBadge');

  // Tab Navigation JS
  const tabList = ['tab-general', 'tab-items', 'tab-notes', 'tab-approval'];
  let currentTabIndex = 0;

  const btnPrevTab = document.getElementById('btnPrevTab');
  const btnNextTab = document.getElementById('btnNextTab');

  function updateTabButtons() {
    btnPrevTab.style.visibility = currentTabIndex === 0 ? 'hidden' : 'visible';
    btnNextTab.style.display = currentTabIndex === tabList.length - 1 ? 'none' : 'inline-flex';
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

  const fields = {
    product_name: document.getElementById('lineProductName'),
    product_id_text: document.getElementById('lineProductId'),
    wid: document.getElementById('lineWid'),
    currency: document.getElementById('lineCurrency'),
    status: document.getElementById('lineStatus'),
    qty: document.getElementById('lineQty'),
    qty_fulfilled: document.getElementById('lineQtyFulfilled'),
    unit_cost: document.getElementById('lineUnitCost'),
    original_total_cost: document.getElementById('lineOriginalTotalCost'),
    actual_cost: document.getElementById('lineActualCost'),
    date_required: document.getElementById('lineDateRequired'),
    pic: document.getElementById('linePic'),
    within_budget: document.getElementById('lineWithinBudget'),
    remark: document.getElementById('lineRemark'),
  };

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#039;',
    }[char]));
  }

  function formatNumber(value) {
    return new Intl.NumberFormat('id-ID').format(Number(value || 0));
  }

  const allWidList = {!! json_encode($workItems->map(function($w) {
    return [
      'wid_code' => $w->wid_code,
      'name' => $w->name,
      'sp_code' => $w->subProject?->sub_project_code ?? '',
      'sp_name' => $w->subProject?->name ?? '',
    ];
  })->values()) !!};

  function populateFilteredWid(selectedSpCode) {
    if ('{{ $recordType }}' !== 'project') return;
    const $wid = $('#lineWid');
    if (!$wid.is('select')) return;

    $wid.empty().append('<option value="">-- Cari & Pilih WID --</option>');

    const matched = selectedSpCode 
      ? allWidList.filter(w => w.sp_code === selectedSpCode)
      : allWidList;

    matched.forEach(w => {
      $wid.append(new Option(`${w.wid_code} - ${w.name} (${w.sp_name || w.sp_code})`, w.wid_code));
    });

    if (matched.length > 0) {
      $wid.val(matched[0].wid_code).trigger('change');
    } else {
      $wid.val('').trigger('change');
    }
  }

  // Annual Plan combinations (area / work type / subtype) per WID and year
  const budgetCombos = @json($budgetCombos);
  function rfYear() {
    const d = document.querySelector('[name="rf_date"]').value;
    return d ? Number(d.substring(0, 4)) : new Date().getFullYear();
  }
  function populateBudgetCombos() {
    const sel = document.getElementById('lineBudgetCombo');
    if (!sel) return;
    const wid = $('#lineWid').val() || '';
    const year = rfYear();
    const list = budgetCombos.filter((c) => c.wid === wid && c.year === year);
    sel.innerHTML = '';
    if (!wid) { sel.append(new Option('-- Pilih WID dulu --', '')); return; }
    if (!list.length) { sel.append(new Option(`WID ini belum punya Annual Budget Plan tahun ${year}`, '')); return; }
    if (list.length > 1) sel.append(new Option('-- Pilih Area / Jenis Pekerjaan --', ''));
    list.forEach((c) => sel.append(new Option(
      [c.area, c.work_type, c.work_subtype].filter(Boolean).join(' / '),
      JSON.stringify([c.area, c.work_type, c.work_subtype || ''])
    )));
  }
  function selectedBudgetCombo() {
    const sel = document.getElementById('lineBudgetCombo');
    let combo = null;
    try { combo = sel && sel.value ? JSON.parse(sel.value) : null; } catch (e) { combo = null; }
    combo = combo || ['', '', ''];
    return { area: combo[0] || '', work_type: combo[1] || '', work_subtype: combo[2] || '' };
  }
  $('#lineWid').on('change', populateBudgetCombos);

  $('#headerProjectCode').on('change', function () {
    const sp = $(this).val();
    populateFilteredWid(sp);
  });

  function resetModal() {
    $('#lineProductName').val('').trigger('change');
    if (document.getElementById('lineProductId')) document.getElementById('lineProductId').value = '';
    if ('{{ $recordType }}' === 'project' && $('#lineWid').is('select')) {
      $('#lineWid').val('').trigger('change');
    }

    fields.currency.value = 'IDR';
    fields.status.value = 'Requested';
    fields.qty.value = '1';
    fields.qty_fulfilled.value = '0';
    fields.unit_cost.value = '0';
    fields.original_total_cost.value = '0';
    fields.actual_cost.value = '0';
    fields.date_required.value = document.querySelector('[name="rf_date"]').value || '{{ now()->toDateString() }}';
    $('#linePic').val('').trigger('change');
    fields.within_budget.checked = true;
    fields.remark.value = '';
    $('#lineVehicle').val('').trigger('change');
    document.getElementById('lineVehicleCostType').value = '';
    document.getElementById('lineRentalStart').value = '';
    document.getElementById('lineRentalEnd').value = '';
    syncVehicleFields();
  }

  // Vehicle on a line: the cost type shows once a plate is picked, the rent period only for "Sewa",
  // and "Sewa" only for a rented vehicle.
  const vehiclePlates = {!! json_encode((object) $vehicles->pluck('plate_number', 'id')->all(), JSON_HEX_TAG) !!};
  function syncVehicleFields() {
    const opt = $('#lineVehicle').find(':selected');
    const hasVehicle = !!$('#lineVehicle').val();
    const isRent = opt.data('ownership') === 'Rent';
    const costType = document.getElementById('lineVehicleCostType');
    const sewa = costType.querySelector('option[value="Sewa"]');
    if (sewa) sewa.disabled = hasVehicle && !isRent;
    if (!hasVehicle || (costType.value === 'Sewa' && !isRent)) costType.value = '';
    document.querySelectorAll('.line-vehicle-only').forEach((el) => el.classList.toggle('d-none', !hasVehicle));
    document.querySelectorAll('.line-rent-only').forEach((el) => el.classList.toggle('d-none', costType.value !== 'Sewa'));
  }
  $('#lineVehicle').on('change', syncVehicleFields);
  document.getElementById('lineVehicleCostType').addEventListener('change', syncVehicleFields);

  function syncOriginalTotal() {
    const qty = Number(fields.qty.value || 0);
    const unitCost = Number(fields.unit_cost.value || 0);
    const actualCost = Number(fields.actual_cost.value || 0);
    const effectiveCost = actualCost > 0 ? actualCost : unitCost;

    if (unitCost > 0 && actualCost === 0) {
      fields.actual_cost.value = unitCost;
    }
    if (actualCost > 0 && unitCost === 0) {
      fields.unit_cost.value = actualCost;
    }

    fields.original_total_cost.value = Math.round(qty * effectiveCost);
  }

  fields.qty.addEventListener('input', syncOriginalTotal);
  fields.unit_cost.addEventListener('input', syncOriginalTotal);
  fields.actual_cost.addEventListener('input', syncOriginalTotal);

  function collectModalItem() {
    syncOriginalTotal();

    const prodSelect = $('#lineProductName');
    const prodVal = prodSelect.val() || '';
    const widVal = $('#lineWid').val() || '';
    const picVal = $('#linePic').val() || '';

    return {
      id: (document.getElementById('lineId').value || '').trim(),
      product_name: prodVal.trim(),
      product_id_text: (document.getElementById('lineProductId').value || '').trim(),
      wid: widVal.trim(),
      ...selectedBudgetCombo(),
      currency: fields.currency.value,
      status: fields.status.value,
      qty: fields.qty.value || '1',
      qty_fulfilled: fields.qty_fulfilled.value || '0',
      unit_cost: fields.unit_cost.value || '0',
      original_total_cost: fields.original_total_cost.value || '0',
      actual_cost: fields.actual_cost.value || '0',
      date_required: fields.date_required.value,
      pic: picVal.trim(),
      within_budget: fields.within_budget.checked ? '1' : '0',
      remark: fields.remark.value.trim(),
      vehicle_id: $('#lineVehicle').val() || '',
      vehicle_cost_type: $('#lineVehicle').val() ? document.getElementById('lineVehicleCostType').value : '',
      rental_start_date: document.getElementById('lineVehicleCostType').value === 'Sewa' ? document.getElementById('lineRentalStart').value : '',
      rental_end_date: document.getElementById('lineVehicleCostType').value === 'Sewa' ? document.getElementById('lineRentalEnd').value : '',
    };
  }

  function renderHiddenInputs() {
    hiddenInputs.innerHTML = lineItems.map((item, index) => Object.entries(item).map(([key, value]) => (
      `<input type="hidden" name="items[${index}][${key}]" value="${escapeHtml(value)}">`
    )).join('')).join('');
  }

  function renderTable() {
    emptyRow.classList.toggle('d-none', lineItems.length > 0);
    body.querySelectorAll('tr[data-line-index]').forEach((row) => row.remove());
    if (lineItemsCountBadge) lineItemsCountBadge.textContent = lineItems.length;

    lineItems.forEach((item, index) => {
      const row = document.createElement('tr');
      row.dataset.lineIndex = index;
      row.innerHTML = `
        <td class="text-center text-nowrap">
          <button type="button" class="btn btn-sm btn-outline-primary btn-edit-line" data-index="${index}" title="Edit Item">
            <i class="bx bx-edit-alt"></i>
          </button>
          <button type="button" class="btn btn-sm btn-outline-danger btn-remove-line" data-index="${index}" title="Remove Item">
            <i class="bx bx-trash"></i>
          </button>
        </td>
        <td class="fw-bold text-dark">${escapeHtml(item.product_name)}${item.vehicle_id ? `<div class="small fw-normal mt-1"><span class="badge bg-label-dark"><i class="bx bx-car me-1"></i>${escapeHtml(vehiclePlates[item.vehicle_id] || 'Kendaraan')} · ${escapeHtml(item.vehicle_cost_type)}</span>${item.vehicle_cost_type === 'Sewa' ? ` <span class="text-muted">${escapeHtml(item.rental_start_date)} s/d ${escapeHtml(item.rental_end_date)}</span>` : ''}</div>` : ''}</td>
        <td><span class="badge bg-label-primary fw-semibold">${escapeHtml(item.wid || '-')}</span>${item.area ? `<div class="small text-muted mt-1">${escapeHtml([item.area, item.work_type, item.work_subtype].filter(Boolean).join(' / '))}</div>` : ''}</td>
        <td>${escapeHtml(item.currency)}</td>
        <td class="text-end fw-semibold">${formatNumber(item.qty)}</td>
        <td class="text-end">${escapeHtml(item.currency)} ${formatNumber(item.unit_cost)}</td>
        <td class="text-end fw-bold text-primary">${escapeHtml(item.currency)} ${formatNumber(item.original_total_cost)}</td>
        <td>${escapeHtml(item.date_required || '-')}</td>
        <td>${escapeHtml(item.pic || '-')}</td>
        <td><span class="badge bg-label-info">${escapeHtml(item.status)}</span></td>
        <td>${escapeHtml(item.remark || '-')}</td>
      `;
      body.appendChild(row);
    });

    renderHiddenInputs();
  }

  renderTable();

  $('#lineProductName').on('change', function () {
    const opt = $(this).find(':selected');
    if (opt.length && opt.val()) {
      if (opt.data('id')) document.getElementById('lineProductId').value = opt.data('id');
      if (opt.data('cost')) {
        document.getElementById('lineUnitCost').value = opt.data('cost');
        document.getElementById('lineActualCost').value = opt.data('cost');
        syncOriginalTotal();
      }
    }
  });

  document.getElementById('btnOpenLineModal').addEventListener('click', function () {
    const selectedSp = $('#headerProjectCode').val();
    if (!selectedSp && '{{ $recordType }}' === 'project') {
      Swal.fire({
        icon: 'warning',
        title: 'Pilih Sub Project Terlebih Dahulu',
        text: 'Silakan pilih Sub Project (JSI atau Apjatel) pada Tab 1 agar WID barang dapat disaring secara tepat.',
        confirmButtonText: 'Ke Tab 1'
      }).then(() => {
        const firstTab = new bootstrap.Tab(document.querySelector('#rfTab button[data-bs-target="#tab-general"]'));
        firstTab.show();
      });
      return;
    }
    editingIndex = null;
    resetModal();
    if (document.getElementById('lineId')) document.getElementById('lineId').value = '';
    if ('{{ $recordType }}' === 'project') {
      populateFilteredWid(selectedSp);
    }
    lineModal.show();
  });

  // Edit a line already in the table: the modal opens with its values; Save replaces it
  // (an existing line keeps its id, so the server updates it in place).
  let editingIndex = null;
  function ensureOption(selectEl, value, label) {
    if (!selectEl || !value) return;
    if (!Array.from(selectEl.options).some((o) => o.value === value)) {
      selectEl.add(new Option(label || value, value));
    }
  }
  function openEditLine(index) {
    const item = lineItems[index];
    if (!item) return;
    editingIndex = index;
    resetModal();
    if (document.getElementById('lineId')) document.getElementById('lineId').value = item.id || '';

    const product = document.getElementById('lineProductName');
    ensureOption(product, item.product_name);
    $(product).val(item.product_name).trigger('change'); // fills code/cost from the catalog...
    document.getElementById('lineProductId').value = item.product_id_text || '';

    if ('{{ $recordType }}' === 'project' && $('#lineWid').is('select')) {
      populateFilteredWid($('#headerProjectCode').val());
      ensureOption(document.getElementById('lineWid'), item.wid);
      $('#lineWid').val(item.wid).trigger('change'); // rebuilds the area / work type choices
      const combo = document.getElementById('lineBudgetCombo');
      if (combo && item.area) {
        const value = JSON.stringify([item.area, item.work_type, item.work_subtype || '']);
        ensureOption(combo, value, [item.area, item.work_type, item.work_subtype].filter(Boolean).join(' / '));
        combo.value = value;
      }
    }

    // ...then the line's own values win
    fields.currency.value = item.currency || 'IDR';
    fields.status.value = item.status || 'Requested';
    fields.qty.value = item.qty;
    fields.qty_fulfilled.value = item.qty_fulfilled || '0';
    fields.unit_cost.value = item.unit_cost;
    fields.actual_cost.value = item.actual_cost;
    fields.original_total_cost.value = item.original_total_cost;
    fields.date_required.value = item.date_required || '';
    ensureOption(document.getElementById('linePic'), item.pic);
    $('#linePic').val(item.pic || '').trigger('change');
    fields.within_budget.checked = item.within_budget === '1';
    fields.remark.value = item.remark || '';
    $('#lineVehicle').val(item.vehicle_id || '').trigger('change');
    document.getElementById('lineVehicleCostType').value = item.vehicle_cost_type || '';
    syncVehicleFields();
    document.getElementById('lineRentalStart').value = item.rental_start_date || '';
    document.getElementById('lineRentalEnd').value = item.rental_end_date || '';
    lineModal.show();
  }

  document.getElementById('btnSaveLineItem').addEventListener('click', function () {
    const item = collectModalItem();

    if (!item.product_name) {
      Swal.fire({ icon: 'warning', title: 'Product / Barang wajib dipilih!' });
      return;
    }
    if (!item.wid && '{{ $recordType }}' === 'project') {
      Swal.fire({ icon: 'warning', title: 'WID / Work Item wajib dipilih!' });
      return;
    }
    if (!item.area && '{{ $recordType }}' === 'project') {
      Swal.fire({ icon: 'warning', title: 'Area / Jenis Pekerjaan wajib dipilih!', text: 'Kalau pilihannya kosong, Annual Budget Plan WID ini untuk tahun tanggal RF belum dibuat.' });
      return;
    }
    if (Number(item.qty) <= 0 || Number(item.unit_cost) < 0) {
      Swal.fire({ icon: 'warning', title: 'Qty dan Unit Cost belum valid!' });
      return;
    }
    if (item.vehicle_id && !item.vehicle_cost_type) {
      Swal.fire({ icon: 'warning', title: 'Jenis biaya kendaraan wajib dipilih!', text: 'Sewa, Servis atau Lainnya.' });
      return;
    }
    if (item.vehicle_cost_type === 'Sewa' && (!item.rental_start_date || !item.rental_end_date || item.rental_end_date < item.rental_start_date)) {
      Swal.fire({ icon: 'warning', title: 'Periode sewa belum valid!', text: 'Isi tanggal mulai dan selesai sewa (selesai tidak boleh sebelum mulai).' });
      return;
    }

    if (editingIndex !== null && lineItems[editingIndex]) {
      if (lineItems[editingIndex].id && !item.id) item.id = lineItems[editingIndex].id;
      lineItems[editingIndex] = item;
    } else {
      lineItems.push(item);
    }
    editingIndex = null;
    renderTable();
    lineModal.hide();
  });

  body.addEventListener('click', function (e) {
    const editBtn = e.target.closest('.btn-edit-line');
    if (editBtn) {
      openEditLine(Number(editBtn.dataset.index));
      return;
    }
    const btn = e.target.closest('.btn-remove-line');
    if (!btn) return;
    editingIndex = null;
    const index = Number(btn.dataset.index);
    lineItems.splice(index, 1);
    renderTable();
  });

  // Tab 3 Approval Script
  const approvalsContainer = document.getElementById('approvalsContainer');
  const emptyApprovals = document.getElementById('emptyApprovalsMessage');
  const btnAddApproval = document.getElementById('btnAddApproval');

  if (btnAddApproval) {
    btnAddApproval.addEventListener('click', function() {
      if (emptyApprovals) emptyApprovals.style.display = 'none';
      const count = approvalsContainer.querySelectorAll('.approval-row').length;
      const row = document.createElement('div');
      row.className = 'approval-row row g-2 align-items-center mb-3 p-3 border rounded-3 bg-light position-relative';
      row.innerHTML = `
        <div class="col-md-3">
          <label class="form-label small fw-semibold text-muted">Role Approver</label>
          <select name="approvals[${count}][role_id]" class="form-select form-select-sm">
            <option value="">-- Select Role --</option>
            <option value="1">Super Admin</option>
            <option value="4">Head of Procurement</option>
            <option value="6">Finance Manager</option>
            <option value="7">CEO</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold text-muted">Specific User (Optional)</label>
          <select name="approvals[${count}][user_id]" class="form-select form-select-sm">
            <option value="">-- All in Role --</option>
            @foreach($users as $user)
              <option value="{{ $user->id }}">{{ $user->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold text-muted">Note</label>
          <input type="text" name="approvals[${count}][notes]" class="form-control form-control-sm" placeholder="Catatan approval...">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-semibold text-muted">Approval Order</label>
          <input type="number" name="approvals[${count}][order]" class="form-control form-control-sm" value="${count + 1}" min="1">
        </div>
        <div class="col-md-1 d-flex align-items-end">
          <button type="button" class="btn btn-sm btn-outline-danger btn-remove-approval w-100" title="Remove">
            <i class="bx bx-trash"></i>
          </button>
        </div>
      `;
      approvalsContainer.appendChild(row);
    });
  }

  if (approvalsContainer) {
    approvalsContainer.addEventListener('click', function(e) {
      const btn = e.target.closest('.btn-remove-approval');
      if (btn) {
        btn.closest('.approval-row').remove();
        if (approvalsContainer.querySelectorAll('.approval-row').length === 0 && emptyApprovals) {
          emptyApprovals.style.display = 'block';
        }
      }
    });
  }

  // Notes & Attachments JS
  const naContainer = document.getElementById('notesAttachmentsContainer');
  const naEmptyMsg = document.getElementById('naEmptyMessage');

  document.getElementById('btnAddNote').addEventListener('click', function() {
    if (naEmptyMsg) naEmptyMsg.style.display = 'none';
    const wrapper = document.createElement('div');
    wrapper.className = 'd-flex align-items-start gap-2 mb-2 na-item';
    wrapper.innerHTML = `
      <textarea name="notes[]" class="form-control form-control-sm" rows="2" placeholder="Tulis catatan..."></textarea>
      <button type="button" class="btn btn-sm btn-outline-danger btn-remove-na"><i class="bx bx-trash"></i></button>
    `;
    naContainer.appendChild(wrapper);
  });

  document.getElementById('btnAddAttachment').addEventListener('click', function() {
    if (naEmptyMsg) naEmptyMsg.style.display = 'none';
    const wrapper = document.createElement('div');
    wrapper.className = 'card border p-3 mb-3 na-item bg-white shadow-sm rounded-3';
    wrapper.innerHTML = `
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="fw-bold small text-primary"><i class="bx bx-paperclip me-1"></i>Lampiran Berkas (Attachment)</span>
        <button type="button" class="btn btn-xs btn-outline-danger btn-remove-na"><i class="bx bx-trash me-1"></i>Hapus</button>
      </div>
      <div class="paste-dropzone p-2">
        <input type="file" name="attachments[]" class="d-none paste-file-input" accept=".jpg,.jpeg,.png,.pdf">
        <div class="dropzone-idle py-1">
          <i class="bx bx-cloud-upload dropzone-icon text-primary fs-3 mb-0"></i>
          <div class="fw-semibold text-dark fs-7">Klik untuk Browse File atau <span class="badge bg-primary bg-opacity-10 text-primary px-2 py-0.5"><i class="bx bx-paste me-1"></i>Ctrl + V</span> Paste Screenshot</div>
          <div class="text-muted small" style="font-size: 0.72rem;">JPG, JPEG, PNG, PDF (Maks 10MB)</div>
        </div>
        <div class="dropzone-preview d-none text-start"></div>
      </div>
    `;
    naContainer.appendChild(wrapper);
    if (window.initAllPasteDropzones) window.initAllPasteDropzones();
  });

  naContainer.addEventListener('click', function(e) {
    const btn = e.target.closest('.btn-remove-na');
    if (btn) {
      btn.closest('.na-item').remove();
      if (naContainer.querySelectorAll('.na-item').length === 0 && naEmptyMsg) {
        naEmptyMsg.style.display = 'block';
      }
    }
  });

  // Handle Form Submit with Tab Validation
  $('#rfCreateForm').on('submit', function (e) {
    if ('{{ $recordType }}' === 'project') {
      const sp = $('#headerProjectCode').val();
      if (!sp) {
        e.preventDefault();
        Swal.fire({
          icon: 'warning',
          title: 'Sub Project Belum Dipilih',
          text: 'Harap pilih Sub Project (JSI atau Apjatel) pada Tab 1.'
        }).then(() => {
          new bootstrap.Tab(document.querySelector('#rfTab button[data-bs-target="#tab-general"]')).show();
        });
        return false;
      }
    }

    if (lineItems.length === 0) {
      e.preventDefault();
      Swal.fire({
        icon: 'warning',
        title: 'Barang Belum Ditambahkan',
        text: 'Harap tambahkan minimal 1 item barang di Tab 2 (Line Items) sebelum menyimpan RF.'
      }).then(() => {
        new bootstrap.Tab(document.querySelector('#rfTab button[data-bs-target="#tab-items"]')).show();
      });
      return false;
    }
  });

  // Initialize Select2 in main page
  $('.select2').each(function () {
    $(this).select2({
      theme: 'bootstrap-5',
      width: '100%'
    });
  });

  // Initialize Select2 inside modal with search & dropdownParent
  $('#modalLineItem').on('shown.bs.modal', function () {
    $('#lineProductName').select2({
      theme: 'bootstrap-5',
      dropdownParent: $('#modalLineItem'),
      placeholder: '-- Cari & Pilih Produk --',
      width: '100%'
    });
    if ('{{ $recordType }}' === 'project' && $('#lineWid').is('select')) {
      $('#lineWid').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#modalLineItem'),
        placeholder: '-- Cari & Pilih WID --',
        width: '100%'
      });
    }
    $('#lineVehicle').select2({
      theme: 'bootstrap-5',
      dropdownParent: $('#modalLineItem'),
      placeholder: '-- Bukan untuk kendaraan --',
      allowClear: true,
      width: '100%'
    });
    $('#linePic').select2({
      theme: 'bootstrap-5',
      dropdownParent: $('#modalLineItem'),
      placeholder: '-- Cari & Pilih PIC --',
      width: '100%'
    });
  });
});
</script>
@endpush
@endsection

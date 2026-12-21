@extends('layouts.home')

@section('title', 'PO Detail: ' . $purchaseOrder->po_no)

@section('content')
<style>
  .swal2-container{ z-index:20000 !important; }
  .po-nav-tabs .nav-link {
    color: #64748b;
    border: none;
    border-bottom: 3px solid transparent;
    border-radius: 0;
    font-weight: 500;
    transition: all 0.2s ease;
  }
  .po-nav-tabs .nav-link:hover {
    color: #4f46e5;
    background: #f8fafc;
  }
  .po-nav-tabs .nav-link.active {
    color: #4f46e5 !important;
    background: #ffffff !important;
    border-bottom-color: #4f46e5 !important;
    font-weight: 700 !important;
  }
</style>

<div class="container-xxl flex-grow-1 container-p-y">
  
  {{-- Flash Alerts --}}
  @if(session('success'))
    <div class="alert alert-success alert-dismissible shadow-sm border-0 mb-4" role="alert">
      <div class="d-flex align-items-center">
        <i class="bx bx-check-circle me-2 fs-4"></i>
        <div>{{ session('success') }}</div>
      </div>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  @endif

  @if(session('error'))
    <div class="alert alert-danger alert-dismissible shadow-sm border-0 mb-4" role="alert">
      <div class="d-flex align-items-center">
        <i class="bx bx-error-circle me-2 fs-4"></i>
        <div>{{ session('error') }}</div>
      </div>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  @endif

  {{-- Page Title & Toolbar --}}
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <div>
      <h4 class="mb-1 fw-bold text-dark"><i class="bx bx-cart text-primary me-2"></i>Purchase Order Detail</h4>
      <div class="text-muted small">
        PO No: <span class="fw-bold text-dark me-2">{{ $purchaseOrder->po_no }}</span>
        @if($purchaseOrder->revision_no > 0)
          <span class="badge bg-label-warning me-2" title="PO ini sudah direvisi setelah diajukan">Rev {{ $purchaseOrder->revision_no }}</span>
        @endif
        Reference RF: 
        <a href="{{ route('erp.request-form.show', $purchaseOrder->requestForm) }}" class="badge bg-label-primary fs-7 text-decoration-none">
          {{ $purchaseOrder->requestForm->rf_no }}
        </a>
      </div>
    </div>

    {{-- Action Buttons --}}
    <div class="d-flex align-items-center flex-wrap gap-2">
      <a href="{{ route('erp.procurement.dashboard') }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
        <i class="bx bx-arrow-back me-1"></i>Dashboard
      </a>

      <a href="{{ route('erp.purchase-orders.print', $purchaseOrder) }}" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-3">
        <i class="bx bx-printer me-1"></i>Print PO
      </a>

      {{-- Edit: Draft / Rejected, and also after submit (Submitted / Approved / Completed) as a revision --}}
      @if(in_array($purchaseOrder->status, ['Draft', 'Rejected', 'Submitted', 'Approved', 'Completed'], true) && auth()->user()->hasPermission('purchase_orders.update'))
        <a href="{{ route('erp.purchase-orders.edit', $purchaseOrder) }}" class="btn btn-outline-warning btn-sm rounded-pill px-3">
          <i class="bx bx-edit me-1"></i>{{ in_array($purchaseOrder->status, ['Draft', 'Rejected'], true) ? 'Edit' : 'Edit / Revisi' }}
        </a>
      @endif

      @if(auth()->user()->hasRole('superadmin'))
        @if($purchaseOrder->status !== 'Draft')
          <form action="{{ route('erp.purchase-orders.unlock', $purchaseOrder) }}" method="POST" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin meng-unlock PO ini?\n\nStatus PO akan dikembalikan menjadi Draft, dan approval/verifikasi akan direset agar dapat diajukan ulang.');">
            @csrf
            <button type="submit" class="btn btn-outline-warning btn-sm rounded-pill px-3 shadow-sm">
              <i class="bx bx-lock-open-alt me-1"></i>Unlock PO
            </button>
          </form>
        @endif

        {{-- only a Draft that never went to approval can be deleted; anything else is cancelled --}}
        @unless($purchaseOrder->deleteBlockReason())
        <form action="{{ route('erp.purchase-orders.destroy', $purchaseOrder) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus PO Draft {{ $purchaseOrder->po_no }}?\n\nPO dan {{ $purchaseOrder->items->count() }} item-nya dihapus permanen, barang di RF kembali menjadi \'Requested\'.');">
          @csrf
          @method('DELETE')
          <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">
            <i class="bx bx-trash me-1"></i>Delete
          </button>
        </form>
        @endunless

        @php $cancelBlockReason = $purchaseOrder->status === 'Cancelled' ? null : $purchaseOrder->cancelBlockReason(); @endphp
        @if($cancelBlockReason && !in_array($purchaseOrder->status, ['Cancelled', 'Rejected']))
        <span class="d-inline-block" tabindex="0" data-bs-toggle="tooltip" title="{{ $cancelBlockReason }}">
          <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-3" disabled>
            <i class="bx bx-x-circle me-1"></i>Cancel PO
          </button>
        </span>
        @elseif(!in_array($purchaseOrder->status, ['Cancelled', 'Rejected']))
        <form action="{{ route('erp.purchase-orders.cancel', $purchaseOrder) }}" method="POST" class="d-inline" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan PO ini? \n\nBudget Plan Detail yang dipesan / dipakai PO ini otomatis kembali.');">
          @csrf
          <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">
            <i class="bx bx-x-circle me-1"></i>Cancel PO
          </button>
        </form>
        @endif
      @endif

      {{-- Verification & Submit Buttons --}}
      @php
        $poVerifConfig = \App\Models\Erp\ErpApprovalConfig::where('record_type', 'po_verification')->first();
        $isVerificationActive = (bool) $poVerifConfig;
        $canVerifyPo = false;
        if (auth()->user()->hasRole('superadmin')) {
            $canVerifyPo = true;
        } elseif ($poVerifConfig) {
            if ($poVerifConfig->user_id && auth()->id() == $poVerifConfig->user_id) {
                $canVerifyPo = true;
            } elseif ($poVerifConfig->role_id && $poVerifConfig->role && auth()->user()->hasRole($poVerifConfig->role->slug)) {
                $canVerifyPo = true;
            }
        }
      @endphp

      @if($purchaseOrder->verified_by_id)
        <span class="badge bg-success px-3 py-2 fs-7" title="Verified by {{ $purchaseOrder->verifiedBy?->name ?? 'User' }} on {{ $purchaseOrder->verification_timestamp }}"><i class="bx bx-check-double me-1"></i>Verified</span>
      @elseif($isVerificationActive && $canVerifyPo)
        <form action="{{ route('erp.purchase-orders.verify', $purchaseOrder) }}" method="POST" class="d-inline">
          @csrf
          <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3 shadow-sm">
            <i class="bx bx-check-shield me-1"></i>Verify PO
          </button>
        </form>
      @endif

      {{-- Submit for Approval Button (Procurement / Admin only) --}}
      @php
        $canSubmitPo = in_array($purchaseOrder->status, ['Draft', 'Rejected'], true) && auth()->user()->hasPermission('purchase_orders.submit');
        $isReadyToSubmit = !$isVerificationActive || (bool) $purchaseOrder->verified_by_id;
      @endphp
      @if($canSubmitPo)
        @php
          $verifierName = $poVerifConfig?->user?->name ?? 'Verifikator PO';
        @endphp
        @if($isReadyToSubmit)
          <form action="{{ route('erp.purchase-orders.submit', $purchaseOrder) }}" method="POST" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-success btn-sm rounded-pill px-3">
              <i class="bx bx-paper-plane me-1"></i>{{ $purchaseOrder->status === 'Rejected' ? 'Ajukan Ulang' : 'Submit for Approval' }}
            </button>
          </form>
        @else
          <button type="button" class="btn btn-secondary btn-sm rounded-pill px-3 opacity-75" onclick="Swal.fire({icon: 'warning', title: 'Verifikasi Dibutuhkan', text: {!! js_attr('PO harus diverifikasi terlebih dahulu oleh '.$verifierName.' sebelum dapat diajukan untuk approval.') !!}, confirmButtonColor: '#696cff'})">
            <i class="bx bx-lock-alt me-1"></i>Submit for Approval
          </button>
        @endif
      @endif

      {{-- Goods Receipt Button (Only for Logistik / GA / Warehouse / Superadmin or goods_receipts.create permission) --}}
      @php
        $canCreateGr = auth()->user()->hasPermission('goods_receipts.create');
      @endphp
      @if(($purchaseOrder->status === 'Approved' || $purchaseOrder->status === 'Completed') && !$purchaseOrder->is_gr_completed && $canCreateGr)
        <a href="{{ route('erp.goods-receipts.create', $purchaseOrder) }}" class="btn btn-success btn-sm rounded-pill px-3">
          <i class="bx bx-package me-1"></i>Create Goods Receipt
        </a>
      @elseif($purchaseOrder->is_gr_completed)
        <span class="badge bg-success px-3 py-2 fs-7"><i class="bx bx-check-circle me-1"></i>GR Completed</span>
      @endif
    </div>
  </div>

  {{-- Stats Summary Row --}}
  <div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
      <div class="card shadow-sm border-0 rounded-3 p-3 bg-primary bg-opacity-10 h-100">
        <div class="text-muted small fw-semibold">TOTAL PO AMOUNT (WITH TAX)</div>
        <h5 class="mb-0 fw-extrabold text-primary">IDR {{ number_format($purchaseOrder->total_po_amount_with_tax, 0, ',', '.') }}</h5>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="card shadow-sm border-0 rounded-3 p-3 bg-white h-100 border-start border-4 border-info">
        <div class="text-muted small fw-semibold">SUPPLIER</div>
        <h6 class="mb-0 fw-bold text-dark text-truncate">{{ $purchaseOrder->supplier?->name ?: '-' }}</h6>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="card shadow-sm border-0 rounded-3 p-3 bg-white h-100 border-start border-4 border-warning">
        <div class="text-muted small fw-semibold">STATUS</div>
        <div>
          @php
            $stBadge = match($purchaseOrder->status) {
              'Approved', 'Completed' => 'bg-success',
              'Submitted' => 'bg-warning',
              'Rejected' => 'bg-danger',
              default => 'bg-secondary',
            };
          @endphp
          <span class="badge {{ $stBadge }} px-3 py-1 fs-7 fw-bold">{{ $purchaseOrder->status }}</span>
        </div>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="card shadow-sm border-0 rounded-3 p-3 bg-white h-100 border-start border-4 border-success">
        <div class="text-muted small fw-semibold">BALANCE AMOUNT</div>
        <h6 class="mb-0 fw-bold text-dark">IDR {{ number_format($purchaseOrder->balance_amount, 0, ',', '.') }}</h6>
      </div>
    </div>
  </div>

  {{-- Budget Plan Detail yang dipotong PO Project --}}
  @if($budget['applies'])
    @php
      $budgetHeld = !in_array($purchaseOrder->status, \App\Services\PurchaseOrderBudget::FREE, true);
      $budgetShort = collect($budget['groups'])->contains(fn ($g) => $g['after'] < -0.005);
    @endphp
    <div class="card shadow-sm border-0 rounded-3 mb-4 {{ ($budget['errors'] || $budgetShort) ? 'border-start border-4 border-danger' : '' }}">
      <div class="card-body p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <h6 class="fw-bold mb-0 text-primary"><i class="bx bx-wallet me-1"></i>Budget
            <span class="badge bg-label-warning ms-1">{{ \App\Services\PurchaseOrderBudget::typeName($purchaseOrder) ?? 'Jenis biaya belum dipilih' }}</span>
          </h6>
          <small class="text-muted">
            @if($purchaseOrder->status === \App\Services\PurchaseOrderBudget::BOOKED)
              PO ini sedang memesan (booking) budget di bawah sampai di-approve atau ditolak.
            @elseif($budgetHeld)
              Sudah menjadi realisasi Budget Plan Detail di bawah.
            @else
              Belum memotong apa-apa. Saat di-submit, PO ini memesan budget di bawah (bulan tanggal PO); kalau tidak cukup, submit ditolak.
            @endif
          </small>
        </div>
        @foreach($budget['errors'] as $budgetError)
          <div class="alert alert-danger py-2 mb-2 small"><i class="bx bx-error-circle me-1"></i>{{ $budgetError }}</div>
        @endforeach
        @if($budget['groups'])
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead class="table-light">
                <tr class="small text-uppercase">
                  <th>Budget Plan Detail</th>
                  <th class="text-end">Sisa {{ $budgetHeld ? 'di luar PO ini' : 'sekarang' }}</th>
                  <th class="text-end">PO ini</th>
                  <th class="text-end">Sisa setelah PO</th>
                </tr>
              </thead>
              <tbody>
                @foreach($budget['groups'] as $g)
                  @php $short = $g['after'] < -0.005; @endphp
                  <tr class="{{ $short ? 'table-danger' : '' }}">
                    <td>
                      <a href="{{ route('erp.monthly-budget-plans.show', $g['detail']->monthly_budget_plan_id) }}" class="fw-semibold">{{ $g['detail']->code }}</a>
                      <div class="text-muted small">{{ $g['detail']->expense_type }}{{ $g['detail']->is_indirect ? ' (indirect)' : '' }}</div>
                    </td>
                    <td class="text-end">IDR {{ number_format($g['remaining'], 0, ',', '.') }}</td>
                    <td class="text-end">IDR {{ number_format($g['amount'], 0, ',', '.') }}</td>
                    <td class="text-end fw-bold {{ $short ? 'text-danger' : 'text-success' }}">IDR {{ number_format($g['after'], 0, ',', '.') }}
                      @if($short)<div class="small fw-normal">Budget kurang</div>@endif
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </div>
    </div>
  @endif

  {{-- Main Container Card --}}
  <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
    
    {{-- Tab Navigation Bar --}}
    <div class="bg-white border-bottom">
      <ul class="nav nav-tabs nav-fill po-nav-tabs border-0" id="poShowTab" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active py-3" id="tab-overview-btn" data-bs-toggle="tab" data-bs-target="#tab-overview" type="button" role="tab">
            <i class="bx bx-buildings me-2 fs-5"></i>1. Overview & Supplier Info
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-items-btn" data-bs-toggle="tab" data-bs-target="#tab-items" type="button" role="tab">
            <i class="bx bx-package me-2 fs-5"></i>2. PO Line Items <span class="badge bg-primary rounded-pill ms-1">{{ $purchaseOrder->items->count() }}</span>
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-approval-btn" data-bs-toggle="tab" data-bs-target="#tab-approval" type="button" role="tab">
            <i class="bx bx-shield-check me-2 fs-5"></i>3. Approval History & Workflow
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-do-btn" data-bs-toggle="tab" data-bs-target="#tab-do" type="button" role="tab">
            <i class="bx bx-truck me-2 fs-5"></i>4. Goods Receipts (DO)
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-payments-btn" data-bs-toggle="tab" data-bs-target="#tab-payments" type="button" role="tab">
            <i class="bx bx-credit-card me-2 fs-5"></i>5. Payments & Attachments
          </button>
        </li>
      </ul>
    </div>

    {{-- Tab Content Panes --}}
    <div class="card-body p-4 tab-content" id="poShowTabContent">

      {{-- Tab 1: Overview & Supplier Info --}}
      <div class="tab-pane fade show active" id="tab-overview" role="tabpanel">
        <div class="row g-4">
          
          {{-- Left Column: Supplier & Header Details --}}
          <div class="col-md-6 border-end">
            <h6 class="fw-bold mb-3 text-primary"><i class="bx bx-buildings me-1"></i>Supplier & Delivery Details</h6>
            
            <table class="table table-borderless table-sm mb-0">
              <tbody>
                <tr>
                  <td class="text-muted fw-semibold" style="width: 35%;">Reference RF</td>
                  <td class="fw-bold">: 
                    <a href="{{ route('erp.request-form.show', $purchaseOrder->requestForm) }}" class="text-primary">
                      {{ $purchaseOrder->requestForm->rf_no }}
                    </a>
                  </td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">PO Number</td>
                  <td class="fw-extrabold text-dark">: {{ $purchaseOrder->po_no }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Supplier Name</td>
                  <td>: 
                    @if($purchaseOrder->supplier)
                      <a href="{{ route('erp.suppliers.show', $purchaseOrder->supplier) }}" class="text-primary fw-bold">
                        {{ $purchaseOrder->supplier->name }}
                      </a>
                    @else
                      -
                    @endif
                  </td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Destination</td>
                  <td>: 
                    @if($purchaseOrder->warehouse)
                      <span class="fw-bold text-dark">{{ $purchaseOrder->warehouse->name }}</span> ({{ $purchaseOrder->warehouse->warehouse_code }})
                    @else
                      {{ $purchaseOrder->destination ?: '-' }}
                    @endif
                  </td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Supplier Address</td>
                  <td>: {{ $purchaseOrder->address ?: '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Bank Account</td>
                  <td class="fw-semibold text-primary">: {{ $purchaseOrder->bank_account ?: '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">PO Date</td>
                  <td>: {{ $purchaseOrder->date ? \Carbon\Carbon::parse($purchaseOrder->date)->format('Y/m/d') : '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">ETA</td>
                  <td>: {{ $purchaseOrder->eta ? \Carbon\Carbon::parse($purchaseOrder->eta)->format('Y/m/d') : '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Payment Method</td>
                  <td>: <span class="badge bg-label-info">{{ $purchaseOrder->payment_method ?: '-' }}</span></td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">PO Description</td>
                  <td>: {{ $purchaseOrder->description ?: '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Elapsed Time</td>
                  <td>: <span class="badge bg-label-secondary">{{ $purchaseOrder->elapsed_time }}</span></td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Payment Closed</td>
                  <td>: 
                    <i class="bx {{ $purchaseOrder->payment_closed ? 'bx-check-circle text-success' : 'bx-x-circle text-muted' }} fs-5 align-middle me-1"></i>
                    {{ $purchaseOrder->payment_closed ? 'Yes' : 'No' }}
                  </td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Goods Receipt Status</td>
                  <td>: 
                    <i class="bx {{ $purchaseOrder->gr ? 'bx-check-circle text-success' : 'bx-time-five text-warning' }} fs-5 align-middle me-1"></i>
                    {{ $purchaseOrder->gr ? 'Completed' : 'Pending' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          {{-- Right Column: Print & Billing Specifications --}}
          <div class="col-md-6">
            <h6 class="fw-bold mb-3 text-primary"><i class="bx bx-printer me-1"></i>Print & Billing Specifications</h6>
            
            <table class="table table-borderless table-sm mb-4">
              <tbody>
                <tr>
                  <td class="text-muted fw-semibold" style="width: 35%;">Project Code / Tag</td>
                  <td class="fw-bold text-dark">: {{ $purchaseOrder->project ?: '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Invoice To</td>
                  <td>: {{ $purchaseOrder->invoice_to ?: '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Attention To</td>
                  <td>: {{ $purchaseOrder->attention_to ?: '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Transfer To Account</td>
                  <td class="fw-semibold text-primary">: {{ $purchaseOrder->transfer_to ?: '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Payment Terms</td>
                  <td>: <span class="badge bg-label-primary">{{ $purchaseOrder->payment_terms ?: '-' }}</span></td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Authorized Signature</td>
                  <td class="fw-bold text-dark">: {{ $purchaseOrder->signature ?: '-' }}</td>
                </tr>
                <tr>
                  <td class="text-muted fw-semibold">Other Instructions</td>
                  <td>: {{ $purchaseOrder->other_instructions ?: '-' }}</td>
                </tr>
              </tbody>
            </table>

            {{-- Procurement Verification Info (hidden when verification is off and this PO was never verified) --}}
            @if($isVerificationActive || $purchaseOrder->verified_by_id)
            <div class="p-3 bg-light rounded-3 border">
              <h6 class="fw-bold text-dark mb-2"><i class="bx bx-shield-quarter me-1 text-primary"></i>Procurement Verification Status</h6>
              <div class="row g-2 small">
                <div class="col-6">
                  <span class="text-muted">Verified By:</span>
                  <div class="fw-bold text-dark">{{ $purchaseOrder->verifiedBy?->name ?: 'Not Verified Yet' }}</div>
                </div>
                <div class="col-6">
                  <span class="text-muted">Verification Timestamp:</span>
                  <div class="fw-bold text-dark">{{ $purchaseOrder->verification_timestamp ? \Carbon\Carbon::parse($purchaseOrder->verification_timestamp)->format('d M Y H:i') : '-' }}</div>
                </div>
              </div>
            </div>
            @endif

          </div>

        </div>
      </div>

      {{-- Tab 2: PO Line Items --}}
      <div class="tab-pane fade" id="tab-items" role="tabpanel">
        <h6 class="fw-bold mb-3 text-primary"><i class="bx bx-package me-1"></i>Purchase Order Items Table</h6>

        <div class="table-responsive rounded-3 border mb-4">
          <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
              <tr class="text-uppercase small fw-bold text-muted">
                <th>PO Detail No</th>
                <th>Product Name</th>
                <th>Product Model</th>
                <th>Remarks / Description</th>
                <th class="text-end">Qty Req</th>
                <th class="text-end">Qty PO</th>
                <th class="text-end">Unit Cost</th>
                <th class="text-end">Tax</th>
                <th class="text-end">Total Cost</th>
              </tr>
            </thead>
            <tbody>
              @forelse($purchaseOrder->items as $item)
                <tr>
                  <td>
                    <span class="fw-bold text-primary">{{ $item->po_detail_no }}</span>
                  </td>
                  <td>
                    <div class="fw-bold text-dark">{{ $item->requestFormItem?->product_name ?: '-' }}</div>
                    @if($item->requestFormItem?->vehicle)
                      @php $rfi = $item->requestFormItem; @endphp
                      <div class="small mt-1">
                        <a href="{{ auth()->user()->hasPermission('vehicles.view') ? route('erp.vehicles.show', $rfi->vehicle) : '#' }}" class="badge bg-label-dark"><i class="bx bx-car me-1"></i>{{ $rfi->vehicle->plate_number }} · {{ $rfi->vehicle_cost_type }}</a>
                        @if($rfi->rental_start_date)<span class="text-muted">{{ $rfi->rental_start_date->format('d M Y') }} – {{ $rfi->rental_end_date?->format('d M Y') }}</span>@endif
                      </div>
                    @endif
                  </td>
                  <td>
                    <span class="badge bg-label-secondary">{{ $item->requestFormItem?->erpProduct?->product_model ?: '-' }}</span>
                  </td>
                  <td>
                    <div class="small text-muted">{{ $item->remarks ?: ($item->requestFormItem?->product_description ?: '-') }}</div>
                  </td>
                  <td class="text-end fw-semibold">
                    {{ number_format($item->qty, 2, ',', '.') }}
                  </td>
                  <td class="text-end fw-bold text-dark">
                    {{ number_format($item->qty, 2, ',', '.') }}
                  </td>
                  <td class="text-end">
                    IDR {{ number_format($item->unit_cost, 0, ',', '.') }}
                  </td>
                  <td class="text-end">
                    IDR {{ number_format($item->tax ?: 0, 0, ',', '.') }}
                    @if($item->tax_percent !== null)
                      <div class="small text-muted">PPN {{ rtrim(rtrim(number_format((float) $item->tax_percent, 2, ',', '.'), '0'), ',') }}%</div>
                    @endif
                  </td>
                  <td class="text-end fw-bold text-primary">
                    IDR {{ number_format($item->total_cost, 0, ',', '.') }}
                  </td>
                </tr>
              @empty
                <tr>
                  <td colspan="9" class="text-center text-muted py-4">No items found in this Purchase Order.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>

        {{-- Financial Summary Card --}}
        <div class="row justify-content-end">
          <div class="col-md-5">
            <div class="card bg-light border-0 p-3 rounded-3">
              <div class="d-flex justify-content-between mb-2">
                <span class="text-muted fw-semibold">Subtotal PO Amount</span>
                <span class="fw-bold text-dark">IDR {{ number_format($purchaseOrder->total_po_amount, 0, ',', '.') }}</span>
              </div>
              <div class="d-flex justify-content-between mb-2">
                <span class="text-muted fw-semibold">Total Tax Amount</span>
                <span class="fw-bold text-dark">IDR {{ number_format($purchaseOrder->tax, 0, ',', '.') }}</span>
              </div>
              <hr class="my-2">
              <div class="d-flex justify-content-between">
                <span class="fw-bold text-dark fs-6">Grand Total PO Amount</span>
                <span class="fw-extrabold text-primary fs-5">IDR {{ number_format($purchaseOrder->total_po_amount_with_tax, 0, ',', '.') }}</span>
              </div>
            </div>
          </div>
        </div>
      @php $revisions = $purchaseOrder->revisions()->with('user')->get(); @endphp
      @if($revisions->isNotEmpty())
        <div class="card border shadow-none mt-3" id="revisionHistory">
          <div class="card-body">
            <h6 class="fw-bold text-primary mb-3"><i class="bx bx-revision me-1"></i>Riwayat Revisi PO</h6>
            @php
              $money = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
              $fieldLabels = ['qty' => 'Qty', 'unit_cost' => 'Harga', 'tax_percent' => 'PPN %', 'tax' => 'PPN', 'remarks' => 'Remark',
                'supplier_id' => 'Supplier', 'erp_warehouse_id' => 'Gudang', 'date' => 'Tanggal', 'eta' => 'ETA', 'payment_terms' => 'TOP',
                'payment_method' => 'Metode bayar', 'description' => 'Deskripsi', 'contact_person' => 'Kontak', 'address' => 'Alamat'];
            @endphp
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                  <tr><th>Rev</th><th>Waktu</th><th>Oleh</th><th class="text-end">Total sebelum</th><th class="text-end">Total sesudah</th><th>Approval</th><th>Perubahan</th></tr>
                </thead>
                <tbody>
                  @foreach($revisions->sortByDesc('revision_no') as $rev)
                    <tr>
                      <td class="fw-bold">Rev {{ $rev->revision_no }}</td>
                      <td class="small">{{ $rev->created_at?->format('d/m/Y H:i') }}</td>
                      <td class="small">{{ $rev->user?->name ?? '-' }}</td>
                      <td class="text-end small">{{ $money($rev->total_before) }}</td>
                      <td class="text-end small fw-semibold">{{ $money($rev->total_after) }}</td>
                      <td class="small">
                        @if($rev->needs_reapproval)
                          <span class="badge bg-label-danger">Approval ulang</span>
                          <div class="text-muted">total &gt; {{ $money($rev->basis_total) }}</div>
                        @else
                          <span class="badge bg-label-success">Tanpa approval ulang</span>
                        @endif
                      </td>
                      <td class="small">
                        @foreach(($rev->changes['header'] ?? []) as $field => $chg)
                          <div>{{ $fieldLabels[$field] ?? $field }}: {{ $chg['before'] ?? '-' }} &rarr; {{ $chg['after'] ?? '-' }}</div>
                        @endforeach
                        @foreach(($rev->changes['added'] ?? []) as $chg)
                          <div class="text-success">+ {{ $chg['name'] }} (qty {{ $chg['qty'] }}, {{ $money($chg['unit_cost']) }})</div>
                        @endforeach
                        @foreach(($rev->changes['removed'] ?? []) as $chg)
                          <div class="text-danger">&minus; {{ $chg['name'] }} (qty {{ $chg['qty'] }})</div>
                        @endforeach
                        @foreach(($rev->changes['changed'] ?? []) as $chg)
                          <div>{{ $chg['name'] }}:
                            @foreach($chg['after'] as $field => $new)
                              {{ $fieldLabels[$field] ?? $field }} {{ $chg['before'][$field] ?? '-' }} &rarr; {{ $new ?? '-' }}@if(!$loop->last), @endif
                            @endforeach
                          </div>
                        @endforeach
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        </div>
      @endif
      </div>

      {{-- Tab 3: Approval History & Workflow --}}
      <div class="tab-pane fade" id="tab-approval" role="tabpanel">
        <div class="d-flex align-items-center justify-content-between mb-3">
          <div class="d-flex align-items-center gap-2">
            <div class="bg-primary bg-opacity-10 rounded p-1">
              <i class="bx bx-shield-check text-primary fs-5"></i>
            </div>
            <h6 class="fw-bold mb-0 text-primary">Approval Log & Workflow Trail</h6>
          </div>
          @if($canSubmitPo && $isReadyToSubmit)
            <form action="{{ route('erp.purchase-orders.submit', $purchaseOrder) }}" method="POST" class="d-inline">
              @csrf
              <button type="submit" class="btn btn-sm btn-success rounded-pill px-3">
                <i class="bx bx-paper-plane me-1"></i>{{ $purchaseOrder->status === 'Rejected' ? 'Ajukan Ulang' : 'Submit for Approval' }}
              </button>
            </form>
          @endif
        </div>

        <div class="table-responsive border rounded-3 overflow-hidden shadow-sm">
          <table class="table table-hover align-middle mb-0 text-nowrap">
            <thead class="table-light">
              <tr class="text-muted text-uppercase small">
                <th style="width: 120px;">ACTION</th>
                <th>DATE</th>
                <th>STATUS</th>
                <th>ASSIGNED TO</th>
                <th>ACTUAL APPROVER</th>
                <th>COMMENTS / NOTES</th>
                <th style="width: 140px;" class="text-center">OVERALL STATUS</th>
              </tr>
            </thead>
            <tbody>
              @if($purchaseOrder->approvals->count() === 0)
                <tr>
                  <td colspan="7" class="text-muted text-center py-4 bg-light">
                    <i class="bx bx-info-circle me-1"></i> Approval flow belum di-submit. Klik <strong>Submit for Approval</strong> untuk memulai alur persetujuan.
                  </td>
                </tr>
              @else
                @foreach($purchaseOrder->approvalRounds() as $round)
                {{-- Submission Step (one per approval round, oldest round first, in the order they happened) --}}
                @php
                  $submitRow = $round->approvals->firstWhere('level', 0);
                  $submitter = $round->submitter ?: $submitRow?->actualApprover ?: $purchaseOrder->owner;
                @endphp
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
                  <td>{{ $round->submitted_at ? \Carbon\Carbon::parse($round->submitted_at)->format('Y-m-d H:i') : '-' }}</td>
                  <td><span class="badge bg-label-info">Submitted</span></td>
                  <td>{{ $submitter?->name ?: 'Requester' }}</td>
                  <td>{{ $submitter?->name ?: 'Requester' }}</td>
                  <td>PO Submitted for approval</td>
                  <td class="text-center"></td>
                </tr>

                {{-- Approval Steps --}}
                @foreach($round->approvals->where('level', '>', 0) as $approval)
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
                      <i class="bx bx-badge-check me-2 text-primary"></i>Step {{ $approval->level }}: {{ $approval->assignedRole?->name ?: ($approval->assignedUser?->name ?: ($approval->name ?: 'Level '.$approval->level)) }}
                    </td>
                    <td class="{{ $statusBg }} text-white fw-bold text-center py-2">
                      <i class="bx {{ $statusIcon }} me-1"></i> {{ $approval->status }}
                    </td>
                  </tr>
                  <tr class="bg-white">
                    <td>
                      @php
                        $user = auth()->user();
                        $canApproveStep = false;
                        if ($approval->status === 'Pending') {
                            if ($user->hasRole('superadmin')) {
                                $canApproveStep = true;
                            } elseif ($approval->assigned_to_user_id && $user->id == $approval->assigned_to_user_id) {
                                $canApproveStep = true;
                            } elseif ($approval->assigned_to_role_id) {
                                $canApproveStep = \Illuminate\Support\Facades\DB::connection('tenant')
                                    ->table('role_user')
                                    ->where('user_id', $user->id)
                                    ->where('role_id', $approval->assigned_to_role_id)
                                    ->exists();
                            }
                        }
                      @endphp
                      @if($canApproveStep)
                        <div class="d-flex gap-1">
                          <button type="button" class="btn btn-xs btn-success px-2" data-bs-toggle="modal" data-bs-target="#approvePoStepModal{{ $approval->id }}">
                            <i class="bx bx-check me-1"></i>Approve
                          </button>
                          <button type="button" class="btn btn-xs btn-danger px-2" data-bs-toggle="modal" data-bs-target="#rejectPoStepModal{{ $approval->id }}">
                            <i class="bx bx-x me-1"></i>Reject
                          </button>
                        </div>

                        <!-- Modal Approve Step -->
                        <div class="modal fade" id="approvePoStepModal{{ $approval->id }}" tabindex="-1" aria-hidden="true">
                          <div class="modal-dialog modal-dialog-centered">
                            <form action="{{ route('erp.purchase-orders.approve', $purchaseOrder) }}" method="POST" class="modal-content shadow-lg border-0 rounded-4">
                              @csrf
                              <div class="modal-header border-bottom bg-success bg-opacity-10 py-3">
                                <h5 class="modal-title fw-bold text-success"><i class="bx bx-check-circle me-1"></i>Approve Step {{ $approval->level }}: {{ $purchaseOrder->po_no }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                              </div>
                              <div class="modal-body p-4">
                                <div class="mb-3">
                                  <label class="form-label fw-semibold">Catatan / Approval Comments (Opsional)</label>
                                  <textarea name="comments" class="form-control rounded-3" rows="3" placeholder="Tuliskan catatan persetujuan..."></textarea>
                                </div>
                              </div>
                              <div class="modal-footer border-top bg-light py-3">
                                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-success text-white px-4 shadow-sm">Approve Step</button>
                              </div>
                            </form>
                          </div>
                        </div>

                        <!-- Modal Reject Step -->
                        <div class="modal fade" id="rejectPoStepModal{{ $approval->id }}" tabindex="-1" aria-hidden="true">
                          <div class="modal-dialog modal-dialog-centered">
                            <form action="{{ route('erp.purchase-orders.reject', $purchaseOrder) }}" method="POST" class="modal-content shadow-lg border-0 rounded-4">
                              @csrf
                              <div class="modal-header border-bottom bg-danger bg-opacity-10 py-3">
                                <h5 class="modal-title fw-bold text-danger"><i class="bx bx-x-circle me-1"></i>Reject Step {{ $approval->level }}: {{ $purchaseOrder->po_no }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                              </div>
                              <div class="modal-body p-4">
                                <div class="mb-3">
                                  <label class="form-label fw-semibold text-danger">Alasan Penolakan <span class="text-danger">*</span></label>
                                  <textarea name="comments" class="form-control rounded-3" rows="3" required placeholder="Tuliskan alasan penolakan..."></textarea>
                                </div>
                              </div>
                              <div class="modal-footer border-top bg-light py-3">
                                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-danger text-white px-4 shadow-sm">Reject Step</button>
                              </div>
                            </form>
                          </div>
                        </div>
                      @else
                        -
                      @endif
                    </td>
                    <td>{{ $approval->approved_at ? \Carbon\Carbon::parse($approval->approved_at)->format('Y-m-d H:i') : '-' }}</td>
                    <td>
                      <span class="badge {{ $statusBg }} px-2 py-1">{{ $approval->status }}</span>
                    </td>
                    <td>{{ $approval->assignedUser?->name ?: ($approval->assignedRole?->name ?: ($approval->name ?: '-')) }}</td>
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

      {{-- Tab 4: Goods Receipts (DO) --}}
      <div class="tab-pane fade" id="tab-do" role="tabpanel">
        <div class="d-flex align-items-center justify-content-between mb-3">
          <h6 class="fw-bold mb-0 text-primary"><i class="bx bx-truck me-1"></i>Goods Receipt & Delivery Orders</h6>
          @if(($purchaseOrder->status === 'Approved' || $purchaseOrder->status === 'Completed') && !$purchaseOrder->is_gr_completed && auth()->user()->hasPermission('goods_receipts.create'))
            <a href="{{ route('erp.goods-receipts.create', $purchaseOrder) }}" class="btn btn-primary btn-sm rounded-pill px-3 shadow-sm">
              <i class="bx bx-plus me-1"></i>New Goods Receipt
            </a>
          @endif
        </div>

        <div class="table-responsive rounded-3 border">
          <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
              <tr class="text-uppercase small fw-bold text-muted">
                <th>GR / DO No</th>
                <th>Record Type</th>
                <th>Date</th>
                <th class="text-end">Total Delivered Qty</th>
                <th class="text-end">Total Received Qty</th>
                <th>Status</th>
                <th>Remarks</th>
              </tr>
            </thead>
            <tbody>
              @php
                // replacement receipts of a return are listed under the GR they belong to
                $grRows = $purchaseOrder->goodsReceipts->whereNull('parent_gr_id')
                    ->flatMap(fn ($g) => collect([$g])->merge($purchaseOrder->goodsReceipts->where('parent_gr_id', $g->id)));
              @endphp
              @forelse($grRows as $gr)
                <tr class="{{ $gr->parent_gr_id ? 'table-light' : '' }}">
                  <td class="fw-bold">
                    {{-- the GR number opens the GR --}}
                    @if($gr->parent_gr_id)
                      <span class="ps-3 small">↳ <a href="{{ route('erp.goods-receipts.show', $gr) }}" class="text-primary">{{ $gr->do_no }}</a></span>
                      <div class="ps-3 small fw-normal text-muted">Pengganti retur {{ $gr->supplierReturn?->return_no }}</div>
                    @else
                      <a href="{{ route('erp.goods-receipts.show', $gr) }}" class="text-primary">{{ $gr->do_no }}</a>
                    @endif
                  </td>
                  <td>{{ $gr->record_type ?: 'Standard' }}</td>
                  <td>{{ $gr->date ? \Carbon\Carbon::parse($gr->date)->format('Y/m/d') : '-' }}</td>
                  <td class="text-end fw-semibold">{{ number_format($gr->total_delivered_qty ?? $gr->items->sum('delivered_qty'), 2, ',', '.') }}</td>
                  <td class="text-end fw-bold text-success">{{ number_format($gr->total_received_qty ?? $gr->items->sum('received_qty'), 2, ',', '.') }}</td>
                  <td><span class="badge {{ strtolower($gr->status) === 'received' ? 'bg-label-success' : 'bg-label-warning' }}">{{ strtoupper($gr->status === 'Draft' ? 'RECORDED' : $gr->status) }}</span></td>
                  <td>{{ $gr->remarks ?: '-' }}</td>
                </tr>
              @empty
                <tr>
                  <td colspan="7" class="text-center text-muted py-4">No Goods Receipts (DO) found for this Purchase Order.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      {{-- Tab 5: Payments & Attachments --}}
      <div class="tab-pane fade" id="tab-payments" role="tabpanel">
        
        {{-- Attachments Section --}}
        <div class="d-flex align-items-center justify-content-between mb-3">
          <h6 class="fw-bold mb-0 text-primary"><i class="bx bx-paperclip me-1"></i>Uploaded Attachments</h6>
        </div>
        <div class="row g-3 mb-4">
          @php
            $legacyAttachments = is_array($purchaseOrder->attachments) ? $purchaseOrder->attachments : json_decode($purchaseOrder->attachments ?? '[]', true);
            $noteAttachments = $purchaseOrder->notesAttachments->where('type', 'attachment');
            $hasAnyAttachments = ($noteAttachments->count() > 0) || (is_array($legacyAttachments) && count($legacyAttachments) > 0);
          @endphp

          @if($hasAnyAttachments)
            {{-- Render morph notes attachments --}}
            @foreach($noteAttachments as $att)
              @php
                $url = asset('storage/' . $att->file_path);
                $ext = strtolower(pathinfo($att->file_name ?? $att->file_path, PATHINFO_EXTENSION));
                $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
              @endphp
              <div class="col-md-4 col-sm-6 col-12">
                <div class="border rounded-3 p-3 bg-white d-flex align-items-center justify-content-between shadow-sm h-100">
                  <div class="d-flex align-items-center text-truncate me-2">
                    <div class="me-2 fs-3 text-{{ $isImage ? 'success' : ($ext === 'pdf' ? 'danger' : 'primary') }}">
                      <i class="bx {{ $isImage ? 'bx-image' : ($ext === 'pdf' ? 'bxs-file-pdf' : 'bx-file') }}"></i>
                    </div>
                    <div class="text-truncate">
                      <div class="small fw-semibold text-dark text-truncate" title="{{ $att->file_name }}">{{ $att->file_name }}</div>
                      <div class="text-muted" style="font-size: 0.72rem;">
                        {{ $att->user?->name ?: 'User' }} • {{ $att->created_at->format('d M Y H:i') }}
                      </div>
                    </div>
                  </div>
                  <div class="d-flex align-items-center gap-1">
                    <button type="button" class="btn btn-sm btn-icon btn-label-primary rounded-circle" onclick="showAttachmentModal({!! js_attr($url) !!}, {!! js_attr($att->file_name) !!})" title="Preview">
                      <i class="bx bx-show"></i>
                    </button>
                    <a href="{{ $url }}" download="{{ $att->file_name }}" class="btn btn-sm btn-icon btn-label-secondary rounded-circle" title="Download">
                      <i class="bx bx-download"></i>
                    </a>
                  </div>
                </div>
              </div>
            @endforeach

            {{-- Render legacy attachments if any --}}
            @if(is_array($legacyAttachments))
              @foreach($legacyAttachments as $att)
                @php
                  $path = is_string($att) ? $att : ($att['path'] ?? '');
                  $filename = is_string($att) ? basename($att) : ($att['name'] ?? basename($path));
                  $url = asset('storage/' . $path);
                  $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                  $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                @endphp
                <div class="col-md-4 col-sm-6 col-12">
                  <div class="border rounded-3 p-3 bg-white d-flex align-items-center justify-content-between shadow-sm h-100">
                    <div class="d-flex align-items-center text-truncate me-2">
                      <div class="me-2 fs-3 text-{{ $isImage ? 'success' : ($ext === 'pdf' ? 'danger' : 'primary') }}">
                        <i class="bx {{ $isImage ? 'bx-image' : ($ext === 'pdf' ? 'bxs-file-pdf' : 'bx-file') }}"></i>
                      </div>
                      <div class="text-truncate">
                        <div class="small fw-semibold text-dark text-truncate" title="{{ $filename }}">{{ $filename }}</div>
                      </div>
                    </div>
                    <div class="d-flex align-items-center gap-1">
                      <button type="button" class="btn btn-sm btn-icon btn-label-primary rounded-circle" onclick="showAttachmentModal({!! js_attr($url) !!}, {!! js_attr($filename) !!})" title="Preview">
                        <i class="bx bx-show"></i>
                      </button>
                      <a href="{{ $url }}" download="{{ $filename }}" class="btn btn-sm btn-icon btn-label-secondary rounded-circle" title="Download">
                        <i class="bx bx-download"></i>
                      </a>
                    </div>
                  </div>
                </div>
              @endforeach
            @endif
          @else
            <div class="col-12">
              <div class="text-muted small p-3 bg-light rounded-3 text-center border">
                <i class="bx bx-info-circle me-1"></i>No attachments uploaded for this Purchase Order.
              </div>
            </div>
          @endif
        </div>

        {{-- Payment Advice Section --}}
        <h6 class="fw-bold mb-3 text-primary"><i class="bx bx-credit-card me-1"></i>Payment Advice Details</h6>
        <div class="table-responsive rounded-3 border mb-4">
          <table class="table table-hover align-middle mb-0">
            <thead class="bg-light">
              <tr class="text-uppercase small fw-bold text-muted">
                <th>Supplier Detail No</th>
                <th>Jenis / Termin</th>
                <th class="text-center">Status</th>
                <th>Approved Date</th>
                <th>Date Paid</th>
                <th>Invoice No</th>
                <th class="text-end">Payment Amount</th>
                <th class="text-end">With Tax</th>
                <th class="text-center">Action</th>
              </tr>
            </thead>
            <tbody>
              @php
                $paymentAdvices = $purchaseOrder->paymentAdvices ?? collect();
              @endphp
              @forelse($paymentAdvices as $pa)
                @foreach($pa->details as $pad)
                  <tr>
                    <td>
                      <a href="{{ route('erp.payment-advice-details.show', $pad) }}" class="fw-bold text-primary text-decoration-none" data-bs-toggle="tooltip" title="Klik untuk membuka rincian & approval termin">
                        <i class="bx bx-receipt me-1"></i>{{ $pad->supplier_detail_no }}
                      </a>
                    </td>
                    <td><span class="badge bg-label-info">{{ $pad->payment_type }}</span></td>
                    <td class="text-center">
                      @if($pad->date_paid)
                        <span class="badge bg-label-success fw-bold"><i class="bx bx-check-double me-1"></i>Paid</span>
                      @elseif($pad->approval_status === 'Approved')
                        <span class="badge bg-label-success fw-bold"><i class="bx bx-check-circle me-1"></i>Approved</span>
                      @elseif($pad->approval_status === 'Submitted')
                        <span class="badge bg-label-warning fw-bold"><i class="bx bx-time me-1"></i>Submitted</span>
                      @elseif($pad->approval_status === 'Rejected')
                        <span class="badge bg-label-danger fw-bold"><i class="bx bx-x-circle me-1"></i>Rejected</span>
                      @elseif($pad->approval_status === 'Cancelled')
                        <span class="badge bg-label-dark fw-bold"><i class="bx bx-block me-1"></i>Cancelled</span>
                      @else
                        <span class="badge bg-label-secondary fw-semibold">Draft</span>
                      @endif
                    </td>
                    <td>{{ $pad->approved_date ? \Carbon\Carbon::parse($pad->approved_date)->format('Y/m/d') : '-' }}</td>
                    <td>
                      @if($pad->date_paid)
                        <span class="text-success fw-semibold">{{ \Carbon\Carbon::parse($pad->date_paid)->format('Y/m/d') }}</span>
                      @elseif($pad->approval_status === 'Cancelled')
                        <span class="text-muted small">Dibatalkan</span>
                      @else
                        <span class="text-muted small">Belum Dibayar</span>
                      @endif
                    </td>
                    <td>{{ $pad->invoice_no ?: '-' }}</td>
                    <td class="text-end text-muted">IDR {{ number_format($pad->payment_amount, 0, ',', '.') }}</td>
                    <td class="text-end fw-bold text-dark">IDR {{ number_format($pad->payment_amount_with_tax, 0, ',', '.') }}</td>
                    <td class="text-center">
                      <a href="{{ route('erp.payment-advice-details.show', $pad) }}" class="btn btn-sm btn-icon btn-label-primary rounded-circle" data-bs-toggle="tooltip" title="Buka Detail Termin">
                        <i class="bx bx-show"></i>
                      </a>
                    </td>
                  </tr>
                @endforeach
              @empty
                <tr><td colspan="9" class="text-center text-muted py-3">No payment details found</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>

      </div>

    </div>

  </div>

  {{-- Modal Attachment Preview --}}
  <div class="modal fade" id="attachmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content rounded-4 overflow-hidden shadow-lg border-0">
        <div class="modal-header border-bottom bg-light py-3">
          <h5 class="modal-title fw-bold text-dark" id="attachmentModalTitle">Preview Attachment</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-0 text-center bg-light" style="min-height: 400px; max-height: 80vh; overflow: auto; display: flex; align-items: center; justify-content: center;">
          <div id="attachmentLoading" class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
          </div>
          <iframe id="attachmentIframe" src="" style="width: 100%; height: 75vh; border: none; display: none;"></iframe>
          <img id="attachmentImage" src="" style="max-width: 100%; max-height: 75vh; display: none;" />
          <div id="attachmentDownload" class="p-4" style="display: none;">
            <i class="bx bx-file" style="font-size: 4rem; color: #4f46e5;"></i>
            <h6 class="mt-3 mb-1" id="attachmentUnsupportedName">Filename.ext</h6>
            <p class="text-muted small mb-3">Preview not available for this file type.</p>
            <a href="#" id="attachmentDownloadBtn" class="btn btn-primary btn-sm rounded-pill px-3" target="_blank" download>Download File</a>
          </div>
        </div>
      </div>
    </div>
  </div>

</div>

@push('scripts')
<script>
function showAttachmentModal(url, filename) {
    const modal = new bootstrap.Modal(document.getElementById('attachmentModal'));
    
    document.getElementById('attachmentModalTitle').innerText = filename;
    
    document.getElementById('attachmentIframe').style.display = 'none';
    document.getElementById('attachmentImage').style.display = 'none';
    document.getElementById('attachmentDownload').style.display = 'none';
    document.getElementById('attachmentLoading').style.display = 'block';
    
    modal.show();
    
    const ext = filename.split('.').pop().toLowerCase();
    const isImage = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'].includes(ext);
    const isPdf = ['pdf'].includes(ext);
    
    setTimeout(() => {
        document.getElementById('attachmentLoading').style.display = 'none';
        if (isImage) {
            const img = document.getElementById('attachmentImage');
            img.src = url;
            img.style.display = 'block';
        } else if (isPdf) {
            const iframe = document.getElementById('attachmentIframe');
            iframe.src = url;
            iframe.style.display = 'block';
        } else {
            document.getElementById('attachmentUnsupportedName').innerText = filename;
            const btn = document.getElementById('attachmentDownloadBtn');
            btn.href = url;
            document.getElementById('attachmentDownload').style.display = 'block';
        }
    }, 400);
}

// Remember/restore the active tab across a live-refresh reload (see below),
// so an approval elsewhere doesn't bounce the user back to tab 1.
const poTabStorageKey = 'po-active-tab-{{ $purchaseOrder->id }}';
const savedPoTab = sessionStorage.getItem(poTabStorageKey);
if (savedPoTab) {
    sessionStorage.removeItem(poTabStorageKey);
    const triggerEl = document.querySelector(`#poShowTab button[data-bs-target="${savedPoTab}"]`);
    if (triggerEl) {
        new bootstrap.Tab(triggerEl).show();
    }
}

// Live refresh: this exact PO got submitted/approved/rejected by someone else
// while we had it open — reload so status/approval tabs stay current.
window.addEventListener('erp-live-update', function (e) {
    if (e.detail.record_type === 'purchase_order' && e.detail.id == {{ $purchaseOrder->id }}) {
        if (e.detail.status === 'Deleted') {
            // The record is gone — reloading this same URL would just 404.
            window.location.href = "{{ route('erp.purchase-orders.index') }}";
            return;
        }
        const activeTabBtn = document.querySelector('#poShowTab button.active');
        if (activeTabBtn) {
            sessionStorage.setItem(poTabStorageKey, activeTabBtn.getAttribute('data-bs-target'));
        }
        location.reload();
    }
});
</script>
@endpush
@endsection

@extends('layouts.home')

@section('title', 'Edit PO Request: ' . $purchaseOrder->po_no)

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
  
  {{-- Header & Breadcrumb --}}
  <div class="d-flex align-items-center justify-content-between mb-4">
    <div>
      <h4 class="mb-1 fw-bold text-dark"><i class="bx bx-edit text-primary me-2"></i>Edit Purchase Order</h4>
      <div class="text-muted small">PO No: <span class="badge bg-label-primary fs-7">{{ $purchaseOrder->po_no }}</span> | Reference RF: <span class="fw-semibold">{{ $requestForm->rf_no }}</span></div>
    </div>
    <a href="{{ route('erp.purchase-orders.show', $purchaseOrder) }}" class="btn btn-outline-secondary btn-sm rounded-pill px-3">
      <i class="bx bx-arrow-back me-1"></i>Back to PO Details
    </a>
  </div>

  @if(session('error'))
    <div class="alert alert-danger shadow-sm border-0 alert-dismissible mb-4" role="alert">
      <div class="d-flex align-items-center">
        <i class="bx bx-error-circle me-2 fs-4"></i>
        <div>{{ session('error') }}</div>
      </div>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  @endif

  @if($errors->any())
    <div class="alert alert-danger shadow-sm border-0 mb-4 rounded-3">
      <div class="fw-bold mb-1"><i class="bx bx-error-circle me-1"></i>Please check the required fields:</div>
      <ul class="mb-0 small ps-3">
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  <form action="{{ route('erp.purchase-orders.update', $purchaseOrder) }}" method="POST" enctype="multipart/form-data" class="card shadow-sm border-0 rounded-4 overflow-hidden" id="poEditForm">
    @csrf
    @method('PUT')
    <input type="hidden" name="request_form_id" value="{{ $requestForm->id }}">

    {{-- Top Header Widget --}}
    <div class="card-header bg-primary bg-opacity-10 py-3 border-bottom">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div>
          <span class="text-uppercase fw-bold text-primary small">Purchase Order No</span>
          <h4 class="mb-0 fw-extrabold text-primary">{{ $purchaseOrder->po_no }}</h4>
        </div>
        <div class="d-flex align-items-center gap-2">
          <span class="badge bg-label-info px-3 py-2 fs-7">{{ $purchaseOrder->status }}</span>
          <span class="badge bg-primary px-3 py-2 fs-7">RF: {{ $requestForm->rf_no }}</span>
        </div>
      </div>
    </div>

    {{-- Tab Navigation Bar --}}
    <div class="bg-white border-bottom">
      <ul class="nav nav-tabs nav-fill po-nav-tabs border-0" id="poTab" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active py-3" id="tab-supplier-btn" data-bs-toggle="tab" data-bs-target="#tab-supplier" type="button" role="tab">
            <i class="bx bx-buildings me-2 fs-5"></i>1. Supplier & Header Info
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-delivery-btn" data-bs-toggle="tab" data-bs-target="#tab-delivery" type="button" role="tab">
            <i class="bx bx-printer me-2 fs-5"></i>2. Delivery & Print Related
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-items-btn" data-bs-toggle="tab" data-bs-target="#tab-items" type="button" role="tab">
            <i class="bx bx-package me-2 fs-5"></i>3. PO Items & Pricing <span class="badge bg-primary rounded-pill ms-1">{{ count($purchaseOrder->items) }}</span>
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link py-3" id="tab-attachments-btn" data-bs-toggle="tab" data-bs-target="#tab-attachments" type="button" role="tab">
            <i class="bx bx-paperclip me-2 fs-5"></i>4. Attachments & Instructions
          </button>
        </li>
      </ul>
    </div>

    {{-- Tab Content Panes --}}
    <div class="card-body p-4 tab-content" id="poTabContent">

      {{-- Tab 1: Supplier & Header Info --}}
      <div class="tab-pane fade show active" id="tab-supplier" role="tabpanel">
        <h6 class="fw-bold mb-3 text-primary"><i class="bx bx-buildings me-1"></i>Supplier & Basic Details</h6>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">PO Number</label>
            <input type="text" class="form-control bg-light rounded-3" value="{{ $purchaseOrder->po_no }}" readonly>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">PO Date <span class="text-danger">*</span></label>
            <input type="date" name="date" class="form-control rounded-3 @error('date') is-invalid @enderror" value="{{ old('date', $purchaseOrder->date ? \Carbon\Carbon::parse($purchaseOrder->date)->format('Y-m-d') : now()->format('Y-m-d')) }}" required>
            @error('date')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Supplier <span class="text-danger">*</span></label>
            <select name="supplier_id" class="form-select rounded-3 @error('supplier_id') is-invalid @enderror" required>
              <option value="">-- Select Supplier --</option>
              @foreach($suppliers as $supplier)
                <option value="{{ $supplier->id }}" 
                  data-address="{{ $supplier->address }}"
                  data-bank="{{ $supplier->bank_name ? ($supplier->bank_name . ' ' . $supplier->bank_account) : $supplier->bank_account }}"
                  data-payment-terms="{{ $supplier->paymentTerm?->name ?: 'Payment In Advance' }}"
                  data-contacts="{{ json_encode($supplier->contacts) }}"
                  {{ old('supplier_id', $purchaseOrder->supplier_id) == $supplier->id ? 'selected' : '' }}>
                  {{ $supplier->name }}
                </option>
              @endforeach
            </select>
            @error('supplier_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Contact Person</label>
            <select name="contact_person" id="contact_person" class="form-select rounded-3 @error('contact_person') is-invalid @enderror">
              <option value="">-- Select Contact Person --</option>
              @if($purchaseOrder->contact_person)
                <option value="{{ $purchaseOrder->contact_person }}" selected>{{ $purchaseOrder->contact_person }}</option>
              @endif
            </select>
            @error('contact_person')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Destination Warehouse</label>
            <select name="erp_warehouse_id" class="form-select rounded-3">
              <option value="">-- Select Destination --</option>
              @foreach($warehouses as $wh)
                <option value="{{ $wh->id }}" {{ old('erp_warehouse_id', $purchaseOrder->erp_warehouse_id) == $wh->id ? 'selected' : '' }}>
                  {{ $wh->name }} ({{ $wh->warehouse_code }})
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Estimated Time of Arrival (ETA)</label>
            <input type="date" name="eta" class="form-control rounded-3" value="{{ old('eta', $purchaseOrder->eta ? \Carbon\Carbon::parse($purchaseOrder->eta)->format('Y-m-d') : '') }}">
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Supplier Address</label>
            <textarea name="address" class="form-control bg-light rounded-3" rows="3" readonly placeholder="Auto filled upon selecting supplier">{{ old('address', $purchaseOrder->address) }}</textarea>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Supplier Bank Account</label>
            <input type="text" name="bank_account" class="form-control bg-light rounded-3 mb-2" value="{{ old('bank_account', $purchaseOrder->bank_account) }}" placeholder="Auto filled upon selecting supplier" readonly>
            <label class="form-label fw-semibold mt-2">PO Description / Header Note</label>
            <textarea name="description" class="form-control rounded-3" rows="2" placeholder="General description or note for this PO...">{{ old('description', $purchaseOrder->description) }}</textarea>
          </div>
        </div>
      </div>

      {{-- Tab 2: Delivery & Print Related --}}
      <div class="tab-pane fade" id="tab-delivery" role="tabpanel">
        <h6 class="fw-bold mb-3 text-primary"><i class="bx bx-printer me-1"></i>Print & Billing Specifications</h6>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Project Code / Tag</label>
            @if($requestForm->project_code)
              <input type="text" name="project" class="form-control bg-light rounded-3" value="{{ $requestForm->project_code }}" readonly>
            @else
              <div class="input-group">
                <span class="input-group-text bg-light fw-bold text-muted">INTERNAL -</span>
                <input type="hidden" name="project" id="hidden_project" value="{{ old('project', $purchaseOrder->project ?: 'INTERNAL') }}">
                <input type="text" class="form-control rounded-end-3" placeholder="e.g. IT, ATK, Dapur..." 
                  value="{{ str_replace('INTERNAL - ', '', old('project', $purchaseOrder->project ?: '')) }}"
                  oninput="document.getElementById('hidden_project').value = this.value ? 'INTERNAL - ' + this.value : 'INTERNAL'">
              </div>
            @endif
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Payment Terms</label>
            <select name="payment_terms" class="form-select rounded-3">
              <option value="">-- Select Payment Term --</option>
              @foreach($paymentTerms as $term)
                <option value="{{ $term->name }}" {{ old('payment_terms', $purchaseOrder->payment_terms) == $term->name ? 'selected' : '' }}>
                  {{ $term->name }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Payment Method</label>
            <select name="payment_method" class="form-select rounded-3">
              <option value="Bank Transfer" {{ old('payment_method', $purchaseOrder->payment_method) == 'Bank Transfer' ? 'selected' : '' }}>Bank Transfer</option>
              <option value="Cash" {{ old('payment_method', $purchaseOrder->payment_method) == 'Cash' ? 'selected' : '' }}>Cash</option>
              <option value="COD" {{ old('payment_method', $purchaseOrder->payment_method) == 'COD' ? 'selected' : '' }}>COD</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Authorized Signature User (CEO) <span class="text-danger">*</span></label>
            <select name="signature" class="form-select rounded-3 @error('signature') is-invalid @enderror">
              @foreach($ceoUsers as $user)
                <option value="{{ $user->name }}" {{ old('signature', $purchaseOrder->signature ?: 'Barry Japadarmawan') == $user->name ? 'selected' : '' }}>
                  {{ $user->name }}
                </option>
              @endforeach
            </select>
            @error('signature')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Invoice To <span class="badge bg-label-info ms-1">Auto Entitas (Locked)</span></label>
            <input type="text" name="invoice_to" class="form-control bg-light rounded-3" value="{{ old('invoice_to', $purchaseOrder->invoice_to ?: $defaultInvoiceTo) }}" readonly>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Attention To <span class="badge bg-label-info ms-1">Auto Entitas (Locked)</span></label>
            <input type="text" name="attention_to" class="form-control bg-light rounded-3" value="{{ old('attention_to', $purchaseOrder->attention_to ?: $defaultAttentionTo) }}" readonly>
          </div>

          <div class="col-md-12">
            <label class="form-label fw-semibold">Transfer To Account</label>
            <input type="text" name="transfer_to" class="form-control bg-light rounded-3" value="{{ old('transfer_to', $purchaseOrder->transfer_to) }}" placeholder="Auto filled from Supplier Bank Account" readonly>
          </div>
        </div>
      </div>

      {{-- Tab 3: PO Items & Pricing --}}
      <div class="tab-pane fade" id="tab-items" role="tabpanel">
        <div class="d-flex align-items-center justify-content-between mb-3">
          <h6 class="fw-bold mb-0 text-primary"><i class="bx bx-package me-1"></i>Items Included in Purchase Order</h6>
          <span class="badge bg-label-info"><i class="bx bx-info-circle me-1"></i>Excluding an item: Click X or set Qty PO to 0</span>
        </div>

        @if(in_array($purchaseOrder->status, ['Submitted', 'Approved', 'Completed'], true))
          @php $basisTotal = (float) ($purchaseOrder->status === 'Submitted' ? ($purchaseOrder->submitted_total ?? $purchaseOrder->total_po_amount_with_tax) : ($purchaseOrder->approved_total ?? $purchaseOrder->total_po_amount_with_tax)); @endphp
          <div class="alert alert-warning small mb-3" id="revisionNotice" data-basis="{{ $basisTotal }}">
            <i class="bx bx-revision me-1"></i>
            PO ini berstatus <strong>{{ $purchaseOrder->status }}</strong>. Menyimpan perubahan dicatat sebagai <strong>Rev {{ (int) $purchaseOrder->revision_no + 1 }}</strong>.
            Total {{ $purchaseOrder->status === 'Submitted' ? 'yang sedang diajukan' : 'terakhir yang di-approve' }}: <strong>Rp {{ number_format($basisTotal, 0, ',', '.') }}</strong>.
            Kalau total baru <strong>lebih besar</strong>, PO diajukan ulang untuk approval dari level 1 (approval lama tetap di riwayat); kalau tidak, status tetap.
            <div class="mt-1 fw-semibold" id="revisionVerdict"></div>
          </div>
        @endif

        <div class="table-responsive rounded-3 border">
          <table class="table table-hover align-middle mb-0" id="itemsTable">
            <thead class="bg-light">
              <tr class="text-uppercase small fw-bold text-muted">
                <th>RF Detail</th>
                <th>Product Name</th>
                <th>UOM</th>
                <th style="width: 110px;">Qty PR</th>
                <th style="width: 120px;">Qty PO</th>
                <th style="width: 150px;">Unit Cost (Rp)</th>
                <th style="width: 100px;">PPN %</th>
                <th style="width: 120px;" class="text-end">PPN (Rp)</th>
                <th style="width: 160px;" class="text-end">Total Cost</th>
                <th>Remarks</th>
                <th style="width: 40px;" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody>
              @foreach($purchaseOrder->items as $idx => $poItem)
                @php
                  $rfItem = $poItem->requestFormItem;
                  $productName = $rfItem ? $rfItem->product_name : ($rfItem?->erpProduct?->name ?? '-');
                  $uomName = $poItem->uom ?: ($rfItem?->erpProduct?->uom?->uom_name ?: ($rfItem?->uom ?: '-'));
                  $prQty = $rfItem ? $rfItem->prQty() : 0;
                  $received = $poItem->net_received_qty;
                  // older lines have only a nominal tax: show it as a percentage of the line
                  $lineBase = (float) $poItem->qty * (float) $poItem->unit_cost;
                  $pct = $poItem->tax_percent !== null ? (float) $poItem->tax_percent : ($lineBase > 0 ? round((float) $poItem->tax / $lineBase * 100, 2) : 0);
                @endphp
                <tr data-row="{{ $idx }}" data-received="{{ $received }}" data-name="{{ $productName }}">
                  <td>
                    <input type="hidden" name="items[{{ $idx }}][request_form_item_id]" value="{{ $poItem->request_form_item_id }}">
                    <span class="fw-semibold text-dark">{{ $rfItem ? $rfItem->rf_detail_no : '-' }}</span>
                  </td>
                  <td>
                    <div class="fw-bold text-dark">{{ $productName }}</div>
                    @if($received > 0)
                      <div class="small text-info">Sudah diterima (GR): {{ rtrim(rtrim(number_format($received, 2, ',', '.'), '0'), ',') }}</div>
                    @endif
                  </td>
                  <td>
                    <span class="badge bg-label-secondary">{{ $uomName }}</span>
                  </td>
                  <td>
                    <span class="fw-semibold">{{ number_format($prQty > 0 ? $prQty : ($rfItem ? $rfItem->qty : $poItem->qty), 2, ',', '.') }}</span>
                  </td>
                  <td>
                    <input type="number" step="0.01" min="{{ $received > 0 ? $received : 0 }}" name="items[{{ $idx }}][qty]" class="form-control form-control-sm rounded-2 item-qty fw-bold @error("items.$idx.qty") is-invalid @enderror" value="{{ old("items.$idx.qty", $poItem->qty) }}" oninput="calculateRow({{ $idx }})">
                    <div class="invalid-feedback qty-feedback">@error("items.$idx.qty"){{ $message }}@enderror</div>
                  </td>
                  <td>
                    <input type="number" step="0.01" name="items[{{ $idx }}][unit_cost]" class="form-control form-control-sm rounded-2 item-cost" value="{{ old("items.$idx.unit_cost", $poItem->unit_cost) }}" oninput="calculateRow({{ $idx }})">
                  </td>
                  <td>
                    <input type="number" step="0.01" min="0" max="100" name="items[{{ $idx }}][tax_percent]" class="form-control form-control-sm rounded-2 item-tax-percent" value="{{ old("items.$idx.tax_percent", $pct) }}" oninput="calculateRow({{ $idx }})">
                  </td>
                  <td class="text-end">
                    <span class="row-tax text-muted">Rp 0</span>
                  </td>
                  <td class="text-end fw-bold text-primary">
                    <span class="row-total">Rp 0</span>
                  </td>
                  <td>
                    <input type="text" name="items[{{ $idx }}][remarks]" class="form-control form-control-sm rounded-2" value="{{ old("items.$idx.remarks", $poItem->remarks) }}" placeholder="Item note...">
                  </td>
                  <td class="text-center">
                    @if($received > 0)
                      <span class="text-muted" title="Sudah ada GR, tidak bisa dihapus"><i class="bx bx-lock-alt"></i></span>
                    @else
                      <button type="button" class="btn btn-sm btn-icon btn-outline-danger border-0 rounded-circle" onclick="removeRow({{ $idx }})" title="Remove item">
                        <i class="bx bx-trash"></i>
                      </button>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
            <tfoot>
              <tr class="bg-light">
                <td colspan="8" class="text-end fw-bold">Total PO (termasuk PPN)</td>
                <td class="text-end fw-bold text-primary"><span id="grandTotal">Rp 0</span></td>
                <td colspan="2"></td>
              </tr>
            </tfoot>
          </table>
        </div>

        {{-- Lines of the same RF that are on no active PO (e.g. removed earlier) can be added back --}}
        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
          <select id="addItemSelect" class="form-select form-select-sm" style="max-width: 420px;" @if($addableItems->isEmpty()) disabled @endif>
            @if($addableItems->isEmpty())
              <option value="">Tidak ada barang RF lain yang bisa ditambahkan</option>
            @else
              <option value="">-- Pilih barang dari RF untuk ditambahkan --</option>
              @foreach($addableItems as $add)
                @php $addPr = $add->prQty(); @endphp
                <option value="{{ $add->id }}" data-detail="{{ $add->rf_detail_no }}" data-name="{{ $add->product_name }}" data-uom="{{ $add->erpProduct?->uom?->uom_name ?: '-' }}" data-qty="{{ $addPr > 0 ? $addPr : $add->qty }}" data-cost="{{ $add->actual_cost > 0 ? $add->actual_cost : $add->unit_cost }}">{{ $add->rf_detail_no }} - {{ $add->product_name }}</option>
              @endforeach
            @endif
          </select>
          <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddItem" onclick="addItemRow()" @if($addableItems->isEmpty()) disabled @endif><i class="bx bx-plus me-1"></i>Tambah Barang</button>
        </div>
      </div>

      {{-- Tab 4: Attachments & Instructions --}}
      <div class="tab-pane fade" id="tab-attachments" role="tabpanel">
        <h6 class="fw-bold mb-3 text-primary"><i class="bx bx-paperclip me-1"></i>Attachments & Special Instructions</h6>
        
        <div class="row g-4">
          {{-- Existing Uploaded Attachments --}}
          <div class="col-12">
            <label class="form-label fw-semibold text-dark mb-2"><i class="bx bx-folder-open me-1 text-primary"></i>File yang Sudah Di-attach</label>
            @php
              $existingAttachments = $purchaseOrder->notesAttachments->where('type', 'attachment');
            @endphp
            @if($existingAttachments->count() > 0)
              <div class="row g-2">
                @foreach($existingAttachments as $att)
                  @php
                    $url = asset('storage/' . $att->file_path);
                    $ext = strtolower(pathinfo($att->file_name ?? $att->file_path, PATHINFO_EXTENSION));
                    $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                  @endphp
                  <div class="col-md-6 col-12" id="attachment-item-{{ $att->id }}">
                    <div class="border rounded-3 p-3 bg-white d-flex align-items-center justify-content-between shadow-sm">
                      <div class="d-flex align-items-center text-truncate me-2">
                        <div class="me-3 fs-3 text-{{ $isImage ? 'success' : ($ext === 'pdf' ? 'danger' : 'primary') }}">
                          <i class="bx {{ $isImage ? 'bx-image' : ($ext === 'pdf' ? 'bxs-file-pdf' : 'bx-file') }}"></i>
                        </div>
                        <div class="text-truncate">
                          <div class="fw-semibold text-dark text-truncate small" title="{{ $att->file_name }}">{{ $att->file_name }}</div>
                          <div class="text-muted" style="font-size: 0.72rem;">
                            Uploaded by {{ $att->user?->name ?: 'User' }} • {{ $att->created_at->format('d M Y H:i') }}
                          </div>
                        </div>
                      </div>
                      <div class="d-flex align-items-center gap-1">
                        <button type="button" class="btn btn-sm btn-icon btn-label-primary rounded-circle" onclick="showAttachmentModal({!! js_attr($url) !!}, {!! js_attr($att->file_name) !!})" title="Preview File">
                          <i class="bx bx-show"></i>
                        </button>
                        <a href="{{ $url }}" download="{{ $att->file_name }}" class="btn btn-sm btn-icon btn-label-secondary rounded-circle" title="Download File">
                          <i class="bx bx-download"></i>
                        </a>
                        <button type="button" class="btn btn-sm btn-icon btn-label-danger rounded-circle" onclick="deleteAttachment({{ $att->id }})" title="Hapus File">
                          <i class="bx bx-trash"></i>
                        </button>
                      </div>
                    </div>
                  </div>
                @endforeach
              </div>
            @else
              <div class="p-3 bg-light rounded-3 text-muted small border text-center">
                <i class="bx bx-info-circle me-1"></i>Belum ada file attachment yang tersimpan pada PO ini.
              </div>
            @endif
          </div>

          {{-- Upload New Attachments --}}
          <div class="col-md-6">
            <label class="form-label fw-semibold">Upload Additional Attachments</label>
            <div class="paste-dropzone" data-target="#po_attachments_edit_input">
              <input type="file" name="attachments[]" id="po_attachments_edit_input" class="d-none paste-file-input" accept=".jpg,.jpeg,.png,.pdf" multiple>
              <div class="dropzone-idle py-2">
                <i class="bx bx-cloud-upload dropzone-icon text-primary"></i>
                <div class="fw-semibold text-dark fs-7">Klik untuk Browse File atau <span class="badge bg-primary bg-opacity-10 text-primary px-2 py-0.5"><i class="bx bx-paste me-1"></i>Ctrl + V</span> Paste Screenshot</div>
                <div class="text-muted small" style="font-size: 0.75rem;">Mendukung multiple file (JPG, PNG, PDF)</div>
              </div>
              <div class="dropzone-preview d-none text-start"></div>
            </div>
            <div class="form-text mt-1"><i class="bx bx-info-circle me-1"></i>Bisa pilih beberapa file sekaligus atau paste screenshot berkali-kali.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-semibold">Other Instructions for Vendor</label>
            <textarea name="other_instructions" class="form-control rounded-3" rows="4" placeholder="Special delivery instructions, packaging requirements, or additional terms...">{{ old('other_instructions', $purchaseOrder->other_instructions) }}</textarea>
          </div>
        </div>
      </div>

    </div>

    {{-- Form Footer Actions --}}
    <div class="card-footer bg-light border-top py-3 px-4 d-flex align-items-center justify-content-between">
      <a href="{{ route('erp.purchase-orders.show', $purchaseOrder) }}" class="btn btn-label-secondary">Cancel</a>
      <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-outline-primary" id="btnPrev" style="display: none;" onclick="navigateTab(-1)"><i class="bx bx-chevron-left me-1"></i>Previous</button>
        <button type="button" class="btn btn-primary px-4 shadow-sm" id="btnNext" onclick="navigateTab(1)">Next Step<i class="bx bx-chevron-right ms-1"></i></button>
        <button type="submit" class="btn btn-success px-4 shadow-sm" id="btnSubmit" style="display: none;">
          <i class="bx bx-check-circle me-1"></i>Update PO Request
        </button>
      </div>
    </div>
  </form>
</div>

<script>
  const tabs = ['tab-supplier-btn', 'tab-delivery-btn', 'tab-items-btn', 'tab-attachments-btn'];
  let currentTabIndex = 0;

  function updateFooterButtons() {
    document.getElementById('btnPrev').style.display = currentTabIndex === 0 ? 'none' : 'inline-block';
    if (currentTabIndex === tabs.length - 1) {
      document.getElementById('btnNext').style.display = 'none';
      document.getElementById('btnSubmit').style.display = 'inline-block';
    } else {
      document.getElementById('btnNext').style.display = 'inline-block';
      document.getElementById('btnSubmit').style.display = 'none';
    }
  }

  function navigateTab(direction) {
    currentTabIndex += direction;
    if (currentTabIndex < 0) currentTabIndex = 0;
    if (currentTabIndex >= tabs.length) currentTabIndex = tabs.length - 1;
    
    const tabElement = document.getElementById(tabs[currentTabIndex]);
    const tab = new bootstrap.Tab(tabElement);
    tab.show();
  }

  document.addEventListener('DOMContentLoaded', () => {
    // Listen to tab clicks so buttons update if user clicks tabs directly
    document.querySelectorAll('button[data-bs-toggle="tab"]').forEach((tabBtn, index) => {
      tabBtn.addEventListener('shown.bs.tab', () => {
        currentTabIndex = index;
        updateFooterButtons();
      });
    });
    updateFooterButtons();
  });

  function removeRow(idx) {
    const row = document.querySelector(`tr[data-row="${idx}"]`);
    if (row) {
      // an added line goes back to the "Tambah Barang" list
      const opt = document.querySelector(`#addItemSelect option[value="${row.dataset.rfItem}"]`);
      if (opt) opt.hidden = false;
      row.remove();
    }
    checkPoQty();
  }

  let nextRowIdx = 1000;
  function addItemRow() {
    const select = document.getElementById('addItemSelect');
    const opt = select.options[select.selectedIndex];
    if (!opt || !opt.value) return;
    const idx = nextRowIdx++;
    const esc = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
    const tr = document.createElement('tr');
    tr.dataset.row = idx;
    tr.dataset.received = 0;
    tr.dataset.rfItem = opt.value;
    tr.innerHTML = `
      <td><input type="hidden" name="items[${idx}][request_form_item_id]" value="${esc(opt.value)}"><span class="fw-semibold text-dark">${esc(opt.dataset.detail)}</span></td>
      <td><div class="fw-bold text-dark">${esc(opt.dataset.name)}</div><div class="small text-success">Ditambahkan</div></td>
      <td><span class="badge bg-label-secondary">${esc(opt.dataset.uom)}</span></td>
      <td><span class="fw-semibold">${Number(opt.dataset.qty).toLocaleString('id-ID', {minimumFractionDigits: 2})}</span></td>
      <td><input type="number" step="0.01" min="0" name="items[${idx}][qty]" class="form-control form-control-sm rounded-2 item-qty fw-bold" value="${esc(opt.dataset.qty)}" oninput="calculateRow(${idx})"><div class="invalid-feedback qty-feedback"></div></td>
      <td><input type="number" step="0.01" name="items[${idx}][unit_cost]" class="form-control form-control-sm rounded-2 item-cost" value="${esc(opt.dataset.cost || 0)}" oninput="calculateRow(${idx})"></td>
      <td><input type="number" step="0.01" min="0" max="100" name="items[${idx}][tax_percent]" class="form-control form-control-sm rounded-2 item-tax-percent" value="11" oninput="calculateRow(${idx})"></td>
      <td class="text-end"><span class="row-tax text-muted">Rp 0</span></td>
      <td class="text-end fw-bold text-primary"><span class="row-total">Rp 0</span></td>
      <td><input type="text" name="items[${idx}][remarks]" class="form-control form-control-sm rounded-2" placeholder="Item note..."></td>
      <td class="text-center"><button type="button" class="btn btn-sm btn-icon btn-outline-danger border-0 rounded-circle" onclick="removeRow(${idx})" title="Remove item"><i class="bx bx-trash"></i></button></td>`;
    document.querySelector('#itemsTable tbody').appendChild(tr);
    opt.hidden = true;
    select.value = '';
    calculateRow(idx);
  }

  const fmtRp = (v) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(v);

  // A line already received (GR) cannot go under what was received. Save needs one line with qty > 0.
  // Also shows the grand total and whether this revision needs a new approval round.
  function checkPoQty() {
    let bad = false;
    let any = false;
    let grand = 0;
    document.querySelectorAll('tr[data-row]').forEach((row) => {
      const input = row.querySelector('.item-qty');
      const qty = parseFloat(input.value) || 0;
      const received = parseFloat(row.dataset.received) || 0;
      const under = received > 0 && qty + 0.00001 < received;
      input.classList.toggle('is-invalid', under);
      const fb = row.querySelector('.qty-feedback');
      if (fb && under) fb.textContent = 'Tidak boleh kurang dari yang sudah diterima (' + received.toLocaleString('id-ID') + '). Buat Retur dulu.';
      if (under) bad = true;
      if (qty > 0) any = true;
      const cost = parseFloat(row.querySelector('.item-cost').value) || 0;
      const pct = parseFloat(row.querySelector('.item-tax-percent').value) || 0;
      grand += qty > 0 ? qty * cost + Math.round(qty * cost * pct / 100) : 0;
    });
    const gt = document.getElementById('grandTotal');
    if (gt) gt.textContent = fmtRp(grand);
    const notice = document.getElementById('revisionNotice');
    if (notice) {
      const basis = parseFloat(notice.dataset.basis) || 0;
      const verdict = document.getElementById('revisionVerdict');
      if (grand > basis + 0.5) {
        verdict.className = 'mt-1 fw-semibold text-danger';
        verdict.textContent = 'Total baru ' + fmtRp(grand) + ' lebih besar: PO akan diajukan ulang untuk approval.';
      } else {
        verdict.className = 'mt-1 fw-semibold text-success';
        verdict.textContent = 'Total baru ' + fmtRp(grand) + ': tidak perlu approval ulang.';
      }
    }
    const btn = document.getElementById('btnSubmit');
    if (btn) btn.disabled = bad || !any;
  }

  function calculateRow(idx) {
    checkPoQty();
    const row = document.querySelector(`tr[data-row="${idx}"]`);
    if (!row) return;

    const qty = parseFloat(row.querySelector('.item-qty').value) || 0;
    const cost = parseFloat(row.querySelector('.item-cost').value) || 0;
    const pct = parseFloat(row.querySelector('.item-tax-percent').value) || 0;
    // PPN = qty x unit cost x PPN%, rounded to the rupiah (same as the server)
    const tax = Math.round(qty * cost * pct / 100);
    row.querySelector('.row-tax').textContent = fmtRp(tax);
    row.querySelector('.row-total').textContent = fmtRp((qty * cost) + tax);
  }

  // Calculate all rows on load
  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('tr[data-row]').forEach((row) => {
      const idx = row.getAttribute('data-row');
      calculateRow(idx);
    });

    // Autofill supplier details
    const supplierSelect = document.querySelector('select[name="supplier_id"]');
    const contactSelect = document.getElementById('contact_person');
    if (supplierSelect) {
      supplierSelect.addEventListener('change', function() {
        const option = this.options[this.selectedIndex];
        
        if (contactSelect) {
          contactSelect.innerHTML = '<option value="">-- Select Contact Person --</option>';
          if (option && option.value) {
            const contactsStr = option.getAttribute('data-contacts') || '[]';
            const contacts = JSON.parse(contactsStr);
            contacts.forEach(c => {
              const opt = document.createElement('option');
              opt.value = c.contact_name;
              opt.textContent = c.contact_name + (c.title ? ' (' + c.title + ')' : '');
              contactSelect.appendChild(opt);
            });
            if (contacts.length > 0) {
              contactSelect.value = contacts[0].contact_name;
            }
          }
        }

        if (option && option.value) {
          const updateField = (selector, val) => {
            const el = document.querySelector(selector);
            if (el) el.value = val || '';
          };

          updateField('textarea[name="address"]', option.dataset.address);
          updateField('input[name="bank_account"]', option.dataset.bank);
          updateField('input[name="transfer_to"]', option.dataset.bank);
          const ptSelect = document.querySelector('select[name="payment_terms"]');
          if (ptSelect && option.dataset.paymentTerms) {
            const match = Array.from(ptSelect.options).find(o => o.value === option.dataset.paymentTerms);
            if (match) ptSelect.value = match.value;
          }
        } else {
          ['textarea[name="address"]', 'input[name="bank_account"]', 'input[name="transfer_to"]', 'select[name="payment_terms"]'].forEach(sel => {
            const el = document.querySelector(sel);
            if (el) el.value = '';
          });
        }
      });
    }
  });

  function showAttachmentModal(url, filename) {
    const modalEl = document.getElementById('attachmentModal');
    if (!modalEl) return;
    const modal = new bootstrap.Modal(modalEl);
    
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
    }, 300);
  }

  function deleteAttachment(id) {
    Swal.fire({
      title: 'Hapus Attachment?',
      text: 'File yang dihapus tidak dapat dikembalikan.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#ff3e1d',
      cancelButtonColor: '#8592a3',
      confirmButtonText: 'Ya, Hapus!',
      cancelButtonText: 'Batal'
    }).then((result) => {
      if (result.isConfirmed) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
        fetch(`{{ url('erp/purchase-orders/attachments') }}/${id}`, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json',
            'Content-Type': 'application/json'
          }
        })
        .then(response => {
          if (response.ok || response.redirected) {
            const item = document.getElementById(`attachment-item-${id}`);
            if (item) {
              item.remove();
            }
            Swal.fire({
              icon: 'success',
              title: 'Terhapus!',
              text: 'File attachment berhasil dihapus.',
              timer: 1500,
              showConfirmButton: false
            });
          } else {
            throw new Error('Gagal menghapus file.');
          }
        })
        .catch(err => {
          Swal.fire('Error', err.message || 'Terjadi kesalahan saat menghapus.', 'error');
        });
      }
    });
  }
</script>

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
@include('erp.purchase_orders._tab_validation', ['formId' => 'poEditForm'])
@endsection

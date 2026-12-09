@extends('layouts.home')

@section('title', 'Work Items')

@section('content')
<style>
    .swal2-container{ z-index:20000 !important; }
</style>
<div class="container-xxl flex-grow-1 container-p-y">

  {{-- TOP BAR --}}
  <div class="card mb-3">
    <div class="card-body py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <label class="form-label mb-0 small text-uppercase fw-bold text-muted me-1">SHOW</label>
        <select id="pageLength" class="form-select form-select-sm" style="width:80px;">
          <option value="10" selected>10</option>
          <option value="25">25</option>
          <option value="50">50</option>
        </select>
        <span class="text-muted small ms-2">entries</span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <div class="input-group input-group-sm">
          <span class="input-group-text"><i class="bx bx-search"></i></span>
          <input type="text" id="dtSearch" class="form-control form-control-sm" placeholder="Search WID...">
        </div>
        @if(auth()->user()->hasPermission('work_items.create') || auth()->user()->hasPermission('budgets.create'))
          <button class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalCreate">
            <i class="bx bx-plus me-1"></i> Add Work Item (WID)
          </button>
        @endif
      </div>
    </div>
  </div>

  {{-- TABLE CARD --}}
  <div class="card">
    <div class="table-responsive">
      <table id="dtWorkItems" class="table table-hover align-middle mb-0 w-100">
        <thead class="table-light">
          <tr>
            <th style="width:8%;" class="text-uppercase fw-bold small">NO</th>
            <th class="text-uppercase fw-bold small">SUB PROJECT</th>
            <th style="width:12%;" class="text-uppercase fw-bold small">WID CODE</th>
            <th class="text-uppercase fw-bold small">WID NAME</th>
            <th class="text-uppercase fw-bold small text-end">ALLOCATED</th>
            <th class="text-uppercase fw-bold small text-end">REMAINING</th>
            <th style="width:10%;" class="text-uppercase fw-bold small text-center">ACTIONS</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>
</div>

{{-- CREATE MODAL --}}
<div class="modal fade" id="modalCreate" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form id="formCreate" class="modal-content" method="POST" action="{{ route('erp.work-items.store') }}">
      @csrf
      <div class="modal-header border-bottom">
        <h5 class="modal-title fw-bold"><i class="bx bx-plus-circle me-2 text-primary"></i>Add Work Item</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Sub Project <span class="text-danger">*</span></label>
          <select name="sub_project_id" id="create_sub_project_id" class="form-select" required>
            <option value="">-- Select Sub Project --</option>
            @foreach($subProjects as $sp)
              <option value="{{ $sp->id }}" data-available="{{ $sp->available_budget }}" data-parent="{{ $sp->budgetCustomer ? 'Jatah '.$sp->budgetCustomer->label : ($sp->budgetParent->name ?? '').' ('.($sp->budgetParent->budget_code ?? '').')' }}">
                {{ $sp->budgetParent->budget_code ?? '' }}{{ $sp->customer ? ' / '.$sp->customer->customer_code : '' }} | {{ $sp->sub_project_code }} - {{ $sp->name }}
              </option>
            @endforeach
          </select>
          <div id="create_budget_hint" class="alert alert-info py-2 px-3 mt-2 d-none small">
            <i class="bx bx-info-circle me-1"></i> <span id="create_budget_hint_text"></span>
          </div>
        </div>
        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="form-label fw-semibold mb-0">WID Code <span class="text-danger">*</span></label>
            <span class="badge bg-label-primary px-2 py-0" style="font-size: 11px;"><i class="bx bx-lock-alt me-1"></i>Otomatis (Terkunci)</span>
          </div>
          <input name="wid_code" id="create_wid_code" class="form-control bg-light fw-bold text-primary" required placeholder="Pilih Sub Project terlebih dahulu..." maxlength="50" readonly style="cursor: not-allowed;">
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Work Item Name <span class="text-danger">*</span></label>
          <input name="name" class="form-control" required placeholder="Area, e.g. Sumatra, Jabodetabek">
        </div>
        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="form-label fw-semibold mb-0">Allocated Budget (IDR) <span class="text-danger">*</span></label>
            <button type="button" class="btn btn-xs btn-outline-info py-0 px-2 rounded-pill d-none" id="btnMaxBudgetCreate" style="font-size: 11px;">
              <i class="bx bx-bolt-circle me-1"></i>Gunakan Sisa Maksimal
            </button>
          </div>
          <input type="number" name="allocated_budget" id="create_allocated_budget" class="form-control" required min="0.01" step="0.01" placeholder="e.g. 50000000">
          <div class="invalid-feedback" id="create_budget_error"></div>
        </div>
      </div>
      <div class="modal-footer border-top">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal" type="button">Cancel</button>
        <button class="btn btn-primary" type="submit" id="btnCreate"><i class="bx bx-save me-1"></i>Save</button>
      </div>
    </form>
  </div>
</div>

{{-- EDIT MODAL --}}
<div class="modal fade" id="modalEdit" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form id="formEdit" class="modal-content" method="POST">
      @csrf
      <input type="hidden" name="_method" value="PUT">
      <input type="hidden" name="edit_id" id="edit_id">
      <div class="modal-header border-bottom">
        <h5 class="modal-title fw-bold"><i class="bx bx-edit-alt me-2 text-warning"></i>Edit Work Item</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Sub Project <span class="text-danger">*</span></label>
          <select name="sub_project_id" id="edit_sub_project_id" class="form-select" required>
            @foreach($subProjects as $sp)
              <option value="{{ $sp->id }}" data-available="{{ $sp->available_budget }}" data-parent="{{ $sp->budgetCustomer ? 'Jatah '.$sp->budgetCustomer->label : ($sp->budgetParent->name ?? '').' ('.($sp->budgetParent->budget_code ?? '').')' }}">
                {{ $sp->budgetParent->budget_code ?? '' }}{{ $sp->customer ? ' / '.$sp->customer->customer_code : '' }} | {{ $sp->sub_project_code }} - {{ $sp->name }}
              </option>
            @endforeach
          </select>
          <div id="edit_budget_hint" class="alert alert-info py-2 px-3 mt-2 d-none small">
            <i class="bx bx-info-circle me-1"></i> <span id="edit_budget_hint_text"></span>
          </div>
        </div>
        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="form-label fw-semibold mb-0">WID Code <span class="text-danger">*</span></label>
            <span class="badge bg-label-secondary px-2 py-0" style="font-size: 11px;"><i class="bx bx-lock-alt me-1"></i>Terkunci</span>
          </div>
          <input name="wid_code" id="edit_wid_code" class="form-control bg-light fw-bold text-primary" required maxlength="50" readonly style="cursor: not-allowed;">
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Work Item Name <span class="text-danger">*</span></label>
          <input name="name" id="edit_name" class="form-control" required placeholder="Area, e.g. Sumatra, Jabodetabek">
        </div>
        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="form-label fw-semibold mb-0">Allocated Budget (IDR) <span class="text-danger">*</span></label>
            <button type="button" class="btn btn-xs btn-outline-info py-0 px-2 rounded-pill d-none" id="btnMaxBudgetEdit" style="font-size: 11px;">
              <i class="bx bx-bolt-circle me-1"></i>Gunakan Sisa Maksimal
            </button>
          </div>
          <input type="number" name="allocated_budget" id="edit_allocated_budget" class="form-control" required min="0.01" step="0.01">
          <div class="invalid-feedback" id="edit_budget_error"></div>
        </div>
      </div>
      <div class="modal-footer border-top">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal" type="button">Cancel</button>
        <button class="btn btn-warning text-white" type="submit" id="btnEdit"><i class="bx bx-save me-1"></i>Update</button>
      </div>
    </form>
  </div>
</div>

@push('scripts')
<script>
$(function () {
    const CSRF = $('meta[name="csrf-token"]').attr('content');

    const DT = $('#dtWorkItems').DataTable({
        processing: true,
        serverSide: true,
        searching: false,
        ajax: {
            url: "{{ route('erp.work-items.datatable') }}",
            type: "POST",
            headers: { 'X-CSRF-TOKEN': CSRF }
        },
        columns: [
            { data: 'rownum',             name: 'id',                 className: 'align-middle fw-semibold', orderable: false },
            { data: 'sub_project',        name: 'subProject.name',    className: 'align-middle' },
            { data: 'wid_code',           name: 'wid_code',           className: 'align-middle fw-bold' },
            { data: 'name',               name: 'name',               className: 'align-middle' },
            { data: 'allocated_budget',   name: 'allocated_budget',   className: 'align-middle text-end text-primary fw-semibold' },
            { data: 'remaining_budget',   name: 'remaining_budget',   className: 'align-middle text-end text-success fw-semibold' },
            { data: 'actions',            orderable: false, searchable: false, className: 'text-center align-middle' },
        ],
        dom: 'tip',
        language: { processing: '<div class="spinner-border spinner-border-sm text-primary"></div>' }
    });

    $('#pageLength').on('change', function () { DT.page.len(+this.value).draw(); });
    $('#dtSearch').on('keyup change', function () { DT.search(this.value).draw(); });

    const toast = (msg, icon='success') =>
        Swal.fire({ icon, title: msg, timer: 2000, showConfirmButton: false, toast: true, position: 'top-end' });

    const rupiah = v => 'Rp ' + new Intl.NumberFormat('id-ID').format(v);

    // The WID being edited: its own allocation counts as available again when it stays in the same Sub Project.
    let editing = { subProjectId: null, allocated: 0 };

    const FORMS = {
        create: { select: '#create_sub_project_id', input: '#create_allocated_budget', error: '#create_budget_error',
                  hint: '#create_budget_hint', hintText: '#create_budget_hint_text', maxBtn: '#btnMaxBudgetCreate', save: '#btnCreate' },
        edit:   { select: '#edit_sub_project_id', input: '#edit_allocated_budget', error: '#edit_budget_error',
                  hint: '#edit_budget_hint', hintText: '#edit_budget_hint_text', maxBtn: '#btnMaxBudgetEdit', save: '#btnEdit' },
    };

    function availableFor(mode) {
        const opt = $(FORMS[mode].select).find('option:selected');
        if (!opt.val()) return null;
        let available = parseFloat(opt.data('available') || 0);
        if (mode === 'edit' && String(opt.val()) === String(editing.subProjectId)) {
            available += editing.allocated;
        }
        return Math.round(available * 100) / 100;
    }

    // Shows the jatah left; refuses (Save disabled) when it is used up or the amount goes over it.
    function checkBudget(mode) {
        const f = FORMS[mode];
        const opt = $(f.select).find('option:selected');
        const available = availableFor(mode);
        const hint = $(f.hint), input = $(f.input), save = $(f.save);
        let blocked = false, message = '';

        if (available === null) {
            hint.addClass('d-none');
            $(f.maxBtn).addClass('d-none');
        } else {
            const parentName = opt.data('parent') || '-';
            const empty = available <= 0;
            $(f.hintText).html(`Pagu Induk: <strong>${parentName}</strong><br>Sisa Anggaran Tersedia: <strong class="${empty ? 'text-danger' : 'text-success'}">${rupiah(available)}</strong>`
                + (empty ? '<br><strong>Jatah sudah habis.</strong> WID baru tidak bisa disimpan. Naikkan jatah di Budget Parent / Budget Customer atau kurangi alokasi WID lain dulu.' : ''));
            hint.removeClass('d-none alert-info alert-danger').addClass(empty ? 'alert-danger' : 'alert-info');
            $(f.maxBtn).toggleClass('d-none', empty).data('available', available);

            const amount = parseFloat(input.val() || 0);
            if (empty) {
                blocked = true;
            } else if (amount > available + 0.005) {
                blocked = true;
                message = `Melebihi sisa jatah. Maksimal ${rupiah(available)}.`;
            }
        }

        input.toggleClass('is-invalid', message !== '');
        $(f.error).text(message);
        save.prop('disabled', blocked);
        return !blocked;
    }

    $('#create_sub_project_id').on('change', function() {
        const spId = $(this).val();
        checkBudget('create');

        if (spId) {
            fetch("{{ route('erp.work-items.next-code') }}?sub_project_id=" + spId)
                .then(r => r.json())
                .then(data => {
                    if (data.wid_code) {
                        $('#create_wid_code').val(data.wid_code);
                    }
                });
        } else {
            $('#create_wid_code').val('');
        }
    });

    $('#edit_sub_project_id').on('change', function() {
        checkBudget('edit');
    });

    // No silent capping: an amount over the jatah is shown as an error and Save stays disabled.
    $('#create_allocated_budget').on('input change blur', function() { checkBudget('create'); });
    $('#edit_allocated_budget').on('input change blur', function() { checkBudget('edit'); });

    // Max Budget Shortcut Buttons
    $('#btnMaxBudgetCreate').on('click', function() {
        const available = $(this).data('available') || 0;
        $('#create_allocated_budget').val(available).trigger('change');
    });

    $('#btnMaxBudgetEdit').on('click', function() {
        const available = $(this).data('available') || 0;
        $('#edit_allocated_budget').val(available).trigger('change');
    });

    $('#formCreate').on('submit', async function (e) {
        e.preventDefault();
        if (!checkBudget('create')) return;
        const btn = $('#btnCreate');
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');
        try {
            const res = await fetch(this.action, { method: 'POST', body: new FormData(this), headers: { 'X-CSRF-TOKEN': CSRF } });
            const json = await res.json();
            if (!res.ok) throw new Error(json.message || Object.values(json.errors||{}).flat().join('\n'));
            bootstrap.Modal.getInstance($('#modalCreate')[0]).hide();
            this.reset();
            $('#create_sub_project_id').val('').trigger('change');
            // the jatah numbers on the page are now out of date
            setTimeout(() => location.reload(), 800);
            DT.ajax.reload(null, false);
            toast('Work Item created successfully!');
        } catch (err) {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan WID',
                html: `<div class="text-start" style="white-space: pre-line; font-size: 14px;">${err.message}</div>`,
                confirmButtonColor: '#696cff'
            });
        } finally {
            btn.html('<i class="bx bx-save me-1"></i>Save');
            checkBudget('create');
        }
    });

    window.openEdit = function (id, sub_project_id, wid_code, name, allocated_budget) {
        editing = { subProjectId: sub_project_id, allocated: parseFloat(allocated_budget || 0) };
        $('#edit_id').val(id);
        $('#edit_allocated_budget').val(allocated_budget);
        $('#edit_sub_project_id').val(sub_project_id).trigger('change');
        $('#edit_wid_code').val(wid_code);
        $('#edit_name').val(name);
        $('#formEdit').attr('action', "{{ route('erp.work-items.update', ':id') }}".replace(':id', id));
        new bootstrap.Modal($('#modalEdit')[0]).show();
    };

    $('#formEdit').on('submit', async function (e) {
        e.preventDefault();
        if (!checkBudget('edit')) return;
        const btn = $('#btnEdit');
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Saving...');
        try {
            const res = await fetch(this.action, { method: 'POST', body: new FormData(this), headers: { 'X-CSRF-TOKEN': CSRF } });
            const json = await res.json();
            if (!res.ok) throw new Error(json.message || Object.values(json.errors||{}).flat().join('\n'));
            bootstrap.Modal.getInstance($('#modalEdit')[0]).hide();
            toast('Work Item updated successfully!');
            // the jatah numbers on the page are now out of date
            setTimeout(() => location.reload(), 800);
        } catch (err) {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Memperbarui WID',
                html: `<div class="text-start" style="white-space: pre-line; font-size: 14px;">${err.message}</div>`,
                confirmButtonColor: '#696cff'
            });
        } finally {
            btn.html('<i class="bx bx-save me-1"></i>Update');
            checkBudget('edit');
        }
    });

    window.deleteItem = async function (id) {
        const ask = await Swal.fire({
            icon: 'warning', title: 'Delete Work Item?',
            text: 'Allocated budget WID ini akan kembali ke Budget Parent. WID yang masih dipakai Annual Budget Plan, kasbon, deklarasi, atau Request Form tidak bisa dihapus.',
            showCancelButton: true, confirmButtonColor: '#d33',
            confirmButtonText: 'Yes, delete', cancelButtonText: 'Cancel'
        });
        if (!ask.isConfirmed) return;
        try {
            const fd = new FormData();
            fd.append('_token', CSRF);
            fd.append('_method', 'DELETE');
            const res = await fetch("{{ route('erp.work-items.destroy', ':id') }}".replace(':id', id), {
                method: 'POST', body: fd, headers: { 'Accept': 'application/json' }
            });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(body.message || 'Delete failed');
            DT.ajax.reload(null, false);
            toast(body.success || 'Work Item deleted', 'success');
        } catch (err) {
            Swal.fire({ icon:'error', title:'Gagal Hapus', text: err.message, customClass: { htmlContainer: 'text-start' } });
        }
    };

    // Initialize Select2
    $('#create_sub_project_id').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#modalCreate')
    });
    $('#edit_sub_project_id').select2({
        theme: 'bootstrap-5',
        dropdownParent: $('#modalEdit')
    });

    // Live refresh: another user created/edited/deleted a work item.
    window.addEventListener('erp-live-update', function (e) {
        if (e.detail.record_type === 'work_item') {
            DT.ajax.reload(null, false);
        }
    });
});
</script>
@endpush
@endsection

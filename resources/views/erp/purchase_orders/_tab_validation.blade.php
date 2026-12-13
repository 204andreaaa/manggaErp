{{--
  PO form tabs: Save sits on the last tab, so a required field left empty on another tab
  used to block saving without any message. On Save (and after a server-side error) this
  opens the tab with the problem, marks the tabs that need attention and lists what is missing.
  Include with ['formId' => 'poCreateForm' | 'poEditForm'].
--}}
<style>
  .po-nav-tabs .nav-link.po-tab-error { color: #dc2626 !important; }
  .po-nav-tabs .nav-link.po-tab-error.active { border-bottom-color: #dc2626 !important; }
</style>
<script>
  (function () {
    const form = document.getElementById(@json($formId));
    if (!form) return;

    const alertBox = document.createElement('div');
    alertBox.id = 'poTabAlert';
    alertBox.className = 'alert alert-danger mx-4 mt-3 mb-0 d-none';
    alertBox.setAttribute('role', 'alert');
    const content = form.querySelector('.tab-content');
    content.parentNode.insertBefore(alertBox, content);

    const tabButton = (pane) => form.querySelector('[data-bs-target="#' + pane.id + '"]');
    const tabName = (pane) => {
      const btn = tabButton(pane);
      if (!btn) return pane.id;
      const clone = btn.cloneNode(true);
      clone.querySelectorAll('.badge').forEach((b) => b.remove());
      return clone.textContent.trim();
    };
    const fieldName = (el) => {
      const cell = el.closest('td');
      if (cell) {
        const table = cell.closest('table');
        const th = table && table.querySelectorAll('thead th')[cell.cellIndex];
        const row = cell.closest('tr');
        const rows = row ? [...row.parentNode.children].filter((r) => r.matches('tr')) : [];
        return 'baris ' + (rows.indexOf(row) + 1) + ' ' + (th ? th.textContent.trim() : (el.name || 'isian'));
      }
      const group = el.closest('[class*="col-"], .mb-3');
      const label = group && group.querySelector('label');
      return label ? label.textContent.replace('*', '').trim() : (el.name || 'isian');
    };

    function clearTabs() {
      form.querySelectorAll('[data-bs-toggle="tab"].po-tab-error').forEach((btn) => {
        btn.classList.remove('po-tab-error');
        btn.querySelectorAll('.po-tab-dot').forEach((d) => d.remove());
      });
    }
    function markTab(pane) {
      const btn = tabButton(pane);
      if (btn && !btn.classList.contains('po-tab-error')) {
        btn.classList.add('po-tab-error');
        btn.insertAdjacentHTML('beforeend', '<span class="badge bg-danger rounded-pill ms-1 po-tab-dot" title="Ada isian yang belum benar">!</span>');
      }
    }
    function openTab(pane) {
      const btn = tabButton(pane);
      if (btn && window.bootstrap) bootstrap.Tab.getOrCreateInstance(btn).show();
    }

    /** true when the form may be sent; otherwise shows where the problems are. */
    function check() {
      clearTabs();
      const invalid = [...form.querySelectorAll('input, select, textarea')]
        .filter((el) => !el.disabled && el.willValidate && !el.checkValidity());
      if (!invalid.length) {
        alertBox.classList.add('d-none');
        return true;
      }
      const perTab = new Map();
      invalid.forEach((el) => {
        el.classList.add('is-invalid');
        const pane = el.closest('.tab-pane');
        if (!pane) return;
        markTab(pane);
        const key = tabName(pane);
        if (!perTab.has(key)) perTab.set(key, []);
        const name = fieldName(el);
        if (!perTab.get(key).includes(name)) perTab.get(key).push(name);
      });
      const esc = (s) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
      alertBox.innerHTML = '<div class="fw-bold mb-1"><i class="bx bx-error-circle me-1"></i>PO belum bisa disimpan, masih ada yang belum diisi / belum benar:</div><ul class="mb-0 small ps-3">'
        + [...perTab].map(([tab, fields]) => '<li>Tab <b>' + esc(tab) + '</b>: ' + esc(fields.join(', ')) + '</li>').join('')
        + '</ul>';
      alertBox.classList.remove('d-none');

      const first = invalid[0];
      const pane = first.closest('.tab-pane');
      if (pane) openTab(pane);
      setTimeout(() => {
        first.focus({ preventScroll: true });
        alertBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (first.reportValidity) first.reportValidity();
      }, 250);
      return false;
    }

    // Save: check every tab first (the browser alone would block silently on a hidden tab).
    form.querySelectorAll('button[type="submit"]').forEach((btn) => {
      btn.addEventListener('click', (e) => { if (!check()) e.preventDefault(); });
    });
    // any other way the browser refuses the form (e.g. Enter in a field)
    let pending = false;
    form.addEventListener('invalid', (e) => {
      e.preventDefault();
      if (pending) return;
      pending = true;
      setTimeout(() => { pending = false; check(); }, 0);
    }, true);
    // a fixed field loses its red mark
    form.addEventListener('input', (e) => {
      if (e.target.classList.contains('is-invalid') && e.target.checkValidity()) e.target.classList.remove('is-invalid');
    });
    form.addEventListener('change', (e) => {
      if (e.target.classList.contains('is-invalid') && e.target.checkValidity()) e.target.classList.remove('is-invalid');
    });

    // after a server-side error: mark the tabs with errors and open the first one
    document.addEventListener('DOMContentLoaded', () => {
      const withErrors = [...form.querySelectorAll('.tab-pane')].filter((p) => p.querySelector('.is-invalid'));
      withErrors.forEach(markTab);
      if (withErrors.length) openTab(withErrors[0]);
    });
  })();
</script>

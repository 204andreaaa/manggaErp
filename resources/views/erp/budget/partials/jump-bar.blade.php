{{--
  Related lists as tabs. Expects: $sections [id => [label, count]]; each list is
  a .sf-card with id="rel-<id>" further down the page. Only the chosen tab's
  list shows; the choice is kept in the address (#rel-<id>) so a reload or a
  shared link opens the same tab.
--}}
<div class="sf-tabs" role="tablist">
  @foreach($sections as $id => [$label, $count])
    <button type="button" class="sf-tab" role="tab" data-sf-target="rel-{{ $id }}">{{ $label }} <span class="sf-count">{{ $count }}</span></button>
  @endforeach
</div>

@once
@push('scripts')
<script>
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.sf-tabs').forEach(function (bar) {
      const tabs = Array.from(bar.querySelectorAll('.sf-tab'));
      const panes = tabs.map(t => document.getElementById(t.dataset.sfTarget)).filter(Boolean);
      if (!panes.length) return;
      const wrap = bar.closest('.sf-wrap') || document.body;
      wrap.classList.add('sf-tabbed');
      panes.forEach(p => p.setAttribute('data-sf-tab', ''));

      const open = function (id, keep) {
        tabs.forEach(t => t.classList.toggle('active', t.dataset.sfTarget === id));
        panes.forEach(p => p.classList.toggle('sf-tab-on', p.id === id));
        if (keep) history.replaceState(null, '', '#' + id);
      };
      tabs.forEach(t => t.addEventListener('click', () => open(t.dataset.sfTarget, true)));

      const fromHash = location.hash.slice(1);
      open(panes.some(p => p.id === fromHash) ? fromHash : panes[0].id, false);

      panes.forEach(paginate);
    });

    /* each tab's table: search box, 10/25/50 rows a page, Previous / Next */
    function paginate(pane) {
      const table = pane.querySelector('table.sf-table');
      if (!table || !table.tBodies.length) return;
      const rows = Array.from(table.tBodies[0].rows);
      if (!rows.length) return;
      const box = table.closest('.table-responsive') || table;

      const tools = document.createElement('div');
      tools.className = 'sf-list-tools';
      tools.innerHTML = '<div class="input-group input-group-sm sf-search"><span class="input-group-text"><i class="bx bx-search"></i></span>'
        + '<input type="search" class="form-control" placeholder="Cari di daftar ini..."></div>'
        + '<div class="d-flex align-items-center gap-2 small"><span>Tampilkan</span><select class="form-select form-select-sm" style="width:auto">'
        + '<option>10</option><option>25</option><option>50</option></select></div>';
      box.parentNode.insertBefore(tools, box);

      const pager = document.createElement('div');
      pager.className = 'sf-pager';
      box.parentNode.insertBefore(pager, box.nextSibling);

      const search = tools.querySelector('input');
      const size = tools.querySelector('select');
      const text = rows.map(r => r.textContent.toLowerCase());
      let page = 1;

      const btn = (label, target, disabled, active) =>
        '<button type="button" class="btn btn-sm ' + (active ? 'btn-primary' : 'btn-outline-secondary') + '"'
        + (disabled ? ' disabled' : '') + ' data-page="' + target + '">' + label + '</button>';

      const draw = function () {
        const q = search.value.trim().toLowerCase();
        const hits = rows.filter((r, i) => !q || text[i].includes(q));
        const per = parseInt(size.value, 10);
        const pages = Math.max(1, Math.ceil(hits.length / per));
        page = Math.min(Math.max(1, page), pages);
        const from = (page - 1) * per;
        rows.forEach(r => { r.style.display = 'none'; });
        hits.slice(from, from + per).forEach(r => { r.style.display = ''; });

        let nums = '';
        const start = Math.max(1, Math.min(page - 2, pages - 4));
        for (let p = start; p <= Math.min(pages, start + 4); p++) nums += btn(p, p, false, p === page);
        pager.innerHTML = '<span class="small">' + (hits.length
            ? 'Menampilkan ' + (from + 1) + '–' + Math.min(from + per, hits.length) + ' dari ' + hits.length + (q ? ' (hasil cari dari ' + rows.length + ')' : '')
            : 'Tidak ada yang cocok dengan "' + search.value.replace(/[<>&"]/g, '') + '"') + '</span>'
          + '<div class="d-flex gap-1 flex-wrap">' + btn('Previous', page - 1, page <= 1) + nums + btn('Next', page + 1, page >= pages) + '</div>';
      };

      pager.addEventListener('click', function (e) {
        const b = e.target.closest('button[data-page]');
        if (b && !b.disabled) { page = parseInt(b.dataset.page, 10); draw(); }
      });
      search.addEventListener('input', () => { page = 1; draw(); });
      size.addEventListener('change', () => { page = 1; draw(); });
      draw();
    }
  });
</script>
@endpush
@endonce

@once
@push('styles')
<style>
  .sf-list-tools { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 18px; border-bottom: 1px solid var(--sf-line); }
  .sf-list-tools .sf-search { max-width: 320px; }
  .sf-pager { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 18px; border-top: 1px solid var(--sf-line); }
  .sf-tabbed .sf-card[data-sf-tab] .table-responsive { max-height: 560px; overflow-y: auto; }
  .sf-tabbed .sf-card[data-sf-tab] .sf-table thead th { position: sticky; top: 0; z-index: 2; }
</style>
@endpush
@endonce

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
    });
  });
</script>
@endpush
@endonce

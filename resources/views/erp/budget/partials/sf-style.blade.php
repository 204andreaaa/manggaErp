{{--
  Shared look of the budget detail pages (Budget Parent, Sub Project, WID,
  Budget Plans, Kasbon, Expense Declaration, Pengeluaran Departemen): a header
  card, number tiles (stat-cards), an info grid (sf-fields) and the related
  lists as tabs (jump-bar). Set the page colour on the wrapper with
  style="--sf-accent: #..." (defaults to the ERP primary). The class names keep
  their old sf- prefix so the pages did not need renaming.
--}}
@once
@push('styles')
<style>
  .sf-wrap { --sf-accent: var(--bs-primary, #696cff); --sf-card: var(--bg-card, #fff); --sf-line: var(--border-color, #e7e9ee); --sf-muted: var(--text-muted, #8592a3); --sf-soft: var(--table-header, #f7f8fa); }

  /* header */
  .sf-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 18px;
    padding: 18px 20px; border-radius: 14px; background: var(--sf-card); border: 1px solid var(--sf-line);
    background-image: linear-gradient(120deg, color-mix(in srgb, var(--sf-accent) 14%, transparent), transparent 60%); }
  .sf-head .sf-object { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--sf-accent); line-height: 1.1; margin-bottom: 4px; }
  .sf-head .sf-name { font-size: 1.4rem; font-weight: 700; line-height: 1.2; }
  .sf-head .sf-icon { width: 46px; height: 46px; border-radius: 50%; background: color-mix(in srgb, var(--sf-accent) 18%, transparent); color: var(--sf-accent); display: inline-flex; align-items: center; justify-content: center; font-size: 1.45rem; margin-right: 14px; flex-shrink: 0; }

  /* cards */
  .sf-card { background: var(--sf-card); border: 1px solid var(--sf-line); border-radius: 14px; margin-bottom: 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, .04); overflow: hidden; }
  .sf-card-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; padding: 14px 18px; border-bottom: 1px solid var(--sf-line); }
  .sf-card-head h6 { margin: 0; font-weight: 700; font-size: .95rem; display: flex; align-items: center; gap: 4px; }
  .sf-card-head h6 i { color: var(--sf-accent); }
  .sf-card-head .sf-actions { display: flex; gap: 6px; flex-wrap: wrap; }
  .sf-card-foot { display: flex; justify-content: center; gap: 6px; padding: 12px 18px; border-top: 1px solid var(--sf-line); }

  /* info grid: label above value */
  .sf-fields { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 0; }
  .sf-fields .sf-field { padding: 12px 18px; border-bottom: 1px dashed var(--sf-line); min-width: 0; }
  .sf-fields .sf-label { font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--sf-muted); margin-bottom: 3px; }
  .sf-fields .sf-value { font-size: .9rem; overflow-wrap: anywhere; }

  /* number tiles */
  .sf-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 14px; }
  .sf-stat { background: var(--sf-card); border: 1px solid var(--sf-line); border-radius: 14px; padding: 14px 16px; position: relative; overflow: hidden; }
  .sf-stat::before { content: ''; position: absolute; left: 0; top: 14px; bottom: 14px; width: 4px; border-radius: 0 4px 4px 0; background: var(--tone, var(--sf-accent)); }
  .sf-stat .sf-stat-label { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--sf-muted); }
  .sf-stat .sf-stat-value { font-size: 1.3rem; font-weight: 700; margin-top: 4px; white-space: nowrap; color: var(--tone-text, inherit); }
  .sf-stat .sf-stat-sub { font-size: .75rem; color: var(--sf-muted); margin-top: 2px; }
  .sf-progress-wrap { background: var(--sf-card); border: 1px solid var(--sf-line); border-radius: 14px; padding: 12px 16px; margin-bottom: 18px; }
  .sf-progress-wrap .progress { height: 10px; border-radius: 10px; background: var(--sf-soft); }
  .sf-progress-wrap .progress-bar { border-radius: 10px; }

  /* related lists as tabs */
  .sf-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
  .sf-tabs .sf-tab { border: 1px solid var(--sf-line); background: var(--sf-card); border-radius: 999px; padding: 6px 14px; font-size: .82rem; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; color: inherit; }
  .sf-tabs .sf-tab .sf-count { background: var(--sf-soft); border-radius: 999px; padding: 0 8px; font-size: .72rem; line-height: 1.6; }
  .sf-tabs .sf-tab.active { background: var(--sf-accent); border-color: var(--sf-accent); color: #fff; }
  .sf-tabs .sf-tab.active .sf-count { background: rgba(255,255,255,.25); color: #fff; }
  .sf-tabbed .sf-card[data-sf-tab]:not(.sf-tab-on) { display: none; }

  /* tables */
  .sf-table { width: 100%; font-size: .85rem; margin: 0; }
  .sf-table thead th { background: var(--sf-soft); color: var(--sf-muted); font-weight: 600; font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; padding: 10px 14px; border-bottom: 1px solid var(--sf-line); white-space: nowrap; }
  .sf-table td { padding: 10px 14px; border-bottom: 1px solid var(--sf-line); vertical-align: middle; white-space: nowrap; }
  .sf-table tbody tr:last-child td { border-bottom: 0; }
  .sf-table td.small { white-space: normal; min-width: 220px; }
  .sf-table tbody tr:hover td { background: var(--table-hover, #f8fafc); }
  .sf-empty { color: var(--sf-muted); padding: 22px 18px; font-size: .85rem; text-align: center; }
  .sf-link { font-weight: 600; text-decoration: none; }

  .sf-approval .sf-step td { background: color-mix(in srgb, var(--sf-accent) 14%, transparent); color: var(--sf-accent); font-weight: 700; font-size: .8rem; padding: 8px 14px; }
  .sf-approval .sf-step td.sf-overall { width: 150px; }
  .sf-overall .badge { font-size: .75rem; }
</style>
@endpush
@endonce

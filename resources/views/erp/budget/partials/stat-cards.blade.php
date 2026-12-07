{{--
  Number tiles with an optional usage bar.
  $stats: [[label, value, tone?, sub?], ...] — tone is primary|success|danger|warning|info|secondary.
  $progress (optional): [used, total, caption] — draws "caption: x% of total".
--}}
@php
  $toneColor = fn ($t) => match ($t) {
      'success' => '#22a06b', 'danger' => '#e5484d', 'warning' => '#e0a63a',
      'info' => '#1798c1', 'secondary' => '#8592a3', default => null,
  };
@endphp
<div class="sf-stats">
  @foreach($stats as $stat)
    @php [$label, $value] = $stat; $tone = $toneColor($stat[2] ?? null); @endphp
    <div class="sf-stat" @if($tone) style="--tone: {{ $tone }}; @if(in_array($stat[2], ['success', 'danger'], true)) --tone-text: {{ $tone }}; @endif" @endif>
      <div class="sf-stat-label">{{ $label }}</div>
      <div class="sf-stat-value">{{ $value }}</div>
      @if(!empty($stat[3]))<div class="sf-stat-sub">{{ $stat[3] }}</div>@endif
    </div>
  @endforeach
</div>
@isset($progress)
  @php
    [$used, $total, $caption] = $progress;
    $pct = (float) $total > 0 ? min(100, max(0, round((float) $used / (float) $total * 100, 1))) : 0;
    $bar = $pct >= 100 ? 'bg-danger' : ($pct >= 80 ? 'bg-warning' : 'bg-success');
  @endphp
  <div class="sf-progress-wrap">
    <div class="d-flex justify-content-between small mb-2">
      <span class="fw-semibold">{{ $caption }}</span>
      <span class="fw-semibold">{{ rtrim(rtrim(number_format($pct, 1, ',', '.'), '0'), ',') }}%</span>
    </div>
    <div class="progress"><div class="progress-bar {{ $bar }}" style="width: {{ $pct }}%"></div></div>
  </div>
@endisset

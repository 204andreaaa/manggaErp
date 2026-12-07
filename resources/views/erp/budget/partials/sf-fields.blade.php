{{--
  Info grid: each field shows its label above its value.
  $left / $right: arrays of [label, value] where value is already-escaped HTML
  (wrap plain text with e() at the call site). Left fields come first.
--}}
<div class="sf-fields">
  @foreach(array_merge($left, $right) as [$label, $value])
    <div class="sf-field">
      <div class="sf-label">{{ $label }}</div>
      <div class="sf-value">{!! $value !!}</div>
    </div>
  @endforeach
</div>

{{--
  Sparkline dekoratif (SVG, tanpa JS). $values: list angka. Warna mengikuti `color` induk (var(--tone)).
  Data yang sama selalu tersedia di grafik dan tabel per jam, jadi ini aria-hidden.
--}}
@php
  $vals = array_values($values);
  $n = count($vals);
  $max = max(1, $n ? max($vals) : 1);
  $W = 120; $H = 36; $pad = 3;
  $pts = [];
  foreach ($vals as $i => $v) {
      $pts[] = [$n > 1 ? $i * $W / ($n - 1) : 0, $H - $pad - ($v / $max) * ($H - $pad * 2)];
  }
  $line = '';
  foreach ($pts as $i => $p) { $line .= ($i === 0 ? 'M' : 'L').round($p[0], 1).' '.round($p[1], 1); }
  $area = $n > 1 ? $line.'L'.$W.' '.$H.'L0 '.$H.'Z' : '';
  $flat = $max <= 1 && array_sum($vals) === 0;
@endphp
<svg class="spark" viewBox="0 0 {{ $W }} {{ $H }}" preserveAspectRatio="none" aria-hidden="true" focusable="false">
  @if ($flat)
    <path d="M0 {{ $H - $pad }}H{{ $W }}" fill="none" stroke="currentColor" stroke-width="1.5" stroke-dasharray="3 4" opacity=".5" vector-effect="non-scaling-stroke"/>
  @else
    <path d="{{ $area }}" fill="currentColor" opacity=".14"/>
    <path d="{{ $line }}" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
  @endif
</svg>

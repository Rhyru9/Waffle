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
  // Kurva kubik monotone (Fritsch-Carlson), sama dengan grafik utama: halus tanpa melampaui titik data.
  $f = fn ($v) => round($v, 1);
  $line = $n ? 'M'.$f($pts[0][0]).' '.$f($pts[0][1]) : '';
  if ($n > 2) {
      $dx = []; $m = []; $t = [];
      for ($i = 0; $i < $n - 1; $i++) { $dx[$i] = $pts[$i + 1][0] - $pts[$i][0]; $m[$i] = ($pts[$i + 1][1] - $pts[$i][1]) / $dx[$i]; }
      $t[0] = $m[0]; $t[$n - 1] = $m[$n - 2];
      for ($i = 1; $i < $n - 1; $i++) { $t[$i] = $m[$i - 1] * $m[$i] <= 0 ? 0 : ($m[$i - 1] + $m[$i]) / 2; }
      for ($i = 0; $i < $n - 1; $i++) {
          if ($m[$i] == 0) { $t[$i] = 0; $t[$i + 1] = 0; continue; }
          $a = $t[$i] / $m[$i]; $b = $t[$i + 1] / $m[$i]; $h = $a * $a + $b * $b;
          if ($h > 9) { $sc = 3 / sqrt($h); $t[$i] = $sc * $a * $m[$i]; $t[$i + 1] = $sc * $b * $m[$i]; }
      }
      for ($i = 0; $i < $n - 1; $i++) {
          $q = $dx[$i] / 3;
          $line .= 'C'.$f($pts[$i][0] + $q).' '.$f($pts[$i][1] + $t[$i] * $q).' '.$f($pts[$i + 1][0] - $q).' '.$f($pts[$i + 1][1] - $t[$i + 1] * $q).' '.$f($pts[$i + 1][0]).' '.$f($pts[$i + 1][1]);
      }
  } else {
      foreach ($pts as $i => $p) { if ($i > 0) $line .= 'L'.$f($p[0]).' '.$f($p[1]); }
  }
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

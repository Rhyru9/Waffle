{{--
  Kolom per jam (SVG, tanpa JS). $rows: list of ['label' => string, 'tip' => string, 'parts' => [[value, cssVar], ...]]
  Satu sumbu y. Batang <= 24px, ujung data membulat 4px, kaki persegi, celah 2px warna permukaan antar segmen.
  Hover/fokus: <title> per kolom (area sentuh selebar pita). Tabel data di bawahnya untuk pembaca layar dan kontras.
--}}
@php
  $W = 720; $H = 170; $left = 40; $bottom = 22; $top = 8;
  $plotW = $W - $left - 4; $plotH = $H - $bottom - $top;
  $max = 0;
  foreach ($rows as $r) { $max = max($max, array_sum(array_column($r['parts'], 0))); }
  $nice = function (int $v): int {
      if ($v <= 4) return 4;
      $mag = 10 ** (int) floor(log10($v));
      foreach ([1, 2, 2.5, 5, 10] as $m) { if ($m * $mag >= $v) return (int) ceil($m * $mag); }
      return $v;
  };
  $ymax = $nice($max);
  $fmt = fn ($n) => $n >= 10000 ? rtrim(rtrim(number_format($n / 1000, 1), '0'), '.').'K' : number_format($n);
  $band = $plotW / max(1, count($rows));
  $bw = min(24, $band - 4);
  $y = fn ($v) => $top + $plotH - ($v / $ymax) * $plotH;
  // Kolom dengan ujung atas membulat dan kaki persegi.
  $col = function (float $x, float $y0, float $y1, float $w, bool $round) {
      $h = $y0 - $y1;
      if ($h <= 0) return '';
      $r = $round ? min(4, $h, $w / 2) : 0;
      return sprintf('M%.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fZ',
          $x, $y0, $y1 + $r, $x, $y1, $x + $r, $y1, $x + $w - $r, $x + $w, $y1, $x + $w, $y1 + $r, $y0);
  };
@endphp
<svg class="chart" viewBox="0 0 {{ $W }} {{ $H }}" width="100%" role="img" aria-label="{{ $title }}">
  @foreach ([0, 0.5, 1] as $t)
    @php $gy = $y($ymax * $t); @endphp
    <line x1="{{ $left }}" x2="{{ $W - 4 }}" y1="{{ $gy }}" y2="{{ $gy }}" stroke="var(--grid)" stroke-width="1"/>
    <text x="{{ $left - 6 }}" y="{{ $gy + 4 }}" text-anchor="end">{{ $fmt((int) round($ymax * $t)) }}</text>
  @endforeach
  @foreach ($rows as $i => $r)
    @php
      $x0 = $left + $i * $band; $x = $x0 + ($band - $bw) / 2;
      $acc = 0; $parts = array_values(array_filter($r['parts'], fn ($p) => $p[0] > 0)); $n = count($parts);
    @endphp
    <g class="bar" tabindex="0" aria-label="{{ $r['tip'] }}">
      <title>{{ $r['tip'] }}</title>
      <rect class="hit" x="{{ $x0 }}" y="{{ $top }}" width="{{ $band }}" height="{{ $plotH }}" fill="transparent" rx="3"/>
      @foreach ($parts as $k => [$v, $color])
        @php
          $y0 = $y($acc); $acc += $v; $y1 = $y($acc);
          if ($k > 0) { $y0 -= 2; } // celah 2px antar segmen
        @endphp
        <path d="{{ $col($x, $y0, $y1, $bw, $k === $n - 1) }}" fill="var({{ $color }})"/>
      @endforeach
    </g>
    @if ($i % 3 === 0)
      <text x="{{ $x0 + $band / 2 }}" y="{{ $H - 6 }}" text-anchor="middle">{{ $r['label'] }}</text>
    @endif
  @endforeach
  <line x1="{{ $left }}" x2="{{ $W - 4 }}" y1="{{ $top + $plotH }}" y2="{{ $top + $plotH }}" stroke="var(--line)" stroke-width="1"/>
</svg>

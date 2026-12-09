{{--
  Kolom per jam, HTML + CSS (tanpa JS, tanpa SVG sehingga teks sumbu tetap terbaca di ponsel).
  $rows  : list of ['label' => string, 'tip' => string, 'parts' => [[value, cssVar], ...]]   (kontrak tetap)
  $title : teks aria-label                                                                 (kontrak tetap)
  Opsional: $h tinggi plot px (bawaan 120), $labels tampilkan label jam (bawaan true).
  Satu sumbu y "nice". Segmen bertumpuk dengan celah 2px, ujung atas membulat. Tooltip lewat data-tip (hover/sentuh).
  Grafik adalah role="img"; alternatif tekstual ada pada tabel data yang selalu disediakan halaman pemanggil.
--}}
@php
  $h = $h ?? 120;
  $labels = $labels ?? true;
  $max = 0; $peak = null;
  foreach ($rows as $r) {
      $sum = array_sum(array_column($r['parts'], 0));
      if ($sum > $max) { $max = $sum; $peak = $r['tip']; }
  }
  $nice = function (int $v): int {
      if ($v <= 4) return 4;
      $mag = 10 ** (int) floor(log10($v));
      foreach ([1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $m) { if ($m * $mag >= $v) return (int) ceil($m * $mag); }
      return $v;
  };
  $ymax = $nice((int) $max);
  $dec = \Waffle\Laravel\Support\PanelLang::decimal($panelLocale ?? null);
  $fmt = fn ($n) => $n >= 10000 ? rtrim(rtrim($num($n / 1000, 1), '0'), $dec).'K' : $num($n);
  $n = max(1, count($rows));
  $aria = rtrim($title, '.').'.'.($peak ? ' '.$tr('chart.peak', ['tip' => $peak]) : '');
@endphp
<figure class="cols" role="img" aria-label="{{ $aria }}" style="--h:{{ $h }}px">
  <div class="cols-y" aria-hidden="true"><span>{{ $fmt($ymax) }}</span><span>{{ $fmt((int) round($ymax / 2)) }}</span><span>0</span></div>
  <div class="cols-plot">
    <div class="cols-grid" aria-hidden="true"><i></i><i></i><i></i></div>
    <div class="cols-bars" style="--n:{{ $n }}">
      @foreach ($rows as $i => $r)
        @php $parts = array_values(array_filter($r['parts'], fn ($p) => $p[0] > 0)); @endphp
        <div class="cb" data-tip="{{ $r['tip'] }}" @if ($i < 4) data-edge="l" @elseif ($i >= $n - 4) data-edge="r" @endif>
          <div class="cb-stack">
            @foreach ($parts as $part)
              <i style="height:{{ round($part[0] / $ymax * 100, 2) }}%;background:var({{ $part[1] }})"></i>
            @endforeach
          </div>
        </div>
      @endforeach
    </div>
    @if ($labels)
      <div class="cols-x" aria-hidden="true" style="--n:{{ $n }}">
        @foreach ($rows as $i => $r)
          @if ($i % 3 === 0)<span @if ($i % 6 !== 0) class="lx-opt" @endif style="grid-column:{{ $i + 1 }} / span 3">{{ $r['label'] }}</span>@endif
        @endforeach
      </div>
    @endif
  </div>
</figure>

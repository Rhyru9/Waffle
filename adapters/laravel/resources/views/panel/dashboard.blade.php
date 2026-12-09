@extends('waffle::panel.layout')
@section('title', 'Ringkasan')
@section('live', '1')
@section('content')
@php
  $tz = \Waffle\Laravel\Support\PanelTime::zone();
  $is7 = $range === '7d';
  $at = fn ($ts) => \Illuminate\Support\Carbon::createFromTimestamp($ts, $tz);
  $periodText = $ranges[$range];
  $prevText = $is7 ? null : '24 jam sebelumnya';

  // Perubahan terhadap periode sebelumnya: null bila tidak ada pembanding.
  $delta = function (?int $prev, int $cur) {
      if ($prev === null) return null;
      if ($prev === 0) return $cur === 0 ? ['pct' => 0, 'text' => '0%'] : ['pct' => null, 'text' => 'baru'];
      $p = ($cur - $prev) / $prev * 100;
      $digits = abs($p) < 10 ? 1 : 0;
      // Dibulatkan dulu: perubahan yang tampil "0,0%" diperlakukan sebagai 0 (tanpa panah dan warna).
      if (round($p, $digits) == 0) return ['pct' => 0, 'text' => '0%'];
      return ['pct' => $p, 'text' => ($p > 0 ? '+' : '').number_format($p, $digits, ',', '.').'%'];
  };
  $n = fn ($v) => number_format((int) $v, 0, ',', '.');

  // Data grafik (dibaca app.js); tabel di bawah grafik adalah alternatif tekstual.
  $labels = array_map(fn ($h) => $is7 ? $at($h['hour'])->translatedFormat('d M') : $at($h['hour'])->format('H:i'), $hourly);
  $tips = array_map(fn ($h) => $at($h['hour'])->translatedFormat($is7 ? 'D d M, H:i' : 'H:i').'–'.$at($h['hour'] + 3600)->format('H:i'), $hourly);
  $traffic = ['labels' => $labels, 'tips' => $tips, 'height' => 170, 'xEvery' => $is7 ? 24 : 3,
      'aria' => 'Request per jam, '.$periodText.' terakhir',
      'series' => [['name' => 'Request', 'color' => '--series-1', 'type' => 'area', 'values' => array_column($hourly, 'requests')]]];
  $found = ['labels' => $labels, 'tips' => $tips, 'height' => 110, 'xEvery' => $is7 ? 24 : 3,
      'aria' => 'Temuan per jam: ditandai dan diblokir',
      'series' => [['name' => 'Ditandai', 'color' => '--series-2', 'type' => 'bar', 'values' => array_column($hourly, 'flagged')],
                   ['name' => 'Diblokir', 'color' => '--series-7', 'type' => 'bar', 'values' => array_column($hourly, 'blocked')]]];
  $reqRows = array_map(fn ($h, $l, $t) => ['label' => $l, 'tip' => $t.' — '.$n($h['requests']).' request', 'parts' => [[$h['requests'], '--series-1']]], $hourly, $labels, $tips);
  $detRows = array_map(fn ($h, $l, $t) => ['label' => $l, 'tip' => $t.' — ditandai '.$n($h['flagged']).', diblokir '.$n($h['blocked']), 'parts' => [[$h['flagged'], '--series-2'], [$h['blocked'], '--series-7']]], $hourly, $labels, $tips);

  $fmtPct = fn (float $v) => $v <= 0 ? '0' : ($v < 0.1 ? '< 0,1' : number_format($v, $v < 10 ? 1 : 0, ',', '.'));
  $pct = $totals['requests'] > 0 ? $wouldBlock / $totals['requests'] * 100 : 0;
  $pctText = $fmtPct($pct);
  $bpct = $totals['requests'] > 0 ? $totals['blocked'] / $totals['requests'] * 100 : 0;
  $bpctText = $fmtPct($bpct);
  $topClass = $classes->first();
  $topIp = $ips->first();
  // Donut: total semua event berkelas; kelas di luar 8 teratas digabung menjadi "lainnya".
  $classSum = max(1, (int) $classTotal, (int) $classes->sum('n'));
  $classOther = $classSum - (int) $classes->sum('n');
  // Warna mengikuti nama kelas (sama dengan tag di tabel); bila bentrok atau tidak dikenal, pakai warna kosong berikutnya.
  $palette = ['sqli' => 1, 'xss' => 2, 'traversal' => 3, 'cmdi' => 4, 'recon' => 5, 'ssrf' => 6, 'crlf' => 7, 'codei' => 8, 'ssti' => 8];
  $used = []; $classColor = [];
  foreach ($classes as $c) {
      $i = $palette[$c->class] ?? null;
      if ($i === null || isset($used[$i])) { $i = 1; while (isset($used[$i]) && $i < 8) $i++; }
      $used[$i] = true; $classColor[$c->class] = '--c'.$i;
  }
  $maxIp = max(1, (int) ($ips->max('n') ?? 1));
  $q = fn (array $p) => route('waffle.events', $p + ($is7 ? ['range' => '7d'] : ['range' => '24h']));

  $kpis = [
      ['Request', 'activity', 't-req', $totals['requests'], $previous['requests'] ?? null, null, false, array_column($hourly, 'requests')],
      ['Ditandai', 'flag', 't-flag', $totals['flagged'], $previous['flagged'] ?? null, $q(['action' => 'flag']), true, array_column($hourly, 'flagged')],
      $mode === 'shadow'
          ? ['Akan diblokir', 'radar', 't-would would', $wouldBlock, $previous['would'] ?? null, $q(['would' => 'block']), true, null]
          : ['Diblokir', 'shield', 't-block', $totals['blocked'], $previous['blocked'] ?? null, $q(['action' => 'block']), true, array_column($hourly, 'blocked')],
      ['Ban aktif', 'ban', 't-ban', $totals['bans'], null, route('waffle.bans'), false, null],
  ];
@endphp

<div class="page-head">
  <h1>Ringkasan</h1>
  <div class="ph-right">
    <nav class="seg" aria-label="Rentang waktu">
      @foreach ($ranges as $key => $label)
        <a href="{{ route('waffle.dashboard', $key === '24h' ? [] : ['range' => $key]) }}" @if ($range === $key) aria-current="true" @endif>{{ $label }}</a>
      @endforeach
    </nav>
  </div>
</div>

<section class="kpis" aria-label="Angka utama, {{ $periodText }} terakhir">
  @foreach ($kpis as [$label, $icon, $tone, $value, $prev, $href, $upBad, $spark])
    @php $d = $delta($prev, (int) $value); @endphp
    <{{ $href ? 'a' : 'div' }} class="kpi {{ $tone }}" @if ($href) href="{{ $href }}" @endif>
      <span class="k-label">@include('waffle::panel.partials.icon', ['n' => $icon]){{ $label }}</span>
      <span class="k-value">{{ $n($value) }}</span>
      @if ($d)
        <span class="k-delta {{ $upBad && ($d['pct'] === null || $d['pct'] > 0) ? 'up-bad' : ($upBad && $d['pct'] < 0 ? 'down-good' : '') }}" title="Dibanding {{ $prevText }} ({{ $n($prev) }})">
          @if ($d['pct'] === null || $d['pct'] != 0)@include('waffle::panel.partials.icon', ['n' => ($d['pct'] ?? 1) > 0 ? 'trend-up' : 'trend-down'])@endif{{ $d['text'] }}
        </span>
      @else
        <span class="k-delta">{{ $label === 'Ban aktif' ? 'saat ini' : $periodText }}</span>
      @endif
      @if ($spark)@include('waffle::panel.partials.spark', ['values' => $spark])@endif
    </{{ $href ? 'a' : 'div' }}>
  @endforeach
</section>

<div class="dash">
  <section class="card span-8" aria-labelledby="act-h">
    <div class="card-header"><h2 id="act-h">@include('waffle::panel.partials.icon', ['n' => 'activity'])Aktivitas</h2><span class="aside">per jam · {{ $periodText }}</span></div>
    <div class="chart" data-chart data-sync="act">
      <script type="application/json">@json($traffic)</script>
      <div class="fallback">
        @if (array_sum(array_column($hourly, 'requests')) === 0)
          <div class="empty compact"><strong>Belum ada trafik.</strong></div>
        @else
          @include('waffle::panel.partials.columns', ['rows' => $reqRows, 'title' => 'Request per jam', 'h' => 120, 'labels' => false])
        @endif
      </div>
    </div>
    <p class="chart-sub"><span>Temuan</span><span class="num">{{ $n($totals['flagged']) }} ditandai · {{ $n($totals['blocked']) }} diblokir</span></p>
    <div class="chart" data-chart data-sync="act">
      <script type="application/json">@json($found)</script>
      <div class="fallback">
        @if ($totals['flagged'] === 0 && $totals['blocked'] === 0)
          <div class="empty compact"><strong>Belum ada temuan.</strong></div>
        @else
          @include('waffle::panel.partials.columns', ['rows' => $detRows, 'title' => 'Temuan per jam', 'h' => 88, 'labels' => ! $is7])
        @endif
      </div>
    </div>
    <details class="inline">
      <summary>Data per jam @include('waffle::panel.partials.icon', ['n' => 'chevron-down', 'iclass' => 'chev'])</summary>
      <div class="table-wrap">
        <table class="tbl">
          <caption class="sr-only">Request, temuan, dan blokir per jam</caption>
          <thead><tr><th scope="col">Jam</th><th scope="col" class="num">Request</th><th scope="col" class="num">Ditandai</th><th scope="col" class="num">Diblokir</th></tr></thead>
          <tbody>
          @foreach (array_reverse($hourly, true) as $i => $h)
            <tr><td>{{ $tips[$i] }}</td><td class="num">{{ $n($h['requests']) }}</td><td class="num">{{ $n($h['flagged']) }}</td><td class="num">{{ $n($h['blocked']) }}</td></tr>
          @endforeach
          </tbody>
        </table>
      </div>
    </details>
  </section>

  @if ($mode === 'shadow')
    <section class="card status shadow span-4" aria-labelledby="st-h">
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'eye'])Shadow · hanya mencatat</p>
      <div>
        <h2 id="st-h" class="sr-only">Kesiapan pindah ke enforce</h2>
        <div class="big"><b><a href="{{ $q(['would' => 'block']) }}">{{ $n($wouldBlock) }}</a></b><span>akan diblokir bila enforce</span></div>
        <div class="meter" role="img" aria-label="{{ $pctText }}% dari request">@if ($wouldBlock > 0)<span style="width:{{ max(1.5, min(100, $pct)) }}%"></span>@endif</div>
        <p class="hint" style="margin-top:6px">{{ $pctText }}% dari {{ $n($totals['requests']) }} request</p>
      </div>
      <ul class="checks" aria-label="Periksa sebelum enforce">
        <li>
          @if ($wouldBlock > 0)
            <a class="attn" href="{{ $q(['would' => 'block']) }}">@include('waffle::panel.partials.icon', ['n' => 'alert'])<span>Pastikan semuanya serangan</span><small>tinjau →</small></a>
          @else
            <div class="{{ $totals['requests'] > 0 ? 'ok' : 'idle' }}">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>{{ $totals['requests'] > 0 ? 'Tidak ada yang akan diblokir' : 'Belum ada trafik' }}</span></div>
          @endif
        </li>
        <li>
          @if ($topClass)
            <a class="attn" href="{{ $q(['class' => $topClass->class]) }}">@include('waffle::panel.partials.icon', ['n' => 'pie'])<span>Kelas dominan @include('waffle::panel.partials.cls', ['c' => $topClass->class, 'link' => false])</span><small>{{ $n($topClass->n) }}</small></a>
          @else
            <div class="idle">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>Belum ada temuan</span></div>
          @endif
        </li>
        <li>
          @if ($topIp)
            <a class="attn" href="{{ $q(['ip' => $topIp->ip]) }}">@include('waffle::panel.partials.icon', ['n' => 'radar'])<span>Sumber teratas <span class="mono">{{ $topIp->ip }}</span>@if ($banned[$topIp->ip] ?? false) <span class="pill ban">di-ban</span>@endif</span><small>{{ $n($topIp->n) }}</small></a>
          @else
            <div class="idle">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>Belum ada sumber mencurigakan</span></div>
          @endif
        </li>
      </ul>
      @if ($examples->isNotEmpty())
        <div class="ex">
          <p class="ex-title">Contoh yang akan diblokir</p>
          <ul class="ex-list">
            @foreach ($examples as $ex)
              <li><a href="{{ route('waffle.event', $ex->id) }}"><span class="sev high">{{ $ex->score }}</span><span class="mono">{{ $ex->method }} {{ $ex->path }}</span>@include('waffle::panel.partials.cls', ['c' => $ex->class, 'link' => false])</a></li>
            @endforeach
          </ul>
        </div>
      @endif
      <div class="actions">
        <a class="btn primary" href="{{ $q(['would' => 'block']) }}">Tinjau @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a>
        <a class="btn" href="{{ route('waffle.settings') }}#sec-mode">Ubah mode</a>
      </div>
    </section>
  @elseif ($mode === 'enforce')
    <section class="card status enforce span-4" aria-labelledby="st-h">
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'shield-check'])Enforce · melindungi</p>
      <div>
        <h2 id="st-h" class="sr-only">Perlindungan aktif</h2>
        <div class="big"><b><a href="{{ $q(['action' => 'block']) }}">{{ $n($totals['blocked']) }}</a></b><span>request diblokir</span></div>
        <div class="meter solid" role="img" aria-label="{{ $bpctText }}% dari request">@if ($totals['blocked'] > 0)<span style="width:{{ max(1.5, min(100, $bpct)) }}%"></span>@endif</div>
        <p class="hint" style="margin-top:6px">{{ $bpctText }}% dari {{ $n($totals['requests']) }} request</p>
      </div>
      <ul class="checks">
        <li><a class="{{ $totals['bans'] > 0 ? 'attn' : 'ok' }}" href="{{ route('waffle.bans') }}">@include('waffle::panel.partials.icon', ['n' => 'ban'])<span>Ban IP aktif</span><small>{{ $n($totals['bans']) }}</small></a></li>
        <li>
          @if ($topClass)
            <a class="attn" href="{{ $q(['class' => $topClass->class]) }}">@include('waffle::panel.partials.icon', ['n' => 'pie'])<span>Kelas dominan @include('waffle::panel.partials.cls', ['c' => $topClass->class, 'link' => false])</span><small>{{ $n($topClass->n) }}</small></a>
          @else
            <div class="ok">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>Belum ada temuan</span></div>
          @endif
        </li>
        <li>
          @if ($topIp)
            <a class="attn" href="{{ $q(['ip' => $topIp->ip]) }}">@include('waffle::panel.partials.icon', ['n' => 'radar'])<span>Sumber teratas <span class="mono">{{ $topIp->ip }}</span></span><small>{{ $n($topIp->n) }}</small></a>
          @else
            <div class="ok">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>Belum ada sumber mencurigakan</span></div>
          @endif
        </li>
      </ul>
      @if ($examples->isNotEmpty())
        <div class="ex">
          <p class="ex-title">Contoh yang diblokir</p>
          <ul class="ex-list solid">
            @foreach ($examples as $ex)
              <li><a href="{{ route('waffle.event', $ex->id) }}"><span class="sev high">{{ $ex->score }}</span><span class="mono">{{ $ex->method }} {{ $ex->path }}</span>@include('waffle::panel.partials.cls', ['c' => $ex->class, 'link' => false])</a></li>
            @endforeach
          </ul>
        </div>
      @endif
      <div class="actions"><a class="btn primary" href="{{ $q(['action' => 'block']) }}">Lihat yang diblokir @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a></div>
    </section>
  @else
    <section class="card status off span-4" aria-labelledby="st-h">
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'power'])Nonaktif</p>
      <h2 id="st-h">Request tidak diperiksa.</h2>
      <p class="hint">Aktifkan mode shadow untuk mulai mencatat tanpa memblokir.</p>
      <div class="actions"><a class="btn primary" href="{{ route('waffle.settings') }}#sec-mode">Aktifkan @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a></div>
    </section>
  @endif

  <section class="card span-5" aria-labelledby="cls-h" data-donut>
    <div class="card-header"><h2 id="cls-h">@include('waffle::panel.partials.icon', ['n' => 'pie'])Kelas serangan</h2><span class="aside">{{ $periodText }}</span></div>
    @if ($classes->isEmpty())
      <div class="empty compact"><span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => 'shield-check'])</span><strong>Belum ada temuan.</strong></div>
    @else
      @php
        $C = 2 * M_PI * 48; $off = 0;
        $slices = $classes->map(fn ($c) => ['key' => $c->class, 'n' => (int) $c->n, 'color' => $classColor[$c->class], 'href' => $q(['class' => $c->class])])->all();
        if ($classOther > 0) $slices[] = ['key' => null, 'n' => $classOther, 'color' => '--c0', 'href' => $q([])];
        $gap = count($slices) > 1 ? 1.2 : 0;
      @endphp
      <div class="donut-wrap">
        <div class="donut">
          <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
            <circle class="track" cx="60" cy="60" r="48"/>
            @foreach ($slices as $sl)
              @php $len = $sl['n'] / $classSum * $C; @endphp
              <a href="{{ $sl['href'] }}" tabindex="-1"><circle class="seg" data-c="{{ $sl['key'] ?? 'lainnya' }}" style="--cc: var({{ $sl['color'] }})" cx="60" cy="60" r="48" stroke-dasharray="{{ round(max(0.5, $len - $gap), 2) }} {{ round($C, 2) }}" stroke-dashoffset="{{ round(-$off, 2) }}"/></a>
              @php $off += $len; @endphp
            @endforeach
          </svg>
          <div class="donut-c"><b>{{ $n($classSum) }}</b><span>event</span></div>
        </div>
        <ul class="clist">
          @foreach ($slices as $sl)
            @php $p = $sl['n'] / $classSum * 100; $pt = ($p < 1 ? '<1' : number_format($p, 0)).'%'; @endphp
            <li><a href="{{ $sl['href'] }}" data-c="{{ $sl['key'] ?? 'lainnya' }}" style="--cc: var({{ $sl['color'] }})" data-n="{{ $n($sl['n']) }}" data-pct="{{ $pt }}">
              @if ($sl['key'] !== null)
                @include('waffle::panel.partials.cls', ['c' => $sl['key'], 'link' => false, 'clsColor' => $sl['color']])
              @else
                <span class="cls" style="--cc: var(--c0)" title="Kelas di luar 8 teratas">lainnya</span>
              @endif
              <span class="pct">{{ $pt }}</span><b>{{ $n($sl['n']) }}</b>
            </a></li>
          @endforeach
        </ul>
      </div>
    @endif
  </section>

  <section class="card span-7" aria-labelledby="ip-h">
    <div class="card-header"><h2 id="ip-h">@include('waffle::panel.partials.icon', ['n' => 'users'])IP teratas</h2><span class="aside"><a href="{{ route('waffle.events') }}">semua event →</a></span></div>
    @if ($ips->isEmpty())
      <div class="empty compact"><strong>Belum ada IP yang memicu temuan.</strong></div>
    @else
      <ul class="iplist">
        @foreach ($ips as $row)
          <li>
            <span class="ip">
              <a class="mono" href="{{ $q(['ip' => $row->ip]) }}">{{ $row->ip }}</a>
              <button type="button" class="copy" data-copy="{{ $row->ip }}" title="Salin IP">@include('waffle::panel.partials.icon', ['n' => 'copy'])<span class="sr-only">Salin {{ $row->ip }}</span></button>
              @if ($banned[$row->ip] ?? false)<span class="pill ban">di-ban</span>@endif
            </span>
            <span class="n">{{ $n($row->n) }}</span>
            <span class="bar"><i style="--w:{{ round($row->n / $maxIp * 100, 1) }}%"></i>skor maks <span class="sev {{ $row->top >= ($waffleBlock ?? 4) ? 'high' : 'mid' }}">{{ $row->top }}</span> · {{ \Waffle\Laravel\Support\PanelTime::db($row->last)->diffForHumans() }}</span>
          </li>
        @endforeach
      </ul>
    @endif
  </section>

  <section class="card flush span-12" aria-labelledby="rec-h">
    <div class="card-header"><h2 id="rec-h">@include('waffle::panel.partials.icon', ['n' => 'list'])Event terbaru</h2><span class="aside"><a href="{{ route('waffle.events') }}">lihat semua →</a></span></div>
    @include('waffle::panel.partials.event-table', ['events' => $recent])
  </section>
</div>
@endsection

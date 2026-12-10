@extends('waffle::panel.layout')
@section('title', $tr('dash.title'))
@section('live', '1')
@section('content')
@php
  $tz = \Waffle\Laravel\Support\PanelTime::zone();
  $is7 = $range === '7d';
  $at = fn ($ts) => \Illuminate\Support\Carbon::createFromTimestamp($ts, $tz);
  $periodText = $ranges[$range];
  $prevText = $is7 ? null : $tr('dash.prev_24h');

  // Perubahan terhadap periode sebelumnya: null bila tidak ada pembanding.
  $delta = function (?int $prev, int $cur) use ($tr, $num) {
      if ($prev === null) return null;
      if ($prev === 0) return $cur === 0 ? ['pct' => 0, 'text' => '0%'] : ['pct' => null, 'text' => $tr('dash.new')];
      $p = ($cur - $prev) / $prev * 100;
      $digits = abs($p) < 10 ? 1 : 0;
      // Dibulatkan dulu: perubahan yang tampil "0,0%" diperlakukan sebagai 0 (tanpa panah dan warna).
      if (round($p, $digits) == 0) return ['pct' => 0, 'text' => '0%'];
      return ['pct' => $p, 'text' => ($p > 0 ? '+' : '').$num($p, $digits).'%'];
  };
  $n = fn ($v) => $num((int) $v);

  // Data grafik (dibaca app.js); tabel di bawah grafik adalah alternatif tekstual.
  $labels = array_map(fn ($h) => $is7 ? $at($h['hour'])->translatedFormat($tr('fmt.day')) : $at($h['hour'])->format('H:i'), $hourly);
  $tips = array_map(fn ($h) => $at($h['hour'])->translatedFormat($is7 ? $tr('fmt.hour_tip') : 'H:i').'–'.$at($h['hour'] + 3600)->format('H:i'), $hourly);
  $traffic = ['labels' => $labels, 'tips' => $tips, 'height' => 170, 'xEvery' => $is7 ? 24 : 3,
      'aria' => $tr('dash.aria_traffic', ['period' => $periodText]),
      'series' => [['name' => $tr('dash.requests'), 'color' => '--series-1', 'type' => 'area', 'values' => array_column($hourly, 'requests')]]];
  $found = ['labels' => $labels, 'tips' => $tips, 'height' => 110, 'xEvery' => $is7 ? 24 : 3,
      'aria' => $tr('dash.aria_found'),
      'series' => [['name' => $tr('dash.flagged'), 'color' => '--series-2', 'type' => 'bar', 'values' => array_column($hourly, 'flagged')],
                   ['name' => $tr('dash.blocked'), 'color' => '--series-7', 'type' => 'bar', 'values' => array_column($hourly, 'blocked')]]];
  $reqRows = array_map(fn ($h, $l, $t) => ['label' => $l, 'tip' => $tc('dash.tip_req', $h['requests'], ['time' => $t]), 'parts' => [[$h['requests'], '--series-1']]], $hourly, $labels, $tips);
  $detRows = array_map(fn ($h, $l, $t) => ['label' => $l, 'tip' => $tr('dash.tip_det', ['time' => $t, 'f' => $n($h['flagged']), 'b' => $n($h['blocked'])]), 'parts' => [[$h['flagged'], '--series-2'], [$h['blocked'], '--series-7']]], $hourly, $labels, $tips);

  $fmtPct = fn (float $v) => $v <= 0 ? '0' : ($v < 0.1 ? '< '.$num(0.1, 1) : $num($v, $v < 10 ? 1 : 0));
  $pct = $totals['requests'] > 0 ? $wouldBlock / $totals['requests'] * 100 : 0;
  $pctText = $fmtPct($pct);
  $bpct = $totals['requests'] > 0 ? $totals['blocked'] / $totals['requests'] * 100 : 0;
  $bpctText = $fmtPct($bpct);
  // Penghitung request ada di cache (bisa ter-reset oleh cache:clear saat deploy, atau dicuplik 1:10 di cache database/file),
  // sedangkan event ada di database. Bila penghitung lebih kecil dari jumlah event, persentasenya tidak bermakna.
  $pctOf = fn (int $part, string $text) => $totals['requests'] >= $part ? $tc('dash.pct_of', $totals['requests'], ['pct' => $text]) : $tr('dash.pct_unknown');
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
      [$tr('dash.requests'), 'activity', 't-req', $totals['requests'], $previous['requests'] ?? null, null, false, array_column($hourly, 'requests')],
      [$tr('dash.flagged'), 'flag', 't-flag', $totals['flagged'], $previous['flagged'] ?? null, $q(['action' => 'flag']), true, array_column($hourly, 'flagged')],
      $mode === 'shadow'
          ? [$tr('dash.would'), 'radar', 't-would would', $wouldBlock, $previous['would'] ?? null, $q(['would' => 'block']), true, null]
          : [$tr('dash.blocked'), 'shield', 't-block', $totals['blocked'], $previous['blocked'] ?? null, $q(['action' => 'block']), true, array_column($hourly, 'blocked')],
      [$tr('dash.bans'), 'ban', 't-ban', $totals['bans'], null, route('waffle.bans'), false, null],
  ];
@endphp

<div class="page-head">
  <h1>{{ $tr('dash.title') }}</h1>
  <div class="ph-right">
    <nav class="seg" aria-label="{{ $tr('dash.range') }}">
      @foreach ($ranges as $key => $label)
        <a href="{{ route('waffle.dashboard', $key === '24h' ? [] : ['range' => $key]) }}" @if ($range === $key) aria-current="true" @endif>{{ $label }}</a>
      @endforeach
    </nav>
  </div>
</div>

<section class="kpis" aria-label="{{ $tr('dash.kpis', ['period' => $periodText]) }}">
  @foreach ($kpis as $ki => [$label, $icon, $tone, $value, $prev, $href, $upBad, $spark])
    @php $d = $delta($prev, (int) $value); @endphp
    <{{ $href ? 'a' : 'div' }} class="kpi {{ $tone }}" @if ($href) href="{{ $href }}" @endif>
      <span class="k-label">@include('waffle::panel.partials.icon', ['n' => $icon]){{ $label }}</span>
      <span class="k-value">{{ $n($value) }}</span>
      @if ($d)
        <span class="k-delta {{ $upBad && ($d['pct'] === null || $d['pct'] > 0) ? 'up-bad' : ($upBad && $d['pct'] < 0 ? 'down-good' : '') }}" title="{{ $tr('dash.compared', ['prev' => $prevText, 'n' => $n($prev)]) }}">
          @if ($d['pct'] === null || $d['pct'] != 0)@include('waffle::panel.partials.icon', ['n' => ($d['pct'] ?? 1) > 0 ? 'trend-up' : 'trend-down'])@endif{{ $d['text'] }}
        </span>
      @else
        <span class="k-delta">{{ $ki === 3 ? $tr('dash.now') : $periodText }}</span>
      @endif
      @if ($spark)@include('waffle::panel.partials.spark', ['values' => $spark])@endif
    </{{ $href ? 'a' : 'div' }}>
  @endforeach
</section>

<div class="dash">
  <section class="card span-8" aria-labelledby="act-h">
    <div class="card-header"><h2 id="act-h">@include('waffle::panel.partials.icon', ['n' => 'activity']){{ $tr('dash.activity') }}</h2><span class="aside">{{ $tr('dash.per_hour', ['period' => $periodText]) }}</span></div>
    <div class="chart" data-chart data-sync="act">
      <script type="application/json">@json($traffic)</script>
      <div class="fallback">
        @if (array_sum(array_column($hourly, 'requests')) === 0)
          <div class="empty compact"><strong>{{ $tr('dash.no_traffic') }}</strong></div>
        @else
          @include('waffle::panel.partials.columns', ['rows' => $reqRows, 'title' => $tr('dash.req_per_hour'), 'h' => 120, 'labels' => false])
        @endif
      </div>
    </div>
    <p class="chart-sub"><span>{{ $tr('dash.findings') }}</span><span class="num">{{ $tr('dash.findings_sum', ['f' => $n($totals['flagged']), 'b' => $n($totals['blocked'])]) }}</span></p>
    <div class="chart" data-chart data-sync="act">
      <script type="application/json">@json($found)</script>
      <div class="fallback">
        @if ($totals['flagged'] === 0 && $totals['blocked'] === 0)
          <div class="empty compact"><strong>{{ $tr('dash.no_findings') }}</strong></div>
        @else
          @include('waffle::panel.partials.columns', ['rows' => $detRows, 'title' => $tr('dash.found_per_hour'), 'h' => 88, 'labels' => ! $is7])
        @endif
      </div>
    </div>
    <details class="inline">
      <summary>{{ $tr('dash.hourly') }} @include('waffle::panel.partials.icon', ['n' => 'chevron-down', 'iclass' => 'chev'])</summary>
      <div class="table-wrap">
        <table class="tbl">
          <caption class="sr-only">{{ $tr('dash.hourly_caption') }}</caption>
          <thead><tr><th scope="col">{{ $tr('dash.hour') }}</th><th scope="col" class="num">{{ $tr('dash.requests') }}</th><th scope="col" class="num">{{ $tr('dash.flagged') }}</th><th scope="col" class="num">{{ $tr('dash.blocked') }}</th></tr></thead>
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
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'eye']){{ $tr('dash.shadow_eyebrow') }}</p>
      <div>
        <h2 id="st-h" class="sr-only">{{ $tr('dash.ready') }}</h2>
        <div class="big"><b><a href="{{ $q(['would' => 'block']) }}">{{ $n($wouldBlock) }}</a></b><span>{{ $tr('dash.would_big') }}</span></div>
        <div class="meter" role="img" aria-label="{{ $tr('dash.pct_aria', ['pct' => $pctText]) }}">@if ($wouldBlock > 0 && $totals['requests'] >= $wouldBlock)<span style="width:{{ max(1.5, min(100, $pct)) }}%"></span>@endif</div>
        <p class="hint" style="margin-top:6px">{{ $pctOf($wouldBlock, $pctText) }}</p>
      </div>
      <ul class="checks" aria-label="{{ $tr('dash.checks') }}">
        <li>
          @if ($wouldBlock > 0)
            <a class="attn" href="{{ $q(['would' => 'block']) }}">@include('waffle::panel.partials.icon', ['n' => 'alert'])<span>{{ $tr('dash.check_review') }}</span><small>{{ $tr('dash.review_link') }}</small></a>
          @else
            <div class="{{ $totals['requests'] > 0 ? 'ok' : 'idle' }}">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>{{ $totals['requests'] > 0 ? $tr('dash.none_blocked') : $tr('dash.no_traffic_short') }}</span></div>
          @endif
        </li>
        <li>
          @if ($topClass)
            <a class="attn" href="{{ $q(['class' => $topClass->class]) }}">@include('waffle::panel.partials.icon', ['n' => 'pie'])<span>{{ $tr('dash.top_class') }} @include('waffle::panel.partials.cls', ['c' => $topClass->class, 'link' => false])</span><small>{{ $n($topClass->n) }}</small></a>
          @else
            <div class="idle">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>{{ $tr('dash.no_findings_short') }}</span></div>
          @endif
        </li>
        <li>
          @if ($topIp)
            <a class="attn" href="{{ $q(['ip' => $topIp->ip]) }}">@include('waffle::panel.partials.icon', ['n' => 'radar'])<span>{{ $tr('dash.top_source') }} <span class="mono">{{ $topIp->ip }}</span>@if ($banned[$topIp->ip] ?? false) <span class="pill ban">{{ $tr('banned') }}</span>@endif</span><small>{{ $n($topIp->n) }}</small></a>
          @else
            <div class="idle">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>{{ $tr('dash.no_sources') }}</span></div>
          @endif
        </li>
      </ul>
      @if ($examples->isNotEmpty())
        <div class="ex">
          <p class="ex-title">{{ $tr('dash.ex_would') }}</p>
          <ul class="ex-list">
            @foreach ($examples as $ex)
              <li><a href="{{ route('waffle.event', $ex->id) }}"><span class="sev high">{{ $ex->score }}</span><span class="mono">{{ $ex->method }} {{ $ex->path }}</span>@include('waffle::panel.partials.cls', ['c' => $ex->class, 'link' => false])</a></li>
            @endforeach
          </ul>
        </div>
      @endif
      <div class="actions">
        <a class="btn primary" href="{{ $q(['would' => 'block']) }}">{{ $tr('dash.review') }} @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a>
        <a class="btn" href="{{ route('waffle.settings') }}#sec-mode">{{ $tr('dash.change_mode') }}</a>
      </div>
    </section>
  @elseif ($mode === 'enforce')
    <section class="card status enforce span-4" aria-labelledby="st-h">
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'shield-check']){{ $tr('dash.enforce_eyebrow') }}</p>
      <div>
        <h2 id="st-h" class="sr-only">{{ $tr('dash.protecting') }}</h2>
        <div class="big"><b><a href="{{ $q(['action' => 'block']) }}">{{ $n($totals['blocked']) }}</a></b><span>{{ $tr('dash.blocked_big') }}</span></div>
        <div class="meter solid" role="img" aria-label="{{ $tr('dash.pct_aria', ['pct' => $bpctText]) }}">@if ($totals['blocked'] > 0 && $totals['requests'] >= $totals['blocked'])<span style="width:{{ max(1.5, min(100, $bpct)) }}%"></span>@endif</div>
        <p class="hint" style="margin-top:6px">{{ $pctOf((int) $totals['blocked'], $bpctText) }}</p>
      </div>
      <ul class="checks">
        <li><a class="{{ $totals['bans'] > 0 ? 'attn' : 'ok' }}" href="{{ route('waffle.bans') }}">@include('waffle::panel.partials.icon', ['n' => 'ban'])<span>{{ $tr('dash.active_bans') }}</span><small>{{ $n($totals['bans']) }}</small></a></li>
        <li>
          @if ($topClass)
            <a class="attn" href="{{ $q(['class' => $topClass->class]) }}">@include('waffle::panel.partials.icon', ['n' => 'pie'])<span>{{ $tr('dash.top_class') }} @include('waffle::panel.partials.cls', ['c' => $topClass->class, 'link' => false])</span><small>{{ $n($topClass->n) }}</small></a>
          @else
            <div class="ok">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>{{ $tr('dash.no_findings_short') }}</span></div>
          @endif
        </li>
        <li>
          @if ($topIp)
            <a class="attn" href="{{ $q(['ip' => $topIp->ip]) }}">@include('waffle::panel.partials.icon', ['n' => 'radar'])<span>{{ $tr('dash.top_source') }} <span class="mono">{{ $topIp->ip }}</span></span><small>{{ $n($topIp->n) }}</small></a>
          @else
            <div class="ok">@include('waffle::panel.partials.icon', ['n' => 'check-circle'])<span>{{ $tr('dash.no_sources') }}</span></div>
          @endif
        </li>
      </ul>
      @if ($examples->isNotEmpty())
        <div class="ex">
          <p class="ex-title">{{ $tr('dash.ex_blocked') }}</p>
          <ul class="ex-list solid">
            @foreach ($examples as $ex)
              <li><a href="{{ route('waffle.event', $ex->id) }}"><span class="sev high">{{ $ex->score }}</span><span class="mono">{{ $ex->method }} {{ $ex->path }}</span>@include('waffle::panel.partials.cls', ['c' => $ex->class, 'link' => false])</a></li>
            @endforeach
          </ul>
        </div>
      @endif
      <div class="actions"><a class="btn primary" href="{{ $q(['action' => 'block']) }}">{{ $tr('dash.see_blocked') }} @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a></div>
    </section>
  @else
    <section class="card status off span-4" aria-labelledby="st-h">
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'power']){{ $tr('dash.off_eyebrow') }}</p>
      <h2 id="st-h">{{ $tr('dash.off_title') }}</h2>
      <p class="hint">{{ $tr('dash.off_hint') }}</p>
      <div class="actions"><a class="btn primary" href="{{ route('waffle.settings') }}#sec-mode">{{ $tr('dash.activate') }} @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a></div>
    </section>
  @endif

  <section class="card span-5" aria-labelledby="cls-h" data-donut>
    <div class="card-header"><h2 id="cls-h">@include('waffle::panel.partials.icon', ['n' => 'pie']){{ $tr('dash.classes') }}</h2><span class="aside">{{ $periodText }}</span></div>
    @if ($classes->isEmpty())
      <div class="empty compact"><span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => 'shield-check'])</span><strong>{{ $tr('dash.no_findings') }}</strong></div>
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
              <a href="{{ $sl['href'] }}" tabindex="-1"><circle class="seg" data-c="{{ $sl['key'] ?? $tr('dash.other') }}" style="--cc: var({{ $sl['color'] }})" cx="60" cy="60" r="48" stroke-dasharray="{{ round(max(0.5, $len - $gap), 2) }} {{ round($C, 2) }}" stroke-dashoffset="{{ round(-$off, 2) }}"/></a>
              @php $off += $len; @endphp
            @endforeach
          </svg>
          <div class="donut-c"><b>{{ $n($classSum) }}</b><span>{{ $tc('dash.event_unit', $classSum) }}</span></div>
        </div>
        <ul class="clist">
          @foreach ($slices as $sl)
            @php $p = $sl['n'] / $classSum * 100; $pt = ($p < 1 ? '<1' : $num($p)).'%'; @endphp
            <li><a href="{{ $sl['href'] }}" data-c="{{ $sl['key'] ?? $tr('dash.other') }}" style="--cc: var({{ $sl['color'] }})" data-n="{{ $n($sl['n']) }}" data-pct="{{ $pt }}">
              @if ($sl['key'] !== null)
                @include('waffle::panel.partials.cls', ['c' => $sl['key'], 'link' => false, 'clsColor' => $sl['color']])
              @else
                <span class="cls" style="--cc: var(--c0)" title="{{ $tr('dash.other_title') }}">{{ $tr('dash.other') }}</span>
              @endif
              <span class="pct">{{ $pt }}</span><b>{{ $n($sl['n']) }}</b>
            </a></li>
          @endforeach
        </ul>
      </div>
    @endif
  </section>

  <section class="card span-7" aria-labelledby="ip-h">
    <div class="card-header"><h2 id="ip-h">@include('waffle::panel.partials.icon', ['n' => 'users']){{ $tr('dash.top_ips') }}</h2><span class="aside"><a href="{{ route('waffle.events') }}">{{ $tr('dash.all_events') }}</a></span></div>
    @if ($ips->isEmpty())
      <div class="empty compact"><strong>{{ $tr('dash.no_ips') }}</strong></div>
    @else
      <ul class="iplist">
        @foreach ($ips as $row)
          <li>
            <span class="ip">
              <a class="mono" href="{{ $q(['ip' => $row->ip]) }}">{{ $row->ip }}</a>
              <button type="button" class="copy" data-copy="{{ $row->ip }}" title="{{ $tr('copy_ip') }}">@include('waffle::panel.partials.icon', ['n' => 'copy'])<span class="sr-only">{{ $tr('copy_x', ['x' => $row->ip]) }}</span></button>
              @if ($banned[$row->ip] ?? false)<span class="pill ban">{{ $tr('banned') }}</span>@endif
            </span>
            <span class="n">{{ $n($row->n) }}</span>
            <span class="bar"><i style="--w:{{ round($row->n / $maxIp * 100, 1) }}%"></i>{{ $tr('dash.max_score') }} <span class="sev {{ $row->top >= ($waffleBlock ?? 4) ? 'high' : 'mid' }}">{{ $row->top }}</span> · {{ \Waffle\Laravel\Support\PanelTime::db($row->last)->diffForHumans() }}</span>
          </li>
        @endforeach
      </ul>
    @endif
  </section>

  <section class="card flush span-12" aria-labelledby="rec-h">
    <div class="card-header"><h2 id="rec-h">@include('waffle::panel.partials.icon', ['n' => 'list']){{ $tr('dash.recent') }}</h2><span class="aside"><a href="{{ route('waffle.events') }}">{{ $tr('dash.see_all') }}</a></span></div>
    @include('waffle::panel.partials.event-table', ['events' => $recent])
  </section>
</div>
@endsection

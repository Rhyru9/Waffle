@extends('waffle::panel.layout')
@section('title', 'Event')
@section('live', '1')
@section('content')
@php
  $n = fn ($v) => number_format((int) $v, 0, ',', '.');
  $actionLabels = ['flag' => 'Dicatat', 'block' => 'Diblokir', 'ban' => 'Di-ban', 'error' => 'Galat mesin', 'oversize' => 'Terlalu besar'];
  $wouldLabels = ['block' => 'Akan diblokir', 'ban' => 'Akan di-ban'];
  $filterNames = ['q' => 'Cari', 'ip' => 'IP', 'class' => 'Kelas', 'action' => 'Status', 'would' => 'Jika enforce', 'range' => 'Waktu'];
  // Segmen status: menimpa action/would, mempertahankan filter lain.
  $keep = array_diff_key($filters, ['action' => 1, 'would' => 1, 'page' => 1]);
  $segments = [
      ['Semua', [], $counts['all']],
      ['Akan diblokir', ['would' => 'block'], $counts['would']],
      ['Diblokir', ['action' => 'block'], $counts['block']],
      ['Dicatat', ['action' => 'flag'], $counts['flag']],
  ];
  $statusNow = array_intersect_key($filters, ['action' => 1, 'would' => 1]);
  $chips = array_diff_key($filters, ['action' => 1, 'would' => 1, 'range' => 1]);

  $tz = \Waffle\Laravel\Support\PanelTime::zone();
  $tl = $timeline;
  $fmtB = $tl['bucket'] >= 86400 ? 'd M' : 'H:i';
  $tlLabels = []; $tlTips = [];
  foreach ($tl['values'] as $i => $v) {
      $t = \Illuminate\Support\Carbon::createFromTimestamp($tl['start'] + $i * $tl['bucket'], $tz);
      $tlLabels[] = $t->translatedFormat($fmtB);
      $tlTips[] = $tl['bucket'] >= 86400 ? $t->translatedFormat('D d M') : $t->format('H:i').'–'.$t->copy()->addSeconds($tl['bucket'])->format('H:i');
  }
  $tlTotal = array_sum($tl['values']);
  $timelineData = ['labels' => $tlLabels, 'tips' => $tlTips, 'height' => 92, 'legend' => false, 'aria' => 'Jumlah event per waktu untuk filter ini',
      'series' => [['name' => 'Event', 'color' => '--series-2', 'type' => 'bar', 'values' => $tl['values']]]];
  $tlRows = array_map(fn ($v, $l, $t) => ['label' => $l, 'tip' => $t.' — '.$n($v).' event', 'parts' => [[$v, '--series-2']]], $tl['values'], $tlLabels, $tlTips);
@endphp

<div class="page-head">
  <h1>Event</h1>
  <span class="chip num">{{ $n($events->total()) }}</span>
</div>

<section class="card mb" aria-label="Filter event">
  <form class="filterbar" method="get" action="{{ route('waffle.events') }}" data-auto>
    <div class="gsearch">
      @include('waffle::panel.partials.icon', ['n' => 'search'])
      <label class="sr-only" for="f-q">Cari</label>
      <input id="f-q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="IP, path, user-agent, atau #id" autocomplete="off">
    </div>
    <label class="sr-only" for="f-class">Kelas</label>
    <select id="f-class" name="class">
      <option value="">Semua kelas</option>
      @foreach ($classes as $class)
        <option value="{{ $class }}" @selected(($filters['class'] ?? '') === $class)>{{ $class }}</option>
      @endforeach
      @if (($filters['class'] ?? '') !== '' && ! $classes->contains($filters['class']))
        <option value="{{ $filters['class'] }}" selected>{{ $filters['class'] }}</option>
      @endif
    </select>
    <label class="sr-only" for="f-range">Waktu</label>
    <select id="f-range" name="range">
      @foreach ($ranges as $key => $label)
        <option value="{{ $key === 'all' ? '' : $key }}" @selected($range === $key)>{{ $key === 'all' ? 'Semua waktu' : $label.' terakhir' }}</option>
      @endforeach
    </select>
    @foreach (array_intersect_key($filters, ['ip' => 1, 'action' => 1, 'would' => 1]) as $k => $v)
      <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    <button class="btn primary apply" type="submit">@include('waffle::panel.partials.icon', ['n' => 'search'])Terapkan</button>
    @if ($filters)<a class="btn ghost" href="{{ route('waffle.events') }}">Reset</a>@endif
  </form>

  <div class="segbar">
    <nav class="seg" aria-label="Status">
      @foreach ($segments as [$label, $set, $count])
        <a href="{{ route('waffle.events', $keep + $set) }}" @if ($statusNow == $set) aria-current="true" @endif>{{ $label }}<span class="n">{{ $n($count) }}</span></a>
      @endforeach
    </nav>
    @if ($chips)
      <div class="actions">
        @foreach ($chips as $name => $value)
          <span class="fchip">{{ $filterNames[$name] ?? $name }}: {{ $value }}
            <a href="{{ request()->fullUrlWithoutQuery([$name, 'page']) }}" aria-label="Hapus filter {{ $filterNames[$name] ?? $name }}">@include('waffle::panel.partials.icon', ['n' => 'x'])</a>
          </span>
        @endforeach
      </div>
    @endif
  </div>

  @if ($tlTotal > 0)
    <div class="timeline">
      <p class="chart-sub"><span>{{ $tl['bucket'] >= 86400 ? 'Per hari' : ($tl['bucket'] >= 3600 ? 'Per jam' : 'Per 5 menit') }}</span><span class="num">{{ $n($tlTotal) }} event{{ $tlTotal >= 20000 ? ' (20.000 terbaru)' : '' }}</span></p>
      <div class="chart" data-chart>
        <script type="application/json">@json($timelineData)</script>
        <div class="fallback">@include('waffle::panel.partials.columns', ['rows' => $tlRows, 'title' => 'Event per waktu', 'h' => 72])</div>
      </div>
    </div>
  @endif
</section>

@if ($events->isEmpty())
  <div class="card empty">
    <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => $filters ? 'search' : 'inbox'])</span>
    <strong>{{ $filters ? 'Tidak ada event yang cocok.' : 'Belum ada event.' }}</strong>
    @if ($filters)
      <div class="actions"><a class="btn" href="{{ route('waffle.events') }}">Hapus filter</a></div>
    @else
      <p>Event muncul saat request memicu aturan.</p>
    @endif
  </div>
@else
  <div class="card flush">
    @include('waffle::panel.partials.event-table', ['events' => $events])
    <nav class="pager" aria-label="Halaman event">
      @if ($events->previousPageUrl())
        <a class="btn" href="{{ $events->previousPageUrl() }}" rel="prev">@include('waffle::panel.partials.icon', ['n' => 'arrow-left'])Sebelumnya</a>
      @else
        <span class="btn" aria-disabled="true">@include('waffle::panel.partials.icon', ['n' => 'arrow-left'])Sebelumnya</span>
      @endif
      <span class="muted small">{{ $n($events->firstItem() ?? 0) }}–{{ $n($events->lastItem() ?? 0) }} dari {{ $n($events->total()) }}</span>
      @if ($events->nextPageUrl())
        <a class="btn" href="{{ $events->nextPageUrl() }}" rel="next">Berikutnya @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a>
      @else
        <span class="btn" aria-disabled="true">Berikutnya @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</span>
      @endif
    </nav>
  </div>
@endif
@endsection

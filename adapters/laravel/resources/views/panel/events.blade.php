@extends('waffle::panel.layout')
@section('title', $tr('events.title'))
@section('live', '1')
@section('content')
@php
  $n = fn ($v) => $num((int) $v);
  $filterNames = array_map(fn ($k) => $tr('events.filters.'.$k), ['q' => 'q', 'ip' => 'ip', 'class' => 'class', 'action' => 'action', 'would' => 'would', 'range' => 'range']);
  // Segmen status: menimpa action/would, mempertahankan filter lain.
  $keep = array_diff_key($filters, ['action' => 1, 'would' => 1, 'page' => 1]);
  $segments = [
      [$tr('events.seg.all'), [], $counts['all']],
      [$tr('events.seg.would'), ['would' => 'block'], $counts['would']],
      [$tr('events.seg.block'), ['action' => 'block'], $counts['block']],
      [$tr('events.seg.flag'), ['action' => 'flag'], $counts['flag']],
  ];
  $statusNow = array_intersect_key($filters, ['action' => 1, 'would' => 1]);
  $chips = array_diff_key($filters, ['action' => 1, 'would' => 1, 'range' => 1]);

  $tz = \Waffle\Laravel\Support\PanelTime::zone();
  $tl = $timeline;
  $fmtB = $tl['bucket'] >= 86400 ? $tr('fmt.day') : 'H:i';
  $tlLabels = []; $tlTips = [];
  foreach ($tl['values'] as $i => $v) {
      $t = \Illuminate\Support\Carbon::createFromTimestamp($tl['start'] + $i * $tl['bucket'], $tz);
      $tlLabels[] = $t->translatedFormat($fmtB);
      $tlTips[] = $tl['bucket'] >= 86400 ? $t->translatedFormat($tr('fmt.weekday')) : $t->format('H:i').'–'.$t->copy()->addSeconds($tl['bucket'])->format('H:i');
  }
  $tlTotal = array_sum($tl['values']);
  $timelineData = ['labels' => $tlLabels, 'tips' => $tlTips, 'height' => 92, 'legend' => false, 'aria' => $tr('events.tl_aria'),
      'series' => [['name' => $tr('events.series'), 'color' => '--series-2', 'type' => 'bar', 'values' => $tl['values']]]];
  $tlRows = array_map(fn ($v, $l, $t) => ['label' => $l, 'tip' => $tc('events.tip', $v, ['time' => $t]), 'parts' => [[$v, '--series-2']]], $tl['values'], $tlLabels, $tlTips);
@endphp

<div class="page-head">
  <h1>{{ $tr('events.title') }}</h1>
  <span class="chip num">{{ $n($events->total()) }}</span>
</div>

<section class="card mb" aria-label="{{ $tr('events.filter') }}">
  <form class="filterbar" method="get" action="{{ route('waffle.events') }}" data-auto>
    <div class="gsearch">
      @include('waffle::panel.partials.icon', ['n' => 'search'])
      <label class="sr-only" for="f-q">{{ $tr('events.search') }}</label>
      <input id="f-q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ $tr('events.search_ph') }}" autocomplete="off">
    </div>
    <label class="sr-only" for="f-class">{{ $tr('table.class') }}</label>
    <select id="f-class" name="class">
      <option value="">{{ $tr('events.all_classes') }}</option>
      @foreach ($classes as $class)
        <option value="{{ $class }}" @selected(($filters['class'] ?? '') === $class)>{{ $class }}</option>
      @endforeach
      @if (($filters['class'] ?? '') !== '' && ! $classes->contains($filters['class']))
        <option value="{{ $filters['class'] }}" selected>{{ $filters['class'] }}</option>
      @endif
    </select>
    <label class="sr-only" for="f-range">{{ $tr('events.time') }}</label>
    <select id="f-range" name="range">
      @foreach ($ranges as $key => $label)
        <option value="{{ $key === 'all' ? '' : $key }}" @selected($range === $key)>{{ $key === 'all' ? $tr('events.all_time') : $tr('events.last', ['range' => $label]) }}</option>
      @endforeach
    </select>
    @foreach (array_intersect_key($filters, ['ip' => 1, 'action' => 1, 'would' => 1]) as $k => $v)
      <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    <button class="btn primary apply" type="submit">@include('waffle::panel.partials.icon', ['n' => 'search']){{ $tr('apply') }}</button>
    @if ($filters)<a class="btn ghost" href="{{ route('waffle.events') }}">{{ $tr('reset') }}</a>@endif
  </form>

  <div class="segbar">
    <nav class="seg" aria-label="{{ $tr('events.status') }}">
      @foreach ($segments as [$label, $set, $count])
        <a href="{{ route('waffle.events', $keep + $set) }}" @if ($statusNow == $set) aria-current="true" @endif>{{ $label }}<span class="n">{{ $n($count) }}</span></a>
      @endforeach
    </nav>
    @if ($chips)
      <div class="actions">
        @foreach ($chips as $name => $value)
          <span class="fchip">{{ $filterNames[$name] ?? $name }}: {{ $value }}
            <a href="{{ request()->fullUrlWithoutQuery([$name, 'page']) }}" aria-label="{{ $tr('events.remove_filter', ['name' => $filterNames[$name] ?? $name]) }}">@include('waffle::panel.partials.icon', ['n' => 'x'])</a>
          </span>
        @endforeach
      </div>
    @endif
  </div>

  @if ($tlTotal > 0)
    <div class="timeline">
      <p class="chart-sub"><span>{{ $tl['bucket'] >= 86400 ? $tr('events.per_day') : ($tl['bucket'] >= 3600 ? $tr('events.per_hour') : $tr('events.per_5m')) }}</span><span class="num">{{ $tc('events.n', $tlTotal) }}{{ $tlTotal >= 20000 ? ' '.$tr('events.capped', ['n' => $n(20000)]) : '' }}</span></p>
      <div class="chart" data-chart>
        <script type="application/json">@json($timelineData)</script>
        <div class="fallback">@include('waffle::panel.partials.columns', ['rows' => $tlRows, 'title' => $tr('events.tl_title'), 'h' => 72])</div>
      </div>
    </div>
  @endif
</section>

@if ($events->isEmpty())
  <div class="card empty">
    <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => $filters ? 'search' : 'inbox'])</span>
    <strong>{{ $filters ? $tr('events.no_match') : $tr('events.none') }}</strong>
    @if ($filters)
      <div class="actions"><a class="btn" href="{{ route('waffle.events') }}">{{ $tr('events.clear') }}</a></div>
    @else
      <p>{{ $tr('events.appear') }}</p>
    @endif
  </div>
@else
  <div class="card flush">
    @include('waffle::panel.partials.event-table', ['events' => $events])
    <nav class="pager" aria-label="{{ $tr('events.pager') }}">
      @if ($events->previousPageUrl())
        <a class="btn" href="{{ $events->previousPageUrl() }}" rel="prev">@include('waffle::panel.partials.icon', ['n' => 'arrow-left']){{ $tr('events.prev') }}</a>
      @else
        <span class="btn" aria-disabled="true">@include('waffle::panel.partials.icon', ['n' => 'arrow-left']){{ $tr('events.prev') }}</span>
      @endif
      <span class="muted small">{{ $tr('events.range_of', ['from' => $n($events->firstItem() ?? 0), 'to' => $n($events->lastItem() ?? 0), 'total' => $n($events->total())]) }}</span>
      @if ($events->nextPageUrl())
        <a class="btn" href="{{ $events->nextPageUrl() }}" rel="next">{{ $tr('events.next') }} @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a>
      @else
        <span class="btn" aria-disabled="true">{{ $tr('events.next') }} @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</span>
      @endif
    </nav>
  </div>
@endif
@endsection

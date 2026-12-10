@extends('waffle::panel.layout')
@section('title', $tr('event.title', ['id' => $event->id]))
@section('content')
@php
  $created = \Waffle\Laravel\Support\PanelTime::db($event->created_at);
  $actionLabel = in_array($event->action, ['flag', 'block', 'ban', 'error', 'oversize'], true) ? $tr('action.'.$event->action) : $event->action;
  $wouldLong = in_array($event->would, ['block', 'ban'], true) ? $tr('would_long.'.$event->would) : (string) $event->would;
  $fullFmt = $tr('fmt.full');
  $isBlocked = in_array($event->action, ['block', 'ban'], true);

  // Temuan paling berat (skor tertinggi) untuk blok "Tinjau cepat".
  $sorted = $findings;
  usort($sorted, fn ($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
  $top = $sorted[0] ?? null;
  $topValue = $top['value'] ?? '';
  $topTruncated = $top && (($top['bytes'] ?? 0) > strlen($topValue));
@endphp

<div class="breadcrumb">
  <a href="{{ route('waffle.events') }}">{{ $tr('nav.events') }}</a>
  <span aria-hidden="true">/</span>
  <span>#{{ $event->id }}</span>
</div>

<div class="page-head">
  <h1>{{ $tr('event.title', ['id' => $event->id]) }}</h1>
  <span class="pill {{ $event->action }}">{{ $actionLabel }}</span>
  @if ($event->would)<span class="pill would">{{ $wouldLong }}</span>@endif
  <span class="chip">@include('waffle::panel.partials.icon', ['n' => 'clock'])<time datetime="{{ $created->toIso8601String() }}">{{ $created->translatedFormat($fullFmt) }}</time></span>
</div>

<div class="banner {{ $isBlocked ? 'danger' : ($event->would ? 'warn' : 'info') }}">
  @include('waffle::panel.partials.icon', ['n' => $isBlocked ? 'shield' : ($event->would ? 'eye' : 'info')])
  <div class="grow">
    @if ($isBlocked)
      <strong>{{ $tr('event.blocked_b') }}</strong> {{ $tr('event.blocked') }}
    @elseif ($event->would)
      <strong>{{ $tr('event.shadow_b') }}</strong> {{ $tr('event.shadow', ['what' => $wouldLong]) }}
    @else
      <strong>{{ $tr('event.flag_b') }}</strong> {{ $tr('event.flag') }}
    @endif
  </div>
  <div class="actions">
    <a class="btn small" href="{{ route('waffle.events', ['ip' => $event->ip]) }}">{{ $tr('event.ip_events') }}</a>
    @if ($event->class)<a class="btn small" href="{{ route('waffle.events', ['class' => $event->class]) }}">{{ $tr('event.class_x', ['c' => $event->class]) }}</a>@endif
  </div>
</div>

<div class="detail-grid">
  <section class="card a-quick" aria-labelledby="quick-h">
    <div class="card-header"><h2 id="quick-h">{{ $tr('event.quick') }}</h2><span class="aside">{{ $tr('event.quick_aside') }}</span></div>
    @if ($top)
      <div class="chips">
        <div class="fact"><span>{{ $tr('event.class') }}</span><b>@include('waffle::panel.partials.cls', ['c' => $top['class'] ?? $event->class])</b></div>
        <div class="fact"><span>{{ $tr('event.score') }}</span><b>{{ $top['score'] ?? $event->score }}</b></div>
        <div class="fact"><span>{{ $tr('event.location') }}</span><b>{{ isset($top['location']) ? \Waffle\Laravel\Support\PanelLang::location($top['location'], $panelLocale) : '—' }}</b></div>
        <div class="fact"><span>{{ $tr('event.param') }}</span><b class="mono">{{ $top['param'] ?? '—' }}</b></div>
      </div>
      <figure class="payload">
        <figcaption style="display:flex;align-items:center;gap:8px">{{ $tr('event.matched') }}{{ $topTruncated ? ' '.$tr('event.truncated', ['n' => $num($top['bytes'])]) : '' }}
          @if ($topValue !== '')<button type="button" class="copy" data-copy="{{ $topValue }}" title="{{ $tr('event.copy_value') }}" style="margin-left:auto">@include('waffle::panel.partials.icon', ['n' => 'copy'])<span class="sr-only">{{ $tr('event.copy_value') }}</span></button>@endif</figcaption>
        <pre><code>{{ $topValue !== '' ? $topValue : '—' }}</code></pre>
      </figure>
      @if (! empty($top['rules']))
        <p class="hint" style="margin-top:10px">{{ $tr('event.rules_matched') }} <span class="mono">{{ implode(', ', $top['rules']) }}</span></p>
      @endif
      @if (count($findings) > 1)
        <p class="small muted" style="margin:10px 0 0">{{ $tc('event.more', count($findings) - 1) }} <a href="#temuan">{{ $tr('event.see_findings') }}</a></p>
      @endif
    @else
      <div class="empty compact">
        <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => 'info'])</span>
        <strong>{{ $tr('event.no_detail') }}</strong>
        <p>{{ $tr('event.no_detail_hint') }}</p>
      </div>
    @endif
  </section>

  <section class="card a-detail" aria-labelledby="req-h">
    <div class="card-header"><h2 id="req-h">{{ $tr('event.detail') }}</h2><span class="aside"><time datetime="{{ $created->toIso8601String() }}">{{ $created->translatedFormat($fullFmt) }}</time></span></div>
    <dl class="kv">
      <dt>{{ $tr('event.request') }}</dt><dd class="mono"><span class="method">{{ $event->method }}</span>{{ $event->path }}</dd>
      <dt>User-Agent</dt><dd class="mono">{{ $event->user_agent ?: '—' }}</dd>
      <dt>{{ $tr('event.class_score') }}</dt><dd>{{ $event->class ?? '—' }} / {{ $event->score }}</dd>
      <dt>{{ $tr('event.mode_then') }}</dt><dd>{{ in_array($event->mode, ['off', 'shadow', 'enforce'], true) ? $tr('mode.'.$event->mode) : $event->mode }}</dd>
      <dt>{{ $tr('event.rep_then') }}</dt><dd>{{ $tr('event.points', ['n' => $num((float) $event->reputation, 1)]) }}</dd>
    </dl>
  </section>

  <section class="card flush a-find" id="temuan" aria-labelledby="find-h">
    <div class="card-header"><h2 id="find-h">{{ $tr('event.findings') }}</h2><span class="aside">{{ $tc('event.n_params', count($findings)) }}</span></div>
    @if (count($findings) === 0)
      <div class="empty"><strong>{{ $tr('event.no_detail') }}</strong><p>{{ $tr('event.no_detail_hint') }}</p></div>
    @else
      <div class="table-wrap">
        <table class="tbl stack" role="table">
          <caption class="sr-only">{{ $tr('event.findings_caption') }}</caption>
          <thead role="rowgroup">
            <tr role="row"><th scope="col" role="columnheader">{{ $tr('event.location') }}</th><th scope="col" role="columnheader">{{ $tr('event.param') }}</th><th scope="col" role="columnheader">{{ $tr('event.class') }}</th><th scope="col" role="columnheader" class="num">{{ $tr('event.score') }}</th><th scope="col" role="columnheader">{{ $tr('event.rules') }}</th><th scope="col" role="columnheader">{{ $tr('event.value_cut') }}</th></tr>
          </thead>
          <tbody role="rowgroup">
          @foreach ($findings as $f)
            <tr role="row">
              <td role="cell" data-label="{{ $tr('event.location') }}">{{ isset($f['location']) ? \Waffle\Laravel\Support\PanelLang::location($f['location'], $panelLocale) : '—' }}</td>
              <td role="cell" class="mono" data-label="{{ $tr('event.param') }}">{{ $f['param'] ?? '—' }}</td>
              <td role="cell" data-label="{{ $tr('event.class') }}">@include('waffle::panel.partials.cls', ['c' => $f['class'] ?? null])</td>
              <td role="cell" class="num" data-label="{{ $tr('event.score') }}"><span class="score">{{ $f['score'] ?? 0 }}</span></td>
              <td role="cell" class="mono" data-label="{{ $tr('event.rules') }}">{{ implode(', ', $f['rules'] ?? []) }}</td>
              <td role="cell" class="mono" data-label="{{ $tr('event.value') }}">{{ $f['value'] ?? '' }}@if (($f['bytes'] ?? 0) > strlen($f['value'] ?? ''))<span class="muted"> … ({{ $tr('event.bytes', ['n' => $num($f['bytes'])]) }})</span>@endif</td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>

  <aside class="a-side" aria-label="{{ $tr('event.side') }}">
    <div class="card" style="margin-bottom:20px">
      <div class="card-header"><h2>IP</h2><span class="mono" style="margin-left:auto">{{ $event->ip }}</span><button type="button" class="copy" data-copy="{{ $event->ip }}" title="{{ $tr('copy_ip') }}">@include('waffle::panel.partials.icon', ['n' => 'copy'])<span class="sr-only">{{ $tr('copy_ip') }}</span></button></div>
      <p class="small muted" style="margin-top:0">
        {!! $trh('event.source', ['src' => '<b>'.e(\Waffle\Laravel\Support\PanelLang::ipSource($event->ip_source, $panelLocale)).'</b>']) !!}@if ($event->remote_ip && $event->remote_ip !== $event->ip){!! $trh('event.via_proxy', ['proxy' => '<span class="mono">'.e($event->remote_ip).'</span>']) !!}@endif.
      </p>
      @if ($event->ip_source === 'spoofed')
        <div class="banner warn inset">
          @include('waffle::panel.partials.icon', ['n' => 'alert'])
          <div class="grow">{{ $tr('event.spoofed') }}</div>
        </div>
      @endif
      @if ($subject !== $event->ip)
        <p class="small">{!! $trh('event.subject', ['net' => '<span class="mono">'.e($subject).'</span>']) !!}</p>
      @endif
      <p class="small">{!! $trh('event.rep_now', ['n' => '<b>'.e($num($reputation, 1)).'</b>']) !!}</p>
      @if ($ban)
        <p><span class="pill ban">{{ $tr('banned') }}</span> {{ $ban['expires_at'] ? $tr('event.until', ['t' => \Waffle\Laravel\Support\PanelTime::ts($ban['expires_at'])->translatedFormat($tr('fmt.day_time'))]) : $tr('permanent') }}</p>
        <form method="post" action="{{ route('waffle.unban') }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($tr('event.unban_confirm')) }})">
          @csrf
          <input type="hidden" name="ip" value="{{ $event->ip }}">
          <button class="btn">@include('waffle::panel.partials.icon', ['n' => 'undo']){{ $tr('event.unban') }}</button>
        </form>
      @else
        <form method="post" action="{{ route('waffle.ban') }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($tr('event.ban_confirm')) }})">
          @csrf
          <input type="hidden" name="ip" value="{{ $event->ip }}">
          <input type="hidden" name="reason" value="{{ $tr('event.ban_reason', ['id' => $event->id]) }}">
          <div class="field" style="margin-bottom:12px">
            <label for="ban-minutes">{{ $tr('event.duration') }}</label>
            <select id="ban-minutes" name="minutes">
              <option value="60">{{ $tc('unit.hour', 1) }}</option>
              <option value="1440">{{ $tc('unit.day', 1) }}</option>
              <option value="10080">{{ $tc('unit.day', 7) }}</option>
              <option value="">{{ $tr('permanent') }}</option>
            </select>
          </div>
          <button class="btn danger">@include('waffle::panel.partials.icon', ['n' => 'ban']){{ $tr('event.ban_this') }}</button>
        </form>
      @endif
    </div>

    <div class="card">
      <div class="card-header"><h2>{{ $tr('event.mis') }}</h2></div>
      <p class="small muted">{{ $tr('event.mis_hint') }}</p>
      <div class="actions">
        <a class="btn small" href="{{ route('waffle.settings') }}#f-except__paths">{{ $tr('event.except_path') }}</a>
        <a class="btn small" href="{{ route('waffle.settings') }}#f-block_threshold">{{ $tr('event.change_threshold') }}</a>
      </div>
    </div>
  </aside>
</div>

<p style="margin-top:20px"><a class="btn" href="{{ route('waffle.events') }}">@include('waffle::panel.partials.icon', ['n' => 'arrow-left']){{ $tr('back') }}</a></p>
@endsection

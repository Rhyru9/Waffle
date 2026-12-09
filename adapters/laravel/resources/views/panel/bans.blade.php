@extends('waffle::panel.layout')
@section('title', $tr('bans.title'))
@section('content')
@php
  $oldMinutes = (string) old('minutes', '60'); // bawaan 1 jam: ban permanen harus dipilih sengaja
@endphp

<div class="page-head">
  <h1>{{ $tr('bans.title') }}</h1>
  <span class="pill {{ $active->count() > 0 ? 'ban' : 'plain' }}">{{ $tc('bans.n_active', $active->count()) }}</span>
</div>

<div class="bans-grid">
  <section class="card a-form" aria-labelledby="manual-h">
    <div class="card-header"><h2 id="manual-h">@include('waffle::panel.partials.icon', ['n' => 'ban']){{ $tr('bans.manual') }}</h2></div>
    <form method="post" action="{{ route('waffle.ban') }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($tr('bans.confirm')) }})">
      @csrf
      <div class="ban-form">
        <div class="field">
          <label for="ban-ip">{{ $tr('bans.ip') }}</label>
          <input id="ban-ip" name="ip" value="{{ old('ip') }}" placeholder="{{ $tr('bans.ip_ph') }}" required autocomplete="off" aria-describedby="ban-ip-help"@if ($errors->has('ip')) aria-invalid="true"@endif>
        </div>
        <div class="field">
          <label for="ban-minutes">{{ $tr('bans.duration') }}</label>
          <select id="ban-minutes" name="minutes">
            @if ($oldMinutes !== '' && ! in_array($oldMinutes, ['60', '1440', '10080'], true))
              <option value="{{ $oldMinutes }}" selected>{{ $tc('unit.min', (int) $oldMinutes) }}</option>
            @endif
            <option value="60" @selected($oldMinutes === '60')>{{ $tc('unit.hour', 1) }}</option>
            <option value="1440" @selected($oldMinutes === '1440')>{{ $tc('unit.day', 1) }}</option>
            <option value="10080" @selected($oldMinutes === '10080')>{{ $tc('unit.day', 7) }}</option>
            <option value="" @selected($oldMinutes === '')>{{ $tr('permanent') }}</option>
          </select>
        </div>
        <div class="field">
          <label for="ban-reason">{{ $tr('bans.reason') }} <span class="muted">{{ $tr('bans.optional') }}</span></label>
          <input id="ban-reason" name="reason" value="{{ old('reason') }}" placeholder="{{ $tr('bans.reason_ph') }}" maxlength="200" autocomplete="off">
        </div>
        <div class="actions"><button class="btn danger">@include('waffle::panel.partials.icon', ['n' => 'ban']){{ $tr('bans.ban') }}</button></div>
      </div>
      <p class="hint" id="ban-ip-help" style="margin-top:10px">{{ $tr('bans.ip_help') }}</p>
      @foreach ($errors->all() as $err)<p class="err" role="alert" style="margin-top:8px">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err }}</p>@endforeach
    </form>
  </section>

  <section class="card flush a-active" aria-labelledby="active-h">
    <div class="card-header">
      <h2 id="active-h">{{ $tr('bans.active') }}</h2>
      @if ($active->count() > 5)
        <label class="sr-only" for="ban-filter">{{ $tr('bans.filter') }}</label>
        <input id="ban-filter" class="tfilter" data-tfilter="tbl-active" placeholder="{{ $tr('bans.filter_ph') }}" autocomplete="off" style="margin-left:auto">
      @else
        <span class="aside">{{ $tc('bans.n_addr', $active->count()) }}</span>
      @endif
    </div>
    @if ($active->isEmpty())
      <div class="empty">
        <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => 'shield-check'])</span>
        <strong>{{ $tr('bans.none') }}</strong>
        <p>{{ $tr('bans.none_hint') }}</p>
      </div>
    @else
      @include('waffle::panel.partials.ban-table', ['rows' => $active, 'actions' => true, 'tid' => 'tbl-active'])
    @endif
  </section>

  <section class="card flush a-hist" aria-labelledby="hist-h">
    <div class="card-header">
      <h2 id="hist-h">{{ $tr('bans.history') }}</h2>
      <span class="aside">{{ $tr('bans.last50') }}</span>
    </div>
    @if ($history->isEmpty())
      <div class="empty"><strong>{{ $tr('bans.no_history') }}</strong><p>{{ $tr('bans.no_history_hint') }}</p></div>
    @else
      @include('waffle::panel.partials.ban-table', ['rows' => $history, 'actions' => false])
    @endif
  </section>
</div>

<details class="disclosure" style="margin-top:20px">
  <summary>@include('waffle::panel.partials.icon', ['n' => 'info']){{ $tr('bans.how') }} @include('waffle::panel.partials.icon', ['n' => 'chevron-down', 'iclass' => 'chev'])</summary>
  <div class="disc-body">
    <div class="grid cols-2">
      <div>
        <p class="small">{{ $tr('bans.how_hint') }}</p>
        <ol class="steps-row" aria-label="{{ $tr('bans.steps') }}">
          <li><b>{{ $tc('unit.min', 10) }}</b><span>{{ $tr('bans.offense', ['n' => 1]) }}</span></li>
          <li><b>{{ $tc('unit.hour', 1) }}</b><span>{{ $tr('bans.offense', ['n' => 2]) }}</span></li>
          <li><b>{{ $tc('unit.day', 1) }}</b><span>{{ $tr('bans.offense', ['n' => 3]) }}</span></li>
          <li><b>{{ $tc('unit.day', 7) }}</b><span>{{ $tr('bans.later') }}</span></li>
        </ol>
      </div>
      <p class="small" style="margin:0">{{ $tr('bans.manual_hint') }}</p>
    </div>
  </div>
</details>
@endsection

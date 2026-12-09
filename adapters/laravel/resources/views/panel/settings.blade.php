@extends('waffle::panel.layout')
@section('title', $tr('set.title'))
@section('content')
@php
  // Nama field memakai "__" sebagai pengganti titik (kontrak controller, jangan diubah).
  $id = fn ($key) => str_replace('.', '__', $key);
  $val = fn ($key) => old($id($key), data_get($s, $key));
  $tag = fn ($key) => array_key_exists($key, $overrides)
      ? '<span class="tag over">'.e($tr('set.over')).'</span>'
      : '<span class="tag">'.e($tr('set.from_config')).'</span>';
  $err = fn ($key) => $errors->first($id($key));
  // Hubungkan hint dan pesan error ke input (aria-describedby); aria-invalid ditulis di tiap field.
  $describedBy = fn ($key) => 'h-'.$id($key).($err($key) ? ' e-'.$id($key) : '');
  $duration = function ($d) use ($tc) {
      if ($d >= 86400 && $d % 86400 === 0) return $tc('unit.day', $d / 86400);
      if ($d >= 3600 && $d % 3600 === 0) return $tc('unit.hour', $d / 3600);
      return $tc('unit.min', intdiv((int) $d, 60));
  };
  $list = fn ($key) => implode("\n", (array) $val($key));

  // Contoh pengaruh ambang pada skor (server-render; JS hanya memperbarui secara langsung).
  $dRaw = $val('detect_threshold');
  $detect = max(1, (int) (($dRaw === null || $dRaw === '') ? $packThreshold : $dRaw));
  $bRaw = $val('block_threshold');
  $block = max(1, (int) (($bRaw === null || $bRaw === '') ? 4 : $bRaw));
  $blockFrom = max($detect, $block);
  $zone = fn ($n) => $n < $detect ? 'z-ignore' : ($n < $blockFrom ? 'z-flag' : 'z-block');
  $zoneText = fn ($n) => $tr('set.zone.'.($n < $detect ? 'ignore' : ($n < $blockFrom ? 'flag' : 'block')));
  $modes = [
      'off' => [$tr('mode.off'), 'power', $tr('set.mode_desc.off'), null],
      'shadow' => [$tr('mode.shadow'), 'eye', $tr('set.mode_desc.shadow'), $tr('set.mode_note.shadow')],
      'enforce' => [$tr('mode.enforce'), 'shield-check', $tr('set.mode_desc.enforce'), $tr('set.mode_note.enforce')],
  ];
  $currentMode = data_get($s, 'mode');
@endphp

<div class="page-head">
  <h1>{{ $tr('set.title') }}</h1>
  <span class="chip">@include('waffle::panel.partials.icon', ['n' => 'lock']){{ $tr('set.admin_only') }}</span>
</div>

@if ($errors->any())
  <div class="banner danger" role="alert" tabindex="-1" id="settings-errors">
    @include('waffle::panel.partials.icon', ['n' => 'alert'])
    <div class="grow">
      <strong>{{ $tr('set.errors') }}</strong>
      <ul class="small errlist">
        @foreach ($errors->getMessages() as $field => $messages)
          <li><a href="#f-{{ $field }}">{{ $messages[0] }}</a></li>
        @endforeach
      </ul>
    </div>
  </div>
@endif

<nav class="toc" aria-label="{{ $tr('set.toc') }}">
  <a href="#sec-mode">{{ $tr('set.sec.mode') }}</a>
  <a href="#sec-except">{{ $tr('set.sec.except') }}</a>
  <a href="#sec-fail">{{ $tr('set.sec.fail') }}</a>
  <a href="#sec-rep">{{ $tr('set.toc_rep') }}</a>
  <a href="#sec-ip">{{ $tr('set.sec.ip') }}</a>
</nav>

<form method="post" action="{{ route('waffle.settings.save') }}"
      data-current-mode="{{ $currentMode }}"
      onsubmit="return waffleSettingsSubmit(this)">@csrf

<section class="card set-card high" id="sec-mode" aria-labelledby="h-sec-mode">
  <div class="set-head">
    <h2 id="h-sec-mode">{{ $tr('set.sec.mode') }}</h2>
    <span class="risk high">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $tr('set.risk_high') }}</span>
    <span class="aside">{{ $tr('set.mode_aside') }}</span>
  </div>
  <div class="set-body">
    <fieldset id="f-mode" tabindex="-1" aria-describedby="h-mode{{ $err('mode') ? ' e-mode' : '' }}">
      <legend>{{ $tr('set.mode') }} {!! $tag('mode') !!}</legend>
      <div class="mode-grid">
        @foreach ($modes as $k => [$name, $icon, $desc, $note])
          <label class="mode-card {{ $k }}" for="f-mode-{{ $k }}">
            <input type="radio" id="f-mode-{{ $k }}" name="mode" value="{{ $k }}" @checked($val('mode') === $k)>
            <span class="mc-body">
              <span class="mc-head">@include('waffle::panel.partials.icon', ['n' => $icon]){{ $name }}<span class="mc-radio" aria-hidden="true"></span></span>
              <span class="mc-desc">{{ $desc }}</span>
              @if ($currentMode === $k)<span class="mc-note">{{ $tr('set.mode_current') }}</span>@elseif ($note)<span class="mc-note muted">{{ $note }}</span>@endif
            </span>
          </label>
        @endforeach
      </div>
      <p class="hint" id="h-mode" style="margin-top:10px">{{ $tr('set.mode_hint') }}</p>
      @if ($err('mode'))<p class="err" id="e-mode">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('mode') }}</p>@endif
    </fieldset>

    @isset($wouldBlock)
      <div class="banner info inset" style="margin:0">
        @include('waffle::panel.partials.icon', ['n' => 'radar'])
        <div class="grow">{!! $trh('set.would_preview', ['n' => '<b>'.e($num($wouldBlock)).'</b>']) !!}</div>
      </div>
    @endisset

    <div class="fields two">
      <div class="field">
        <div class="field-head"><label for="f-detect_threshold">{{ $tr('set.detect') }}</label>{!! $tag('detect_threshold') !!}</div>
        <input id="f-detect_threshold" type="number" name="detect_threshold" min="1" max="40" inputmode="numeric" value="{{ $val('detect_threshold') }}" placeholder="{{ $tr('set.detect_ph', ['n' => $packThreshold]) }}" aria-describedby="{{ $describedBy('detect_threshold') }}"@if ($err('detect_threshold')) aria-invalid="true"@endif>
        <p class="hint" id="h-detect_threshold">{{ $tr('set.detect_hint', ['n' => $packThreshold]) }}</p>
        @if ($err('detect_threshold'))<p class="err" id="e-detect_threshold">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('detect_threshold') }}</p>@endif
      </div>
      <div class="field">
        <div class="field-head"><label for="f-block_threshold">{{ $tr('set.block') }}</label>{!! $tag('block_threshold') !!}</div>
        <input id="f-block_threshold" type="number" name="block_threshold" min="1" max="40" inputmode="numeric" value="{{ $val('block_threshold') }}" aria-describedby="{{ $describedBy('block_threshold') }}"@if ($err('block_threshold')) aria-invalid="true"@endif>
        <p class="hint" id="h-block_threshold">{{ $tr('set.block_hint') }}</p>
        @if ($err('block_threshold'))<p class="err" id="e-block_threshold">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('block_threshold') }}</p>@endif
      </div>
    </div>

    <div class="ladder" id="ladder" data-pack="{{ $packThreshold }}">
      <h3>{{ $tr('set.ladder') }}</h3>
      <ol aria-label="{{ $tr('set.ladder_aria') }}">
        @foreach (range(1, 10) as $n)
          <li class="{{ $zone($n) }}" data-n="{{ $n }}">{{ $n }}<small>{{ $zoneText($n) }}</small></li>
        @endforeach
      </ol>
      <ul id="ladder-key" aria-live="polite">
        <li id="lk-ignore">{{ $detect > 1 ? $tr('set.lk_ignore', ['to' => $detect - 1]) : $tr('set.lk_ignore_none') }}</li>
        <li id="lk-flag">{{ $blockFrom > $detect ? $tr('set.lk_flag', ['range' => $detect.($blockFrom - 1 > $detect ? '–'.($blockFrom - 1) : '')]) : $tr('set.lk_flag_none') }}</li>
        <li id="lk-block">{{ $tr('set.lk_block', ['from' => $blockFrom]) }}</li>
      </ul>
      <p class="ex">{{ $tr('set.ladder_ex') }}</p>
    </div>
  </div>
</section>

<section class="card set-card" id="sec-except" aria-labelledby="h-sec-except">
  <div class="set-head">
    <h2 id="h-sec-except">{{ $tr('set.sec.except') }}</h2>
    <span class="risk mid">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $tr('set.risk_mid') }}</span>
    <span class="aside">{{ $tr('set.except_aside') }}</span>
  </div>
  <div class="set-body">
    <div class="banner warn inset" style="margin:0">
      @include('waffle::panel.partials.icon', ['n' => 'alert'])
      <div class="grow">{!! $trh('set.except_warn', ['b' => '<b>'.e($tr('set.except_warn_b')).'</b>']) !!}</div>
    </div>
    <div class="fields two">
      <div class="field">
        <div class="field-head"><label for="f-except__ips">{{ $tr('set.except_ips') }}</label>{!! $tag('except.ips') !!}</div>
        <textarea id="f-except__ips" name="except__ips" rows="3" spellcheck="false" autocomplete="off" placeholder="10.0.0.0/8" aria-describedby="{{ $describedBy('except.ips') }}"@if ($err('except.ips')) aria-invalid="true"@endif>{{ $list('except.ips') }}</textarea>
        <p class="hint" id="h-except__ips">{!! $trh('set.except_ips_hint', ['a' => '<code>10.0.0.0/8</code>']) !!}</p>
        @if ($err('except.ips'))<p class="err" id="e-except__ips">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('except.ips') }}</p>@endif
      </div>
      <div class="field">
        <div class="field-head"><label for="f-except__paths">{{ $tr('set.except_paths') }}</label>{!! $tag('except.paths') !!}</div>
        <textarea id="f-except__paths" name="except__paths" rows="3" spellcheck="false" autocomplete="off" placeholder="webhooks/*" aria-describedby="{{ $describedBy('except.paths') }}"@if ($err('except.paths')) aria-invalid="true"@endif>{{ $list('except.paths') }}</textarea>
        <p class="hint" id="h-except__paths">{!! $trh('set.except_paths_hint', ['a' => '<code>webhooks/*</code>', 'b' => '<code>api/upload</code>']) !!}</p>
        @if ($err('except.paths'))<p class="err" id="e-except__paths">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('except.paths') }}</p>@endif
      </div>
    </div>
  </div>
</section>

<section class="card set-card" id="sec-fail" aria-labelledby="h-sec-fail">
  <div class="set-head">
    <h2 id="h-sec-fail">{{ $tr('set.sec.fail') }}</h2>
    <span class="risk mid">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $tr('set.risk_mid') }}</span>
    <span class="aside">{{ $tr('set.fail_aside') }}</span>
  </div>
  <div class="set-body">
    <div class="fields two">
      <div class="field">
        <div class="field-head"><label for="f-limits__oversize_action">{{ $tr('set.oversize') }}</label>{!! $tag('limits.oversize_action') !!}</div>
        <select id="f-limits__oversize_action" name="limits__oversize_action" aria-describedby="{{ $describedBy('limits.oversize_action') }}"@if ($err('limits.oversize_action')) aria-invalid="true"@endif>
          @foreach (['skip', 'flag', 'block'] as $k)
            <option value="{{ $k }}" @selected($val('limits.oversize_action') === $k)>{{ $tr('set.oversize_opt.'.$k) }}</option>
          @endforeach
        </select>
        <p class="hint" id="h-limits__oversize_action">{{ $tr('set.oversize_hint', ['n' => $num($s['limits']['max_value_bytes'])]) }}</p>
        @if ($err('limits.oversize_action'))<p class="err" id="e-limits__oversize_action">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('limits.oversize_action') }}</p>@endif
      </div>
      <div class="field">
        <div class="field-head"><label for="f-on_error">{{ $tr('set.on_error') }}</label>{!! $tag('on_error') !!}</div>
        <select id="f-on_error" name="on_error" aria-describedby="{{ $describedBy('on_error') }}"@if ($err('on_error')) aria-invalid="true"@endif>
          <option value="block" @selected($val('on_error') === 'block')>{{ $tr('set.on_error_opt.block') }}</option>
          <option value="allow" @selected($val('on_error') === 'allow')>{{ $tr('set.on_error_opt.allow') }}</option>
        </select>
        <p class="hint" id="h-on_error">{{ $tr('set.on_error_hint') }}</p>
        @if ($err('on_error'))<p class="err" id="e-on_error">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('on_error') }}</p>@endif
      </div>
    </div>
  </div>
</section>

<section class="card set-card" id="sec-rep" aria-labelledby="h-sec-rep">
  <div class="set-head">
    <h2 id="h-sec-rep">{{ $tr('set.sec.rep') }}</h2>
    <span class="risk low">{{ $tr('set.risk_low') }}</span>
    <span class="aside">{{ $tr('set.rep_aside') }}</span>
  </div>
  <div class="set-body">
    <div class="field">
      <label class="switch-row" for="f-reputation__enabled">
        <input id="f-reputation__enabled" class="switch" type="checkbox" role="switch" name="reputation__enabled" value="1" @checked($val('reputation.enabled'))>
        <span>{{ $tr('set.rep_enabled') }}</span>
        {!! $tag('reputation.enabled') !!}
      </label>
    </div>
    <div class="fields two">
      <div class="field">
        <div class="field-head"><label for="f-reputation__ban_threshold">{{ $tr('set.ban_threshold') }}</label>{!! $tag('reputation.ban_threshold') !!}</div>
        <input id="f-reputation__ban_threshold" type="number" name="reputation__ban_threshold" min="1" max="1000" inputmode="numeric" value="{{ $val('reputation.ban_threshold') }}" aria-describedby="{{ $describedBy('reputation.ban_threshold') }}"@if ($err('reputation.ban_threshold')) aria-invalid="true"@endif>
        <p class="hint" id="h-reputation__ban_threshold">{{ $tr('set.ban_threshold_hint') }}</p>
        @if ($err('reputation.ban_threshold'))<p class="err" id="e-reputation__ban_threshold">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('reputation.ban_threshold') }}</p>@endif
      </div>
      <div class="field">
        <div class="field-head"><label for="f-reputation__half_life">{{ $tr('set.half_life') }}</label>{!! $tag('reputation.half_life') !!}</div>
        <input id="f-reputation__half_life" type="number" name="reputation__half_life" min="10" max="604800" inputmode="numeric" value="{{ $val('reputation.half_life') }}" aria-describedby="{{ $describedBy('reputation.half_life') }}"@if ($err('reputation.half_life')) aria-invalid="true"@endif>
        <p class="hint" id="h-reputation__half_life">{{ $tr('set.half_life_hint', ['steps' => implode(' → ', array_map($duration, $s['reputation']['ban_durations'] ?? []))]) }}</p>
        @if ($err('reputation.half_life'))<p class="err" id="e-reputation__half_life">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('reputation.half_life') }}</p>@endif
      </div>
    </div>
  </div>
</section>

<section class="card set-card" id="sec-ip" aria-labelledby="h-sec-ip">
  <div class="set-head">
    <h2 id="h-sec-ip">{{ $tr('set.sec.ip') }}</h2>
    <span class="risk low">{{ $tr('set.risk_low') }}</span>
    <span class="aside">{{ $tr('set.ip_aside') }}</span>
  </div>
  <div class="set-body">
    <div class="field">
      <div class="field-head"><label for="f-client_ip__trusted_proxies">{{ $tr('set.proxies') }}</label>{!! $tag('client_ip.trusted_proxies') !!}</div>
      <textarea id="f-client_ip__trusted_proxies" name="client_ip__trusted_proxies" rows="2" spellcheck="false" autocomplete="off" placeholder="cloudflare, 10.0.0.0/8" aria-describedby="{{ $describedBy('client_ip.trusted_proxies') }}"@if ($err('client_ip.trusted_proxies')) aria-invalid="true"@endif>{{ $list('client_ip.trusted_proxies') }}</textarea>
      <p class="hint" id="h-client_ip__trusted_proxies">{!! $trh('set.proxies_hint', ['a' => '<code>cloudflare</code>', 'b' => '<code>private</code>']) !!}</p>
      @if ($err('client_ip.trusted_proxies'))<p class="err" id="e-client_ip__trusted_proxies">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('client_ip.trusted_proxies') }}</p>@endif
    </div>
    <div class="field">
      <label class="switch-row" for="f-rate_limit__enabled">
        <input id="f-rate_limit__enabled" class="switch" type="checkbox" role="switch" name="rate_limit__enabled" value="1" @checked($val('rate_limit.enabled'))>
        <span>{{ $tr('set.rate') }}</span>
        {!! $tag('rate_limit.enabled') !!}
      </label>
      <div class="unit-row">
        <input id="f-rate_limit__max" type="number" name="rate_limit__max" min="1" inputmode="numeric" value="{{ $val('rate_limit.max') }}" aria-label="{{ $tr('set.rate_max') }}" aria-describedby="h-rate_limit__max{{ $err('rate_limit.max') ? ' e-rate_limit__max' : '' }}"@if ($err('rate_limit.max')) aria-invalid="true"@endif>
        <span class="small">{{ $tr('set.rate_per') }}</span>
        <input id="f-rate_limit__per" type="number" name="rate_limit__per" min="1" inputmode="numeric" value="{{ $val('rate_limit.per') }}" aria-label="{{ $tr('set.rate_secs') }}" aria-describedby="h-rate_limit__max{{ $err('rate_limit.per') ? ' e-rate_limit__per' : '' }}"@if ($err('rate_limit.per')) aria-invalid="true"@endif>
        <span class="small">{{ $tr('set.rate_unit') }}</span>
      </div>
      <p class="hint" id="h-rate_limit__max">{{ $tr('set.rate_hint') }}</p>
      @if ($err('rate_limit.max'))<p class="err" id="e-rate_limit__max">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('rate_limit.max') }}</p>@endif
      @if ($err('rate_limit.per'))<p class="err" id="e-rate_limit__per">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('rate_limit.per') }}</p>@endif
    </div>
  </div>
</section>

<div class="savebar">
  <div class="savebar-in">
    <p class="hint" id="save-hint" aria-live="polite">@include('waffle::panel.partials.icon', ['n' => 'info'])<span>{{ $tr('set.save_hint') }}</span></p>
    <button class="btn primary" type="submit">@include('waffle::panel.partials.icon', ['n' => 'check']){{ $tr('set.save') }}</button>
  </div>
</div>
</form>

<div class="reset-zone">
  <p><b>{{ $tr('set.reset_b') }}</b> {!! $trh('set.reset_hint', ['file' => '<code>config/waffle.php</code>']) !!}</p>
  <form method="post" action="{{ route('waffle.settings.reset') }}"
        onsubmit="return confirm({{ \Illuminate\Support\Js::from($tr('set.reset_confirm')) }})">@csrf
    <button class="btn">@include('waffle::panel.partials.icon', ['n' => 'undo']){{ $tr('set.reset') }}</button>
  </form>
</div>

@php
  // Teks untuk skrip di bawah (tangga ambang, konfirmasi, penanda belum disimpan).
  $setText = [
      'enforce' => $tr('set.confirm_enforce'), 'off' => $tr('set.confirm_off'), 'dirty' => $tr('set.dirty'),
      'zone' => ['ignore' => $tr('set.zone.ignore'), 'flag' => $tr('set.zone.flag'), 'block' => $tr('set.zone.block')],
      'ignore' => $tr('set.lk_ignore'), 'ignoreNone' => $tr('set.lk_ignore_none'), 'flag' => $tr('set.lk_flag'),
      'flagNone' => $tr('set.lk_flag_none'), 'block' => $tr('set.lk_block'),
  ];
@endphp
<script>
var WF_SET = @json($setText);
function waffleSettingsSubmit(form) {
  var checked = form.querySelector('[name="mode"]:checked');
  var mode = checked ? checked.value : form.dataset.currentMode;
  var current = form.dataset.currentMode;
  if (mode === 'enforce' && current !== 'enforce') {
    return confirm(WF_SET.enforce);
  }
  if (mode === 'off' && current !== 'off') {
    return confirm(WF_SET.off);
  }
  return true;
}
@if ($errors->any())
document.getElementById('settings-errors').focus();
@endif
/* Peningkatan progresif: panel tetap berfungsi penuh tanpa blok ini. */
(function () {
  var form = document.querySelector('form[data-current-mode]');
  var ladder = document.getElementById('ladder');
  if (!form) return;
  var dIn = form.querySelector('[name="detect_threshold"]');
  var bIn = form.querySelector('[name="block_threshold"]');
  var pack = ladder ? parseInt(ladder.getAttribute('data-pack'), 10) || 3 : 3;
  function num(el, fallback) {
    var n = parseInt(el && el.value, 10);
    return isNaN(n) || n < 1 ? fallback : n;
  }
  function renderLadder() {
    if (!ladder) return;
    var d = num(dIn, pack), b = num(bIn, 4), from = Math.max(d, b);
    var cells = ladder.querySelectorAll('ol li');
    for (var i = 0; i < cells.length; i++) {
      var n = i + 1;
      var z = n < d ? 'z-ignore' : (n < from ? 'z-flag' : 'z-block');
      cells[i].className = z;
      cells[i].querySelector('small').textContent = WF_SET.zone[n < d ? 'ignore' : (n < from ? 'flag' : 'block')];
    }
    document.getElementById('lk-ignore').textContent = d > 1 ? WF_SET.ignore.replace(':to', d - 1) : WF_SET.ignoreNone;
    document.getElementById('lk-flag').textContent = from > d
      ? WF_SET.flag.replace(':range', d + (from - 1 > d ? '–' + (from - 1) : ''))
      : WF_SET.flagNone;
    document.getElementById('lk-block').textContent = WF_SET.block.replace(':from', from);
  }
  if (dIn) dIn.addEventListener('input', renderLadder);
  if (bIn) bIn.addEventListener('input', renderLadder);
  var hint = document.querySelector('#save-hint span');
  var dirty = false;
  function markDirty() {
    if (dirty || !hint) return;
    dirty = true;
    hint.textContent = WF_SET.dirty;
    hint.className = 'dirty';
  }
  form.addEventListener('input', markDirty);
  form.addEventListener('change', markDirty);
})();
</script>
@endsection

@extends('waffle::panel.layout')
@section('title', 'Pengaturan')
@section('content')
@php
  // Nama field memakai "__" sebagai pengganti titik (kontrak controller, jangan diubah).
  $id = fn ($key) => str_replace('.', '__', $key);
  $val = fn ($key) => old($id($key), data_get($s, $key));
  $tag = fn ($key) => array_key_exists($key, $overrides)
      ? '<span class="tag over">diubah di panel</span>'
      : '<span class="tag">dari config</span>';
  $err = fn ($key) => $errors->first($id($key));
  // Hubungkan hint dan pesan error ke input (aria-describedby); aria-invalid ditulis di tiap field.
  $describedBy = fn ($key) => 'h-'.$id($key).($err($key) ? ' e-'.$id($key) : '');
  $duration = function ($d) {
      if ($d >= 86400) return ($d / 86400).' hari';
      if ($d >= 3600) return ($d / 3600).' jam';
      return ($d / 60).' menit';
  };
  $list = fn ($key) => implode("\n", (array) $val($key));

  // Contoh pengaruh ambang pada skor (server-render; JS hanya memperbarui secara langsung).
  $dRaw = $val('detect_threshold');
  $detect = max(1, (int) (($dRaw === null || $dRaw === '') ? $packThreshold : $dRaw));
  $bRaw = $val('block_threshold');
  $block = max(1, (int) (($bRaw === null || $bRaw === '') ? 4 : $bRaw));
  $blockFrom = max($detect, $block);
  $zone = fn ($n) => $n < $detect ? 'z-ignore' : ($n < $blockFrom ? 'z-flag' : 'z-block');
  $zoneText = fn ($n) => $n < $detect ? 'abaikan' : ($n < $blockFrom ? 'catat' : 'blokir');
  $modes = [
      'off' => ['Nonaktif', 'power', 'Tidak memeriksa request dan tidak mencatat event.', null],
      'shadow' => ['Shadow', 'eye', 'Catat saja, tidak memblokir. Hasil prediksi muncul di kolom “jika enforce”.', 'Disarankan untuk memulai'],
      'enforce' => ['Enforce', 'shield-check', 'Blokir dan ban: request di atas ambang ditolak, IP berulang dapat di-ban.', 'Langsung berdampak ke pengunjung'],
  ];
  $currentMode = data_get($s, 'mode');
@endphp

<div class="page-head">
  <h1>Pengaturan</h1>
  <span class="chip">@include('waffle::panel.partials.icon', ['n' => 'lock'])hanya pengelola</span>
  <p class="sub">Perubahan berlaku setelah tombol Simpan ditekan. Mengubah mode ke enforce langsung membuat Waffle memblokir request yang melewati ambang.</p>
</div>

@if ($errors->any())
  <div class="banner danger" role="alert" tabindex="-1" id="settings-errors">
    @include('waffle::panel.partials.icon', ['n' => 'alert'])
    <div class="grow">
      <strong>Ada pengaturan yang perlu diperbaiki.</strong>
      <ul class="small errlist">
        @foreach ($errors->getMessages() as $field => $messages)
          <li><a href="#f-{{ $field }}">{{ $messages[0] }}</a></li>
        @endforeach
      </ul>
    </div>
  </div>
@endif

<nav class="toc" aria-label="Bagian pengaturan">
  <a href="#sec-mode">Mode dan ambang</a>
  <a href="#sec-except">Pengecualian</a>
  <a href="#sec-fail">Kebijakan saat gagal</a>
  <a href="#sec-rep">Reputasi dan ban</a>
  <a href="#sec-ip">IP asli dan rate limit</a>
</nav>

<form method="post" action="{{ route('waffle.settings.save') }}"
      data-current-mode="{{ $currentMode }}"
      onsubmit="return waffleSettingsSubmit(this)">@csrf

<section class="card set-card high" id="sec-mode" aria-labelledby="h-sec-mode">
  <div class="set-head">
    <h2 id="h-sec-mode">Mode dan ambang</h2>
    <span class="risk high">@include('waffle::panel.partials.icon', ['n' => 'alert'])Berisiko tinggi</span>
    <span class="aside">kontrol utama</span>
  </div>
  <div class="set-body">
    <fieldset id="f-mode" tabindex="-1" aria-describedby="h-mode{{ $err('mode') ? ' e-mode' : '' }}">
      <legend>Mode {!! $tag('mode') !!}</legend>
      <div class="mode-grid">
        @foreach ($modes as $k => [$name, $icon, $desc, $note])
          <label class="mode-card {{ $k }}" for="f-mode-{{ $k }}">
            <input type="radio" id="f-mode-{{ $k }}" name="mode" value="{{ $k }}" @checked($val('mode') === $k)>
            <span class="mc-body">
              <span class="mc-head">@include('waffle::panel.partials.icon', ['n' => $icon]){{ $name }}<span class="mc-radio" aria-hidden="true"></span></span>
              <span class="mc-desc">{{ $desc }}</span>
              @if ($currentMode === $k)<span class="mc-note">Mode saat ini</span>@elseif ($note)<span class="mc-note muted">{{ $note }}</span>@endif
            </span>
          </label>
        @endforeach
      </div>
      <p class="hint" id="h-mode" style="margin-top:10px">Mulai dari shadow 1–2 minggu, tinjau event, lalu pindah ke enforce. Perubahan ke enforce akan meminta konfirmasi.</p>
      @if ($err('mode'))<p class="err" id="e-mode">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('mode') }}</p>@endif
    </fieldset>

    @isset($wouldBlock)
      <div class="banner info inset" style="margin:0">
        @include('waffle::panel.partials.icon', ['n' => 'radar'])
        <div class="grow">Berdasarkan 24 jam terakhir, sekitar <b>{{ number_format($wouldBlock) }}</b> request akan diblokir bila enforce aktif sekarang.</div>
      </div>
    @endisset

    <div class="fields two">
      <div class="field">
        <div class="field-head"><label for="f-detect_threshold">Ambang deteksi</label>{!! $tag('detect_threshold') !!}</div>
        <input id="f-detect_threshold" type="number" name="detect_threshold" min="1" max="40" inputmode="numeric" value="{{ $val('detect_threshold') }}" placeholder="{{ $packThreshold }} (paket)" aria-describedby="{{ $describedBy('detect_threshold') }}"@if ($err('detect_threshold')) aria-invalid="true"@endif>
        <p class="hint" id="h-detect_threshold">Skor minimum agar parameter dicatat. Kosongkan untuk memakai ambang paket aturan ({{ $packThreshold }}).</p>
        @if ($err('detect_threshold'))<p class="err" id="e-detect_threshold">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('detect_threshold') }}</p>@endif
      </div>
      <div class="field">
        <div class="field-head"><label for="f-block_threshold">Ambang blokir</label>{!! $tag('block_threshold') !!}</div>
        <input id="f-block_threshold" type="number" name="block_threshold" min="1" max="40" inputmode="numeric" value="{{ $val('block_threshold') }}" aria-describedby="{{ $describedBy('block_threshold') }}"@if ($err('block_threshold')) aria-invalid="true"@endif>
        <p class="hint" id="h-block_threshold">Skor minimum agar request diblokir pada enforce. Naikkan bila shadow test menunjukkan salah blokir; turunkan bila banyak serangan lolos.</p>
        @if ($err('block_threshold'))<p class="err" id="e-block_threshold">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('block_threshold') }}</p>@endif
      </div>
    </div>

    <div class="ladder" id="ladder" data-pack="{{ $packThreshold }}">
      <h3>Pengaruh ambang pada skor</h3>
      <ol aria-label="Skor 1 sampai 10 dan tindakannya">
        @foreach (range(1, 10) as $n)
          <li class="{{ $zone($n) }}" data-n="{{ $n }}">{{ $n }}<small>{{ $zoneText($n) }}</small></li>
        @endforeach
      </ol>
      <ul id="ladder-key" aria-live="polite">
        <li id="lk-ignore">@if ($detect > 1)Skor 1–{{ $detect - 1 }}: diabaikan.@else Tidak ada skor yang diabaikan.@endif</li>
        <li id="lk-flag">@if ($blockFrom > $detect)Skor {{ $detect }}@if ($blockFrom - 1 > $detect)–{{ $blockFrom - 1 }}@endif: dicatat saja, tidak diblokir.@else Tidak ada rentang “catat saja”: setiap temuan langsung diblokir pada enforce.@endif</li>
        <li id="lk-block">Skor {{ $blockFrom }} ke atas: diblokir pada enforce (di shadow hanya dicatat sebagai “jika enforce”).</li>
      </ul>
      <p class="ex">Skor adalah jumlah bobot aturan yang cocok pada satu parameter (1–4 per aturan). Contoh: dua aturan bobot 2 menghasilkan skor 4.</p>
    </div>
  </div>
</section>

<section class="card set-card" id="sec-except" aria-labelledby="h-sec-except">
  <div class="set-head">
    <h2 id="h-sec-except">Pengecualian</h2>
    <span class="risk mid">@include('waffle::panel.partials.icon', ['n' => 'alert'])Berisiko</span>
    <span class="aside">gunakan seperlunya</span>
  </div>
  <div class="set-body">
    <div class="banner warn inset" style="margin:0">
      @include('waffle::panel.partials.icon', ['n' => 'alert'])
      <div class="grow">Yang dikecualikan <b>tidak diperiksa sama sekali</b>, jadi serangan lewat IP atau path ini tidak akan terdeteksi. Pakai untuk webhook tepercaya atau pengujian, bukan untuk meredam false positive umum.</div>
    </div>
    <div class="fields two">
      <div class="field">
        <div class="field-head"><label for="f-except__ips">IP dikecualikan</label>{!! $tag('except.ips') !!}</div>
        <textarea id="f-except__ips" name="except__ips" rows="3" spellcheck="false" autocomplete="off" placeholder="10.0.0.0/8" aria-describedby="{{ $describedBy('except.ips') }}"@if ($err('except.ips')) aria-invalid="true"@endif>{{ $list('except.ips') }}</textarea>
        <p class="hint" id="h-except__ips">Satu per baris atau dipisah koma. CIDR didukung, mis. <code>10.0.0.0/8</code>.</p>
        @if ($err('except.ips'))<p class="err" id="e-except__ips">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('except.ips') }}</p>@endif
      </div>
      <div class="field">
        <div class="field-head"><label for="f-except__paths">Path dikecualikan</label>{!! $tag('except.paths') !!}</div>
        <textarea id="f-except__paths" name="except__paths" rows="3" spellcheck="false" autocomplete="off" placeholder="webhooks/*" aria-describedby="{{ $describedBy('except.paths') }}"@if ($err('except.paths')) aria-invalid="true"@endif>{{ $list('except.paths') }}</textarea>
        <p class="hint" id="h-except__paths">Pola wildcard, mis. <code>webhooks/*</code>, <code>api/upload</code>.</p>
        @if ($err('except.paths'))<p class="err" id="e-except__paths">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('except.paths') }}</p>@endif
      </div>
    </div>
  </div>
</section>

<section class="card set-card" id="sec-fail" aria-labelledby="h-sec-fail">
  <div class="set-head">
    <h2 id="h-sec-fail">Kebijakan saat gagal</h2>
    <span class="risk mid">@include('waffle::panel.partials.icon', ['n' => 'alert'])Berisiko</span>
    <span class="aside">apa yang terjadi bila Waffle tidak bisa memeriksa</span>
  </div>
  <div class="set-body">
    <div class="fields two">
      <div class="field">
        <div class="field-head"><label for="f-limits__oversize_action">Nilai terlalu besar</label>{!! $tag('limits.oversize_action') !!}</div>
        <select id="f-limits__oversize_action" name="limits__oversize_action" aria-describedby="{{ $describedBy('limits.oversize_action') }}"@if ($err('limits.oversize_action')) aria-invalid="true"@endif>
          @foreach (['skip' => 'Lewati — tidak diperiksa', 'flag' => 'Catat (+1 reputasi)', 'block' => 'Blokir (hanya enforce)'] as $k => $label)
            <option value="{{ $k }}" @selected($val('limits.oversize_action') === $k)>{{ $label }}</option>
          @endforeach
        </select>
        <p class="hint" id="h-limits__oversize_action">Batas {{ number_format($s['limits']['max_value_bytes']) }} byte per nilai. Nilai lebih besar tidak diperiksa.</p>
        @if ($err('limits.oversize_action'))<p class="err" id="e-limits__oversize_action">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('limits.oversize_action') }}</p>@endif
      </div>
      <div class="field">
        <div class="field-head"><label for="f-on_error">Mesin gagal</label>{!! $tag('on_error') !!}</div>
        <select id="f-on_error" name="on_error" aria-describedby="{{ $describedBy('on_error') }}"@if ($err('on_error')) aria-invalid="true"@endif>
          <option value="block" @selected($val('on_error') === 'block')>Blokir (fail-closed, disarankan)</option>
          <option value="allow" @selected($val('on_error') === 'allow')>Loloskan (fail-open)</option>
        </select>
        <p class="hint" id="h-on_error">Fail-closed mencegah penyerang lolos dengan sengaja memicu galat. Fail-open lebih aman untuk ketersediaan.</p>
        @if ($err('on_error'))<p class="err" id="e-on_error">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('on_error') }}</p>@endif
      </div>
    </div>
  </div>
</section>

<section class="card set-card" id="sec-rep" aria-labelledby="h-sec-rep">
  <div class="set-head">
    <h2 id="h-sec-rep">Reputasi IP dan ban otomatis</h2>
    <span class="risk low">Konfigurasi</span>
    <span class="aside">untuk penyerang berulang</span>
  </div>
  <div class="set-body">
    <div class="field">
      <label class="switch-row" for="f-reputation__enabled">
        <input id="f-reputation__enabled" class="switch" type="checkbox" role="switch" name="reputation__enabled" value="1" @checked($val('reputation.enabled'))>
        <span>Ban otomatis berdasarkan reputasi</span>
        {!! $tag('reputation.enabled') !!}
      </label>
    </div>
    <div class="fields two">
      <div class="field">
        <div class="field-head"><label for="f-reputation__ban_threshold">Ambang ban (poin)</label>{!! $tag('reputation.ban_threshold') !!}</div>
        <input id="f-reputation__ban_threshold" type="number" name="reputation__ban_threshold" min="1" max="1000" inputmode="numeric" value="{{ $val('reputation.ban_threshold') }}" aria-describedby="{{ $describedBy('reputation.ban_threshold') }}"@if ($err('reputation.ban_threshold')) aria-invalid="true"@endif>
        <p class="hint" id="h-reputation__ban_threshold">Temuan yang memblokir menambah poin sebesar skornya; temuan yang hanya dicatat menambah 1 poin.</p>
        @if ($err('reputation.ban_threshold'))<p class="err" id="e-reputation__ban_threshold">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('reputation.ban_threshold') }}</p>@endif
      </div>
      <div class="field">
        <div class="field-head"><label for="f-reputation__half_life">Half-life (detik)</label>{!! $tag('reputation.half_life') !!}</div>
        <input id="f-reputation__half_life" type="number" name="reputation__half_life" min="10" max="604800" inputmode="numeric" value="{{ $val('reputation.half_life') }}" aria-describedby="{{ $describedBy('reputation.half_life') }}"@if ($err('reputation.half_life')) aria-invalid="true"@endif>
        <p class="hint" id="h-reputation__half_life">Poin meluruh setengah setiap selang ini. Durasi ban bertingkat: {{ implode(' → ', array_map($duration, $s['reputation']['ban_durations'] ?? [])) }}.</p>
        @if ($err('reputation.half_life'))<p class="err" id="e-reputation__half_life">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('reputation.half_life') }}</p>@endif
      </div>
    </div>
  </div>
</section>

<section class="card set-card" id="sec-ip" aria-labelledby="h-sec-ip">
  <div class="set-head">
    <h2 id="h-sec-ip">IP asli dan rate limit</h2>
    <span class="risk low">Konfigurasi</span>
    <span class="aside">penting di belakang proxy</span>
  </div>
  <div class="set-body">
    <div class="field">
      <div class="field-head"><label for="f-client_ip__trusted_proxies">Proxy tepercaya</label>{!! $tag('client_ip.trusted_proxies') !!}</div>
      <textarea id="f-client_ip__trusted_proxies" name="client_ip__trusted_proxies" rows="2" spellcheck="false" autocomplete="off" placeholder="cloudflare, 10.0.0.0/8" aria-describedby="{{ $describedBy('client_ip.trusted_proxies') }}"@if ($err('client_ip.trusted_proxies')) aria-invalid="true"@endif>{{ $list('client_ip.trusted_proxies') }}</textarea>
      <p class="hint" id="h-client_ip__trusted_proxies">Header X-Forwarded-For / CF-Connecting-IP hanya dibaca bila koneksi datang dari alamat ini. Preset: <code>cloudflare</code>, <code>private</code>. Kosong = selalu pakai alamat koneksi langsung.</p>
      @if ($err('client_ip.trusted_proxies'))<p class="err" id="e-client_ip__trusted_proxies">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('client_ip.trusted_proxies') }}</p>@endif
    </div>
    <div class="field">
      <label class="switch-row" for="f-rate_limit__enabled">
        <input id="f-rate_limit__enabled" class="switch" type="checkbox" role="switch" name="rate_limit__enabled" value="1" @checked($val('rate_limit.enabled'))>
        <span>Rate limit</span>
        {!! $tag('rate_limit.enabled') !!}
      </label>
      <div class="unit-row">
        <input id="f-rate_limit__max" type="number" name="rate_limit__max" min="1" inputmode="numeric" value="{{ $val('rate_limit.max') }}" aria-label="Jumlah request" aria-describedby="h-rate_limit__max{{ $err('rate_limit.max') ? ' e-rate_limit__max' : '' }}"@if ($err('rate_limit.max')) aria-invalid="true"@endif>
        <span class="small">request per</span>
        <input id="f-rate_limit__per" type="number" name="rate_limit__per" min="1" inputmode="numeric" value="{{ $val('rate_limit.per') }}" aria-label="Detik" aria-describedby="h-rate_limit__max{{ $err('rate_limit.per') ? ' e-rate_limit__per' : '' }}"@if ($err('rate_limit.per')) aria-invalid="true"@endif>
        <span class="small">detik per IP</span>
      </div>
      <p class="hint" id="h-rate_limit__max">Rate limit kasar per IP. Melewati batas memberi 429 dan menambah reputasi.</p>
      @if ($err('rate_limit.max'))<p class="err" id="e-rate_limit__max">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('rate_limit.max') }}</p>@endif
      @if ($err('rate_limit.per'))<p class="err" id="e-rate_limit__per">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err('rate_limit.per') }}</p>@endif
    </div>
  </div>
</section>

<div class="savebar">
  <div class="savebar-in">
    <p class="hint" id="save-hint" aria-live="polite">@include('waffle::panel.partials.icon', ['n' => 'info'])<span>Perubahan langsung berlaku setelah disimpan.</span></p>
    <button class="btn primary" type="submit">@include('waffle::panel.partials.icon', ['n' => 'check'])Simpan pengaturan</button>
  </div>
</div>
</form>

<div class="reset-zone">
  <p><b>Kembalikan ke config.</b> Menghapus semua perubahan dari panel; nilai kembali mengikuti <code>config/waffle.php</code>.</p>
  <form method="post" action="{{ route('waffle.settings.reset') }}"
        onsubmit="return confirm('Kembalikan semua pengaturan ke nilai di config/waffle.php? Perubahan dari panel akan dihapus.')">@csrf
    <button class="btn">@include('waffle::panel.partials.icon', ['n' => 'undo'])Kembalikan ke config</button>
  </form>
</div>

<script>
function waffleSettingsSubmit(form) {
  var checked = form.querySelector('[name="mode"]:checked');
  var mode = checked ? checked.value : form.dataset.currentMode;
  var current = form.dataset.currentMode;
  if (mode === 'enforce' && current !== 'enforce') {
    return confirm('Aktifkan mode enforce? Waffle akan mulai memblokir request dan dapat mem-ban IP.');
  }
  if (mode === 'off' && current !== 'off') {
    return confirm('Nonaktifkan Waffle? Tidak ada request yang akan diperiksa.');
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
      cells[i].querySelector('small').textContent = n < d ? 'abaikan' : (n < from ? 'catat' : 'blokir');
    }
    document.getElementById('lk-ignore').textContent = d > 1 ? 'Skor 1–' + (d - 1) + ': diabaikan.' : 'Tidak ada skor yang diabaikan.';
    document.getElementById('lk-flag').textContent = from > d
      ? 'Skor ' + d + (from - 1 > d ? '–' + (from - 1) : '') + ': dicatat saja, tidak diblokir.'
      : 'Tidak ada rentang “catat saja”: setiap temuan langsung diblokir pada enforce.';
    document.getElementById('lk-block').textContent = 'Skor ' + from + ' ke atas: diblokir pada enforce (di shadow hanya dicatat sebagai “jika enforce”).';
  }
  if (dIn) dIn.addEventListener('input', renderLadder);
  if (bIn) bIn.addEventListener('input', renderLadder);
  var hint = document.querySelector('#save-hint span');
  var dirty = false;
  function markDirty() {
    if (dirty || !hint) return;
    dirty = true;
    hint.textContent = 'Ada perubahan yang belum disimpan.';
    hint.className = 'dirty';
  }
  form.addEventListener('input', markDirty);
  form.addEventListener('change', markDirty);
})();
</script>
@endsection

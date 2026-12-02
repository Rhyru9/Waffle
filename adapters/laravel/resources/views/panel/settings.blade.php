@extends('wafer::panel.layout')
@section('title', 'Pengaturan')
@section('content')
@php
  $val = fn ($key) => old(str_replace('.', '__', $key), data_get($s, $key));
  $tag = fn ($key) => array_key_exists($key, $overrides) ? '<span class="pill">diubah di panel</span>' : '<span class="muted" style="font-size:12px">config</span>';
  $err = fn ($key) => $errors->first(str_replace('.', '__', $key));
@endphp
<h1>Pengaturan</h1>
<form method="post" action="{{ route('wafer.settings.save') }}">@csrf
<div class="card">
  <h2>Mode</h2>
  <table>
    <tr><th style="width:240px">Mode {!! $tag('mode') !!}</th><td>
      <select name="mode">@foreach (['off' => 'off — tidak berjalan', 'shadow' => 'shadow — catat saja, tidak memblokir', 'enforce' => 'enforce — blokir dan ban'] as $k => $label)<option value="{{ $k }}" @selected($val('mode') === $k)>{{ $label }}</option>@endforeach</select>
      <div class="muted">Mulai dari shadow 1–2 minggu, periksa event, lalu pindah ke enforce.</div><div class="err">{{ $err('mode') }}</div>
    </td></tr>
    <tr><th>Ambang deteksi {!! $tag('detect_threshold') !!}</th><td>
      <input type="number" name="detect_threshold" min="1" max="40" value="{{ $val('detect_threshold') }}" placeholder="{{ $packThreshold }} (paket)">
      <div class="muted">Skor minimum agar parameter dicatat. Kosong = ambang paket aturan ({{ $packThreshold }}).</div><div class="err">{{ $err('detect_threshold') }}</div>
    </td></tr>
    <tr><th>Ambang blokir {!! $tag('block_threshold') !!}</th><td>
      <input type="number" name="block_threshold" min="1" max="40" value="{{ $val('block_threshold') }}">
      <div class="muted">Skor minimum agar request diblokir pada enforce. Lebih tinggi = lebih sedikit salah blokir.</div><div class="err">{{ $err('block_threshold') }}</div>
    </td></tr>
  </table>
</div>
<div class="card">
  <h2>Reputasi IP dan ban otomatis</h2>
  <table>
    <tr><th style="width:240px">Aktif {!! $tag('reputation.enabled') !!}</th><td><label><input type="checkbox" name="reputation__enabled" value="1" @checked($val('reputation.enabled'))> ban otomatis berdasarkan reputasi</label></td></tr>
    <tr><th>Ambang ban (poin) {!! $tag('reputation.ban_threshold') !!}</th><td>
      <input type="number" name="reputation__ban_threshold" min="1" max="1000" value="{{ $val('reputation.ban_threshold') }}">
      <div class="muted">Temuan yang memblokir menambah poin sebesar skornya; temuan yang hanya ditandai (di bawah ambang blokir) menambah reputation.flag_points (bawaan 1).</div><div class="err">{{ $err('reputation.ban_threshold') }}</div>
    </td></tr>
    <tr><th>Half-life (detik) {!! $tag('reputation.half_life') !!}</th><td>
      <input type="number" name="reputation__half_life" min="10" max="604800" value="{{ $val('reputation.half_life') }}">
      <div class="muted">Poin meluruh setengah setiap selang ini. Durasi ban bertingkat: {{ implode(' → ', array_map(fn ($d) => $d >= 86400 ? ($d / 86400).' hari' : ($d >= 3600 ? ($d / 3600).' jam' : ($d / 60).' menit'), $s['reputation']['ban_durations'] ?? [])) }}.</div><div class="err">{{ $err('reputation.half_life') }}</div>
    </td></tr>
  </table>
</div>
<div class="card">
  <h2>IP asli dan rate limit</h2>
  <table>
    <tr><th style="width:240px">Proxy tepercaya {!! $tag('client_ip.trusted_proxies') !!}</th><td>
      <input name="client_ip__trusted_proxies" size="60" value="{{ implode(', ', (array) $val('client_ip.trusted_proxies')) }}">
      <div class="muted">Header X-Forwarded-For / CF-Connecting-IP hanya dibaca bila koneksi datang dari sini. Preset: <code>cloudflare</code>, <code>private</code>. Kosong = selalu REMOTE_ADDR.</div>
    </td></tr>
    <tr><th>Rate limit {!! $tag('rate_limit.enabled') !!}</th><td>
      <label><input type="checkbox" name="rate_limit__enabled" value="1" @checked($val('rate_limit.enabled'))> aktif</label>
      <input type="number" name="rate_limit__max" min="1" value="{{ $val('rate_limit.max') }}" style="width:100px"> request per
      <input type="number" name="rate_limit__per" min="1" value="{{ $val('rate_limit.per') }}" style="width:80px"> detik per IP
      <div class="err">{{ $err('rate_limit.max') }} {{ $err('rate_limit.per') }}</div>
    </td></tr>
  </table>
</div>
<div class="card">
  <h2>Kebijakan kegagalan</h2>
  <table>
    <tr><th style="width:240px">Nilai terlalu besar {!! $tag('limits.oversize_action') !!}</th><td>
      <select name="limits__oversize_action">@foreach (['skip' => 'lewati', 'flag' => 'catat (+1 reputasi)', 'block' => 'blokir (enforce)'] as $k => $label)<option value="{{ $k }}" @selected($val('limits.oversize_action') === $k)>{{ $label }}</option>@endforeach</select>
      <span class="muted">batas {{ number_format($s['limits']['max_value_bytes']) }} byte per nilai</span>
    </td></tr>
    <tr><th>Mesin gagal {!! $tag('on_error') !!}</th><td>
      <select name="on_error"><option value="block" @selected($val('on_error') === 'block')>blokir (fail-closed, disarankan)</option><option value="allow" @selected($val('on_error') === 'allow')>loloskan (fail-open)</option></select>
    </td></tr>
  </table>
</div>
<div class="card">
  <h2>Pengecualian</h2>
  <table>
    <tr><th style="width:240px">IP dikecualikan {!! $tag('except.ips') !!}</th><td>
      <input name="except__ips" size="60" value="{{ implode(', ', (array) $val('except.ips')) }}">
      <div class="muted">Dipisah koma. CIDR didukung (10.0.0.0/8).</div>
    </td></tr>
    <tr><th>Path dikecualikan {!! $tag('except.paths') !!}</th><td>
      <input name="except__paths" size="60" value="{{ implode(', ', (array) $val('except.paths')) }}">
      <div class="muted">Pola wildcard, mis. webhooks/*, api/upload.</div>
    </td></tr>
  </table>
</div>
<button class="btn primary">Simpan</button>
</form>
<form method="post" action="{{ route('wafer.settings.reset') }}" style="margin-top:12px" onsubmit="return confirm('Kembalikan semua pengaturan ke config/wafer.php?')">@csrf
  <button class="btn">Kembalikan ke config</button>
</form>
@endsection

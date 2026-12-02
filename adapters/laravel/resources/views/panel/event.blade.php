@extends('wafer::panel.layout')
@section('title', 'Event #'.$event->id)
@section('content')
<h1>Event #{{ $event->id }} <span class="pill {{ $event->action }}">{{ $event->action }}</span>@if ($event->would) <span class="muted" style="font-size:14px;font-weight:400">pada enforce: {{ $event->would }}</span>@endif</h1>
<div class="grid g2">
  <div class="card">
    <table>
      <tr><th>Waktu</th><td>{{ \Illuminate\Support\Carbon::parse($event->created_at)->timezone(config('app.timezone'))->format('d M Y H:i:s') }}</td></tr>
      <tr><th>Request</th><td class="mono">{{ $event->method }} {{ $event->path }}</td></tr>
      <tr><th>User-Agent</th><td class="mono">{{ $event->user_agent }}</td></tr>
      <tr><th>Kelas / skor</th><td>{{ $event->class ?? '-' }} / {{ $event->score }}</td></tr>
      <tr><th>Mode</th><td>{{ $event->mode }}</td></tr>
    </table>
  </div>
  <div class="card">
    <h2>IP <span class="mono">{{ $event->ip }}</span></h2>
    <p class="muted">
      Sumber: <b>{{ $event->ip_source ?? 'remote_addr' }}</b>@if ($event->remote_ip && $event->remote_ip !== $event->ip), lewat proxy <span class="mono">{{ $event->remote_ip }}</span>@endif.
      @if ($event->ip_source === 'spoofed')<br>Klien mengirim header penerusan (X-Forwarded-For dll.) langsung tanpa proxy tepercaya; header itu diabaikan.@endif
      @if ($subject !== $event->ip)<br>Reputasi dan ban berlaku untuk jaringan <span class="mono">{{ $subject }}</span>.@endif
    </p>
    <p>Reputasi saat ini: <b>{{ number_format($reputation, 1) }}</b> poin <span class="muted">(saat event: {{ $event->reputation }})</span></p>
    @if ($ban)
      <p><span class="pill ban">di-ban</span> {{ $ban['expires_at'] ? 'sampai '.\Illuminate\Support\Carbon::createFromTimestamp($ban['expires_at'], config('app.timezone'))->format('d M H:i') : 'permanen' }}</p>
      <form method="post" action="{{ route('wafer.unban') }}">@csrf<input type="hidden" name="ip" value="{{ $event->ip }}"><button class="btn">Cabut ban</button></form>
    @else
      <form class="inline" method="post" action="{{ route('wafer.ban') }}">@csrf
        <input type="hidden" name="ip" value="{{ $event->ip }}">
        <input type="hidden" name="reason" value="manual dari event #{{ $event->id }}">
        <select name="minutes"><option value="60">1 jam</option><option value="1440">1 hari</option><option value="10080">7 hari</option><option value="">permanen</option></select>
        <button class="btn danger">Ban IP ini</button>
      </form>
    @endif
    <p><a href="{{ route('wafer.events', ['ip' => $event->ip]) }}">Semua event dari IP ini →</a></p>
  </div>
</div>
<div class="card">
  <h2>Temuan</h2>
  <table>
    <thead><tr><th>Lokasi</th><th>Parameter</th><th>Kelas</th><th class="num">Skor</th><th>Aturan</th><th>Nilai (potongan)</th></tr></thead>
    <tbody>
    @foreach ($findings as $f)
      <tr>
        <td>{{ $f['location'] }}</td><td class="mono">{{ $f['param'] }}</td><td class="mono">{{ $f['class'] }}</td>
        <td class="num">{{ $f['score'] }}</td>
        <td class="mono">{{ implode(', ', $f['rules'] ?? []) }}</td>
        <td class="mono">{{ $f['value'] ?? '' }}@if (($f['bytes'] ?? 0) > strlen($f['value'] ?? ''))<span class="muted"> … ({{ number_format($f['bytes']) }} byte)</span>@endif</td>
      </tr>
    @endforeach
    </tbody>
  </table>
</div>
@endsection

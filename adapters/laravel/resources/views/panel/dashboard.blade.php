@extends('wafer::panel.layout')
@section('title', 'Ringkasan')
@section('content')
@php
  $tz = config('app.timezone');
  $hourLabel = fn ($ts) => \Illuminate\Support\Carbon::createFromTimestamp($ts, $tz)->format('H:00');
  $reqRows = array_map(fn ($h) => [
      'label' => $hourLabel($h['hour']),
      'tip' => $hourLabel($h['hour']).' — '.number_format($h['requests']).' request',
      'parts' => [[$h['requests'], '--series-1']],
  ], $hourly);
  $detRows = array_map(fn ($h) => [
      'label' => $hourLabel($h['hour']),
      'tip' => $hourLabel($h['hour']).' — ditandai '.number_format($h['flagged']).', diblokir '.number_format($h['blocked']),
      'parts' => [[$h['flagged'], '--series-2'], [$h['blocked'], '--series-7']],
  ], $hourly);
  $maxClass = max(1, (int) ($classes->max('n') ?? 1));
@endphp

<div style="display:flex;align-items:center;gap:12px;margin-bottom:16px">
  <h1 style="margin:0">Ringkasan 24 jam</h1>
  <span class="pill {{ $mode }}">mode {{ $mode }}</span>
  <span class="muted">paket aturan {{ $version }}</span>
</div>
@if ($mode === 'shadow')
  <div class="card muted">Mode <b>shadow</b>: tidak ada request yang diblokir. Kolom "would" di daftar event menunjukkan apa yang akan terjadi pada mode enforce.</div>
@endif

<div class="grid g4" style="margin-bottom:16px">
  <div class="card tile"><div class="label"><span class="key" style="background:var(--series-1)"></span>Request diperiksa</div><div class="value">{{ number_format($totals['requests']) }}</div></div>
  <div class="card tile"><div class="label"><span class="key" style="background:var(--series-2)"></span>Ditandai</div><div class="value">{{ number_format($totals['flagged']) }}</div></div>
  <div class="card tile"><div class="label"><span class="key" style="background:var(--series-7)"></span>Diblokir</div><div class="value">{{ number_format($totals['blocked']) }}</div></div>
  <div class="card tile"><div class="label">Ban aktif</div><div class="value"><a href="{{ route('wafer.bans') }}">{{ number_format($totals['bans']) }}</a></div></div>
</div>

<div class="grid g2">
  <div class="card">
    <h2>Request per jam</h2>
    @include('wafer::panel.partials.columns', ['rows' => $reqRows, 'title' => 'Request per jam, 24 jam terakhir'])
  </div>
  <div class="card">
    <h2>Temuan per jam</h2>
    <div class="legend"><span><i style="background:var(--series-2)"></i>Ditandai</span><span><i style="background:var(--series-7)"></i>Diblokir</span></div>
    @include('wafer::panel.partials.columns', ['rows' => $detRows, 'title' => 'Temuan per jam: ditandai dan diblokir'])
  </div>
</div>
<details class="card"><summary>Tabel data per jam</summary>
  <table><thead><tr><th>Jam</th><th class="num">Request</th><th class="num">Ditandai</th><th class="num">Diblokir</th></tr></thead><tbody>
  @foreach (array_reverse($hourly) as $h)
    <tr><td>{{ $hourLabel($h['hour']) }}</td><td class="num">{{ number_format($h['requests']) }}</td><td class="num">{{ number_format($h['flagged']) }}</td><td class="num">{{ number_format($h['blocked']) }}</td></tr>
  @endforeach
  </tbody></table>
</details>

<div class="grid g2">
  <div class="card">
    <h2>Kelas serangan</h2>
    @forelse ($classes as $c)
      <div class="hbar">
        <a class="mono" href="{{ route('wafer.events', ['class' => $c->class]) }}">{{ $c->class }}</a>
        <div class="track"><div class="fill" style="width:{{ round($c->n / $maxClass * 100, 1) }}%"></div></div>
        <span class="num" style="text-align:right">{{ number_format($c->n) }}</span>
      </div>
    @empty
      <p class="muted">Belum ada temuan dalam 24 jam terakhir.</p>
    @endforelse
  </div>
  <div class="card">
    <h2>IP teratas</h2>
    <table><thead><tr><th>IP</th><th class="num">Event</th><th class="num">Skor maks</th><th>Terakhir</th></tr></thead><tbody>
    @forelse ($ips as $row)
      <tr>
        <td><a class="mono" href="{{ route('wafer.events', ['ip' => $row->ip]) }}">{{ $row->ip }}</a> @if ($activeIps->has($row->ip))<span class="pill ban">di-ban</span>@endif</td>
        <td class="num">{{ number_format($row->n) }}</td><td class="num">{{ $row->top }}</td>
        <td class="muted">{{ \Illuminate\Support\Carbon::parse($row->last)->diffForHumans() }}</td>
      </tr>
    @empty
      <tr><td colspan="4" class="muted">Belum ada.</td></tr>
    @endforelse
    </tbody></table>
  </div>
</div>

<div class="card">
  <h2>Event terbaru <a href="{{ route('wafer.events') }}" style="font-weight:400;font-size:13px">lihat semua →</a></h2>
  @include('wafer::panel.partials.event-table', ['events' => $recent])
</div>
@endsection

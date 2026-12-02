<table>
  <thead><tr><th>Waktu</th><th>IP</th><th>Request</th><th>Kelas</th><th class="num">Skor</th><th>Aksi</th></tr></thead>
  <tbody>
  @forelse ($events as $e)
    <tr>
      <td class="muted" style="white-space:nowrap"><a href="{{ route('wafer.event', $e->id) }}">{{ \Illuminate\Support\Carbon::parse($e->created_at)->timezone(config('app.timezone'))->format('d M H:i:s') }}</a></td>
      <td><a class="mono" href="{{ route('wafer.events', ['ip' => $e->ip]) }}">{{ $e->ip }}</a>@if (($e->ip_source ?? null) === 'spoofed') <span class="pill flag" title="header penerusan palsu diabaikan">spoof</span>@endif</td>
      <td class="mono">{{ $e->method }} {{ \Illuminate\Support\Str::limit($e->path, 60) }}</td>
      <td>@if ($e->class)<a class="mono" href="{{ route('wafer.events', ['class' => $e->class]) }}">{{ $e->class }}</a>@endif</td>
      <td class="num">{{ $e->score }}</td>
      <td><span class="pill {{ $e->action }}">{{ $e->action }}</span>@if ($e->would) <span class="muted">→ {{ $e->would }}</span>@endif</td>
    </tr>
  @empty
    <tr><td colspan="6" class="muted">Belum ada event.</td></tr>
  @endforelse
  </tbody>
</table>

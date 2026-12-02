<table>
  <thead><tr><th>IP</th><th>Alasan</th><th>Sumber</th><th class="num">Pelanggaran ke</th><th>Mulai</th><th>Berakhir</th>@if ($actions)<th></th>@endif</tr></thead>
  <tbody>
  @forelse ($rows as $b)
    <tr>
      <td><a class="mono" href="{{ route('wafer.events', ['ip' => $b->ip]) }}">{{ $b->ip }}</a></td>
      <td>{{ $b->reason }}</td><td>{{ $b->source }}</td><td class="num">{{ $b->offense }}</td>
      <td class="muted">{{ \Illuminate\Support\Carbon::parse($b->created_at)->timezone(config('app.timezone'))->format('d M H:i') }}</td>
      <td class="muted">
        @if ($b->lifted_at) dicabut {{ \Illuminate\Support\Carbon::parse($b->lifted_at)->timezone(config('app.timezone'))->format('d M H:i') }}
        @elseif ($b->expires_at) {{ \Illuminate\Support\Carbon::parse($b->expires_at)->timezone(config('app.timezone'))->format('d M H:i') }}
        @else permanen @endif
      </td>
      @if ($actions)
        <td><form method="post" action="{{ route('wafer.unban') }}">@csrf<input type="hidden" name="ip" value="{{ $b->ip }}"><button class="btn">Cabut</button></form></td>
      @endif
    </tr>
  @empty
    <tr><td colspan="7" class="muted">Tidak ada.</td></tr>
  @endforelse
  </tbody>
</table>

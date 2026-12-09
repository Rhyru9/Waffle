{{--
  Tabel event. $events: iterable baris waffle_events. Baris dapat diklik (JS) dan waktunya tetap tautan (tanpa JS).
  Status: pill PENUH = yang benar-benar terjadi; pill PUTUS-PUTUS = prediksi bila mode enforce diaktifkan.
  Di bawah 980px tiap baris menjadi kartu (role ARIA menjaga semantik tabel).
--}}
@php
  $statusLabels = ['flag' => 'Dicatat', 'block' => 'Diblokir', 'ban' => 'Di-ban', 'error' => 'Galat mesin', 'oversize' => 'Terlalu besar'];
  $wouldLabels = ['block' => 'Akan diblokir', 'ban' => 'Akan di-ban'];
  $blockAt = (int) ($waffleBlock ?? 4);
@endphp
<div class="table-wrap">
  <table class="tbl stack ev" role="table">
    <caption class="sr-only">Daftar event</caption>
    <thead role="rowgroup">
      <tr role="row">
        <th scope="col" role="columnheader">Waktu</th>
        <th scope="col" role="columnheader">Status</th>
        <th scope="col" role="columnheader">Request</th>
        <th scope="col" role="columnheader">IP</th>
        <th scope="col" role="columnheader">Kelas</th>
        <th scope="col" role="columnheader" class="num">Skor</th>
      </tr>
    </thead>
    <tbody role="rowgroup">
    @forelse ($events as $e)
      @php
        $created = \Illuminate\Support\Carbon::parse($e->created_at)->timezone(config('app.timezone'));
        $spoofed = ($e->ip_source ?? null) === 'spoofed';
        $sev = $e->score >= $blockAt ? 'high' : ($e->score >= max(1, $blockAt - 1) ? 'mid' : '');
      @endphp
      <tr role="row" data-href="{{ route('waffle.event', $e->id) }}">
        <td role="cell" class="c-time when" data-label="Waktu">
          <a href="{{ route('waffle.event', $e->id) }}" title="{{ $created->translatedFormat('d M Y H:i:s') }}"><time datetime="{{ $created->toIso8601String() }}">{{ $created->diffForHumans() }}</time></a>
          <span class="sub">{{ $created->translatedFormat('d M H:i') }}</span>
        </td>
        <td role="cell" class="c-act" data-label="Status">
          @if ($e->would && $e->action === 'flag')
            <span class="pill would" title="Mode shadow: diteruskan, tetapi akan {{ strtolower($wouldLabels[$e->would] ?? $e->would) }} pada enforce">{{ $wouldLabels[$e->would] ?? $e->would }}</span>
          @else
            <span class="pill {{ $e->action }}">{{ $statusLabels[$e->action] ?? $e->action }}</span>
          @endif
        </td>
        <td role="cell" class="c-req" data-label="Request" title="{{ $e->method }} {{ $e->path }}">
          <span class="req"><span class="method">{{ $e->method }}</span><span class="mono path">{{ \Illuminate\Support\Str::limit($e->path, 64) }}</span></span>
        </td>
        <td role="cell" class="c-ip" data-label="IP">
          <a class="mono" href="{{ route('waffle.events', ['ip' => $e->ip]) }}" title="Semua event dari IP ini">{{ $e->ip }}</a>
          @if ($spoofed)<span class="pill flag plain" title="Header penerusan dari klien tidak dipercaya dan diabaikan">header palsu</span>@endif
        </td>
        <td role="cell" class="c-class" data-label="Kelas">@include('waffle::panel.partials.cls', ['c' => $e->class])</td>
        <td role="cell" class="c-score num" data-label="Skor"><span class="sev {{ $sev }}" title="Skor {{ $e->score }} (blokir mulai {{ $blockAt }})">{{ $e->score }}</span></td>
      </tr>
    @empty
      <tr role="row" class="tbl-empty"><td role="cell" colspan="6" class="no-label">Belum ada event.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>

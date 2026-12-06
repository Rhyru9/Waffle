{{--
  Tabel event. $events: iterable baris waffle_events. Di bawah 760px tiap baris menjadi kartu (role ARIA menjaga semantik tabel).
  Kolom: Waktu · IP · Request · Kelas · Skor · Tindakan.
  Bahasa tindakan: pill PENUH = yang benar-benar terjadi; pill PUTUS-PUTUS = prediksi bila mode enforce diaktifkan.
--}}
@php
  $actionLabels = [
      'flag' => 'dicatat',
      'block' => 'diblokir',
      'ban' => 'di-ban',
      'error' => 'galat mesin',
      'oversize' => 'nilai terlalu besar',
  ];
  $wouldLabels = ['block' => 'akan diblokir', 'ban' => 'akan di-ban'];
@endphp
<div class="table-wrap">
  <table class="tbl stack ev" role="table">
    <caption class="sr-only">Daftar event yang ditandai Waffle</caption>
    <thead role="rowgroup">
      <tr role="row">
        <th scope="col" role="columnheader">Waktu</th>
        <th scope="col" role="columnheader">IP</th>
        <th scope="col" role="columnheader">Request</th>
        <th scope="col" role="columnheader">Kelas</th>
        <th scope="col" role="columnheader" class="num">Skor</th>
        <th scope="col" role="columnheader">Tindakan</th>
      </tr>
    </thead>
    <tbody role="rowgroup">
    @forelse ($events as $e)
      @php
        $created = \Illuminate\Support\Carbon::parse($e->created_at)->timezone(config('app.timezone'));
        $spoofed = ($e->ip_source ?? null) === 'spoofed';
      @endphp
      <tr role="row">
        <td role="cell" class="c-time" data-label="Waktu" style="white-space:nowrap">
          <a href="{{ route('waffle.event', $e->id) }}"><time datetime="{{ $created->toIso8601String() }}">{{ $created->format('d M H:i:s') }}</time></a>
          <span class="sub">{{ $created->diffForHumans() }}</span>
        </td>
        <td role="cell" class="c-ip" data-label="IP">
          <a class="mono" href="{{ route('waffle.events', ['ip' => $e->ip]) }}">{{ $e->ip }}</a>
          @if ($spoofed)<span class="pill flag plain" title="Header penerusan dari klien tidak dipercaya dan diabaikan">header palsu</span>@endif
        </td>
        <td role="cell" class="c-req" data-label="Request" title="{{ $e->method }} {{ $e->path }}">
          <span class="method">{{ $e->method }}</span><span class="mono path">{{ \Illuminate\Support\Str::limit($e->path, 60) }}</span>
        </td>
        <td role="cell" class="c-class" data-label="Kelas">@if ($e->class)<a class="mono" href="{{ route('waffle.events', ['class' => $e->class]) }}">{{ $e->class }}</a>@else<span class="muted">—</span>@endif</td>
        <td role="cell" class="c-score num" data-label="Skor"><span class="score">{{ $e->score }}</span></td>
        <td role="cell" class="c-act" data-label="Tindakan">
          <div class="stack-actions">
            <span class="pill {{ $e->action }}">{{ $actionLabels[$e->action] ?? $e->action }}</span>
            @if ($e->would)
              <span class="pill would" title="Prediksi: bila mode diganti ke enforce, request ini {{ $wouldLabels[$e->would] ?? $e->would }}.">jika enforce: {{ $wouldLabels[$e->would] ?? $e->would }}</span>
            @endif
          </div>
        </td>
      </tr>
    @empty
      <tr role="row" class="tbl-empty"><td role="cell" colspan="6" class="no-label">Belum ada event yang cocok.</td></tr>
    @endforelse
    </tbody>
  </table>
</div>

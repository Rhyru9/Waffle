{{--
  Tabel event. $events: iterable baris waffle_events. Baris dapat diklik (JS) dan waktunya tetap tautan (tanpa JS).
  Status: pill PENUH = yang benar-benar terjadi; pill PUTUS-PUTUS = prediksi bila mode enforce diaktifkan.
  Di bawah 980px tiap baris menjadi kartu (role ARIA menjaga semantik tabel).
--}}
@php
  $statusLabel = fn ($a) => in_array($a, ['flag', 'block', 'ban', 'error', 'oversize'], true) ? $tr('action.'.$a) : $a;
  $wouldLabel = fn ($w) => in_array($w, ['block', 'ban'], true) ? $tr('would.'.$w) : $w;
  $blockAt = (int) ($waffleBlock ?? 4);
@endphp
<div class="table-wrap">
  <table class="tbl stack ev" role="table">
    <caption class="sr-only">{{ $tr('table.caption') }}</caption>
    <thead role="rowgroup">
      <tr role="row">
        <th scope="col" role="columnheader">{{ $tr('table.time') }}</th>
        <th scope="col" role="columnheader">{{ $tr('table.status') }}</th>
        <th scope="col" role="columnheader">{{ $tr('table.request') }}</th>
        <th scope="col" role="columnheader">{{ $tr('table.ip') }}</th>
        <th scope="col" role="columnheader">{{ $tr('table.class') }}</th>
        <th scope="col" role="columnheader" class="num">{{ $tr('table.score') }}</th>
      </tr>
    </thead>
    <tbody role="rowgroup">
    @forelse ($events as $e)
      @php
        $created = \Waffle\Laravel\Support\PanelTime::db($e->created_at);
        $spoofed = ($e->ip_source ?? null) === 'spoofed';
        $sev = $e->score >= $blockAt ? 'high' : ($e->score >= max(1, $blockAt - 1) ? 'mid' : '');
      @endphp
      <tr role="row" data-href="{{ route('waffle.event', $e->id) }}">
        <td role="cell" class="c-time when" data-label="{{ $tr('table.time') }}">
          <a href="{{ route('waffle.event', $e->id) }}" title="{{ $created->translatedFormat($tr('fmt.full')) }}"><time datetime="{{ $created->toIso8601String() }}">{{ $created->diffForHumans() }}</time></a>
          <span class="sub">{{ $created->translatedFormat($tr('fmt.day_time')) }}</span>
        </td>
        <td role="cell" class="c-act" data-label="{{ $tr('table.status') }}">
          @if ($e->would && $e->action === 'flag')
            <span class="pill would" title="{{ $tr('table.would_title', ['what' => in_array($e->would, ['block', 'ban'], true) ? $tr('would_long.'.$e->would) : $e->would]) }}">{{ $wouldLabel($e->would) }}</span>
          @else
            <span class="pill {{ $e->action }}">{{ $statusLabel($e->action) }}</span>
          @endif
        </td>
        <td role="cell" class="c-req" data-label="{{ $tr('table.request') }}" title="{{ $e->method }} {{ $e->path }}">
          <span class="req"><span class="method">{{ $e->method }}</span><span class="mono path">{{ \Illuminate\Support\Str::limit($e->path, 64) }}</span></span>
        </td>
        <td role="cell" class="c-ip" data-label="{{ $tr('table.ip') }}">
          <a class="mono" href="{{ route('waffle.events', ['ip' => $e->ip]) }}" title="{{ $tr('table.ip_all') }}">{{ $e->ip }}</a>
          @if ($spoofed)<span class="pill flag plain" title="{{ $tr('table.spoofed_title') }}">{{ $tr('table.spoofed') }}</span>@endif
        </td>
        <td role="cell" class="c-class" data-label="{{ $tr('table.class') }}">@include('waffle::panel.partials.cls', ['c' => $e->class])</td>
        <td role="cell" class="c-score num" data-label="{{ $tr('table.score') }}"><span class="sev {{ $sev }}" title="{{ $tr('table.score_title', ['s' => $e->score, 'b' => $blockAt]) }}">{{ $e->score }}</span></td>
      </tr>
    @empty
      <tr role="row" class="tbl-empty"><td role="cell" colspan="6" class="no-label">{{ $tr('table.empty') }}</td></tr>
    @endforelse
    </tbody>
  </table>
</div>

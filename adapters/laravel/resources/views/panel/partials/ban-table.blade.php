{{--
  Tabel ban. $rows: iterable baris waffle_bans. $actions: tampilkan tombol Cabut (hanya ban aktif).
  Di bawah 760px tiap baris menjadi kartu (role ARIA menjaga semantik tabel).
--}}
@php
  $sourceLabels = ['auto' => $tr('bans.source.auto'), 'manual' => $tr('bans.source.manual')];
  $pt = \Waffle\Laravel\Support\PanelTime::class;
@endphp
<div class="table-wrap">
  <table class="tbl stack ident" role="table" @isset($tid) id="{{ $tid }}" @endisset>
    <caption class="sr-only">{{ $actions ? $tr('bans.caption_active') : $tr('bans.caption_history') }}</caption>
    <thead role="rowgroup">
      <tr role="row">
        <th scope="col" role="columnheader">{{ $tr('bans.col.ip') }}</th>
        <th scope="col" role="columnheader">{{ $tr('bans.col.reason') }}</th>
        <th scope="col" role="columnheader">{{ $tr('bans.col.source') }}</th>
        <th scope="col" role="columnheader" class="num">{{ $tr('bans.col.offense') }}</th>
        <th scope="col" role="columnheader">{{ $tr('bans.col.start') }}</th>
        <th scope="col" role="columnheader">{{ $tr('bans.col.end') }}</th>
        @if ($actions)<th scope="col" role="columnheader"><span class="sr-only">{{ $tr('bans.col.actions') }}</span></th>@endif
      </tr>
    </thead>
    <tbody role="rowgroup">
    @forelse ($rows as $b)
      @php
        $start = $pt::db($b->created_at);
        $end = $pt::db($b->expires_at);
      @endphp
      <tr role="row">
        <td role="cell" data-label="{{ $tr('bans.col.ip') }}"><a class="mono" href="{{ route('waffle.events', ['ip' => $b->ip]) }}">{{ $b->ip }}</a><button type="button" class="copy" data-copy="{{ $b->ip }}" title="{{ $tr('copy') }}">@include('waffle::panel.partials.icon', ['n' => 'copy'])<span class="sr-only">{{ $tr('copy_x', ['x' => $b->ip]) }}</span></button></td>
        <td role="cell" data-label="{{ $tr('bans.col.reason') }}">{{ \Waffle\Laravel\Support\PanelLang::reason($b->reason, $panelLocale) }}</td>
        <td role="cell" data-label="{{ $tr('bans.col.source') }}"><span class="pill plain">{{ $sourceLabels[$b->source] ?? $b->source }}</span></td>
        <td role="cell" class="num" data-label="{{ $tr('bans.col.offense') }}">{{ $b->offense }}</td>
        <td role="cell" class="muted" data-label="{{ $tr('bans.col.start') }}"><time datetime="{{ $start->toIso8601String() }}">{{ $start->translatedFormat($tr('fmt.day_time')) }}</time></td>
        <td role="cell" class="muted" data-label="{{ $tr('bans.col.end') }}">
          @if ($b->lifted_at)
            {{ $tr('bans.lifted', ['t' => $pt::db($b->lifted_at)->translatedFormat($tr('fmt.day_time'))]) }}
          @elseif ($end)
            <time datetime="{{ $end->toIso8601String() }}">{{ $end->translatedFormat($tr('fmt.day_time')) }}</time>
            @if ($actions)<span class="sub">{{ $end->diffForHumans() }}</span>@endif
          @else
            <span class="pill ban">{{ $tr('permanent') }}</span>
          @endif
        </td>
        @if ($actions)
          <td role="cell" class="no-label">
            <form method="post" action="{{ route('waffle.unban') }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($tr('bans.lift_confirm', ['ip' => $b->ip])) }})">
              @csrf
              <input type="hidden" name="ip" value="{{ $b->ip }}">
              <button class="btn small">@include('waffle::panel.partials.icon', ['n' => 'undo']){{ $tr('bans.lift') }}<span class="sr-only">{{ $tr('bans.lift_sr', ['ip' => $b->ip]) }}</span></button>
            </form>
          </td>
        @endif
      </tr>
    @empty
      <tr role="row" class="tbl-empty"><td role="cell" colspan="{{ $actions ? 7 : 6 }}" class="no-label">{{ $actions ? $tr('bans.empty_active') : $tr('bans.empty_history') }}</td></tr>
    @endforelse
    </tbody>
  </table>
</div>

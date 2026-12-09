{{--
  Tabel ban. $rows: iterable baris waffle_bans. $actions: tampilkan tombol Cabut (hanya ban aktif).
  Di bawah 760px tiap baris menjadi kartu (role ARIA menjaga semantik tabel).
--}}
@php
  $sourceLabels = ['auto' => 'otomatis', 'manual' => 'manual'];
  $tz = config('app.timezone');
@endphp
<div class="table-wrap">
  <table class="tbl stack ident" role="table" @isset($tid) id="{{ $tid }}" @endisset>
    <caption class="sr-only">{{ $actions ? 'Ban yang sedang aktif' : 'Riwayat ban' }}</caption>
    <thead role="rowgroup">
      <tr role="row">
        <th scope="col" role="columnheader">IP / jaringan</th>
        <th scope="col" role="columnheader">Alasan</th>
        <th scope="col" role="columnheader">Sumber</th>
        <th scope="col" role="columnheader" class="num">Pelanggaran ke</th>
        <th scope="col" role="columnheader">Mulai</th>
        <th scope="col" role="columnheader">Berakhir</th>
        @if ($actions)<th scope="col" role="columnheader"><span class="sr-only">Aksi</span></th>@endif
      </tr>
    </thead>
    <tbody role="rowgroup">
    @forelse ($rows as $b)
      @php
        $start = \Illuminate\Support\Carbon::parse($b->created_at)->timezone($tz);
        $end = $b->expires_at ? \Illuminate\Support\Carbon::parse($b->expires_at)->timezone($tz) : null;
      @endphp
      <tr role="row">
        <td role="cell" data-label="IP / jaringan"><a class="mono" href="{{ route('waffle.events', ['ip' => $b->ip]) }}">{{ $b->ip }}</a><button type="button" class="copy" data-copy="{{ $b->ip }}" title="Salin">@include('waffle::panel.partials.icon', ['n' => 'copy'])<span class="sr-only">Salin {{ $b->ip }}</span></button></td>
        <td role="cell" data-label="Alasan">{{ $b->reason }}</td>
        <td role="cell" data-label="Sumber"><span class="pill plain">{{ $sourceLabels[$b->source] ?? $b->source }}</span></td>
        <td role="cell" class="num" data-label="Pelanggaran ke">{{ $b->offense }}</td>
        <td role="cell" class="muted" data-label="Mulai"><time datetime="{{ $start->toIso8601String() }}">{{ $start->translatedFormat('d M H:i') }}</time></td>
        <td role="cell" class="muted" data-label="Berakhir">
          @if ($b->lifted_at)
            dicabut {{ \Illuminate\Support\Carbon::parse($b->lifted_at)->timezone($tz)->translatedFormat('d M H:i') }}
          @elseif ($end)
            <time datetime="{{ $end->toIso8601String() }}">{{ $end->translatedFormat('d M H:i') }}</time>
            @if ($actions)<span class="sub">{{ $end->diffForHumans() }}</span>@endif
          @else
            <span class="pill ban">permanen</span>
          @endif
        </td>
        @if ($actions)
          <td role="cell" class="no-label">
            <form method="post" action="{{ route('waffle.unban') }}" onsubmit="return confirm('Cabut ban untuk {{ $b->ip }}?')">
              @csrf
              <input type="hidden" name="ip" value="{{ $b->ip }}">
              <button class="btn small">@include('waffle::panel.partials.icon', ['n' => 'undo'])Cabut<span class="sr-only"> ban {{ $b->ip }}</span></button>
            </form>
          </td>
        @endif
      </tr>
    @empty
      <tr role="row" class="tbl-empty"><td role="cell" colspan="{{ $actions ? 7 : 6 }}" class="no-label">{{ $actions ? 'Tidak ada ban aktif.' : 'Belum ada riwayat ban.' }}</td></tr>
    @endforelse
    </tbody>
  </table>
</div>

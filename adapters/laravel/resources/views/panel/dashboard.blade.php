@extends('waffle::panel.layout')
@section('title', 'Ringkasan')
@section('content')
@php
  $tz = config('app.timezone');
  $hourLabel = fn ($ts) => \Illuminate\Support\Carbon::createFromTimestamp($ts, $tz)->format('H:00');
  $totalRequests = array_sum(array_column($hourly, 'requests'));
  $totalFlagged = array_sum(array_column($hourly, 'flagged'));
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

  // Ringkasan keputusan "aman pindah ke enforce?" dari data yang sudah ada.
  $pct = $totals['requests'] > 0 ? $wouldBlock / $totals['requests'] * 100 : 0;
  $pctText = $pct > 0 && $pct < 0.1 ? '< 0.1' : number_format($pct, $pct < 10 ? 1 : 0);
  $meterW = $wouldBlock > 0 ? max(1.5, min(100, $pct)) : 0;
  $topClass = $classes->first();
  $topIp = $ips->first();
  $examples = collect($recent)->filter(fn ($e) => in_array($e->would, ['block', 'ban'], true))->take(3);
@endphp

<div class="page-head">
  <h1>Ringkasan 24 jam</h1>
  <span class="pill {{ $mode }}">mode {{ $mode }}</span>
  <span class="chip">@include('waffle::panel.partials.icon', ['n' => 'clock'])24 jam terakhir</span>
  <span class="muted small">paket aturan {{ $version }}</span>
  <p class="sub">Pantau apakah Waffle hanya mencatat atau sudah memblokir. Semua angka adalah 24 jam terakhir.</p>
</div>

@if ($mode === 'shadow')
  <section class="hero shadow" aria-labelledby="hero-title">
    <div class="hero-main">
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'eye'])Mode shadow · hanya mencatat</p>
      <h2 id="hero-title">Mode shadow: belum ada yang diblokir.</h2>
      <p>Waffle mencatat request yang mencurigakan. Kolom “jika enforce” menunjukkan apa yang akan terjadi bila Anda beralih ke mode enforce.</p>
      <div class="actions">
        <a class="btn primary" href="{{ route('waffle.events', ['would' => 'block']) }}">Lihat yang akan diblokir @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a>
        <a class="btn" href="{{ route('waffle.settings') }}">Buka pengaturan</a>
      </div>
    </div>
    <div class="hero-stat">
      <p class="hs-label">@include('waffle::panel.partials.icon', ['n' => 'radar'])Akan diblokir / di-ban bila enforce</p>
      <p class="hs-value"><a href="{{ route('waffle.events', ['would' => 'block']) }}">{{ number_format($wouldBlock) }}</a></p>
      <div class="meter" role="img" aria-label="{{ $pctText }}% dari request akan diblokir"><span style="width:{{ $meterW }}%"></span></div>
      <p class="hs-foot">
        @if ($totals['requests'] > 0)
          {{ $pctText }}% dari {{ number_format($totals['requests']) }} request. Prediksi bila mode enforce diaktifkan sekarang.
        @else
          Prediksi bila mode enforce diaktifkan sekarang. Belum ada trafik untuk dinilai.
        @endif
      </p>
    </div>
    <div class="hero-check">
      <h3>Sebelum pindah ke enforce, periksa tiga hal</h3>
      <ul class="checks">
        <li class="{{ $wouldBlock > 0 ? 'attn' : 'ok' }}">
          @include('waffle::panel.partials.icon', ['n' => $wouldBlock > 0 ? 'alert' : 'check-circle'])
          <div>
            <b>Dampak ke trafik</b>
            <span>
              @if ($totals['requests'] === 0)
                Belum ada trafik tercatat. Tunggu sampai ada request sebelum menilai.
              @elseif ($wouldBlock === 0)
                Tidak ada request yang akan diblokir dalam 24 jam. Tetap pantau beberapa hari.
              @else
                {{ number_format($wouldBlock) }} request ({{ $pctText }}%) akan ditolak. Pastikan semuanya memang serangan.
              @endif
            </span>
          </div>
        </li>
        <li class="{{ $topClass ? 'attn' : 'idle' }}">
          @include('waffle::panel.partials.icon', ['n' => $topClass ? 'flag' : 'check-circle'])
          <div>
            <b>Kelas dominan</b>
            <span>
              @if ($topClass)
                <a class="mono" href="{{ route('waffle.events', ['class' => $topClass->class]) }}">{{ $topClass->class }}</a> — {{ number_format($topClass->n) }} event. Periksa apakah ini pola yang wajar untuk aplikasi Anda.
              @else
                Belum ada temuan, jadi belum ada pola untuk ditinjau.
              @endif
            </span>
          </div>
        </li>
        <li class="{{ $topIp ? 'attn' : 'idle' }}">
          @include('waffle::panel.partials.icon', ['n' => $topIp ? 'radar' : 'check-circle'])
          <div>
            <b>Sumber teratas</b>
            <span>
              @if ($topIp)
                <a class="mono" href="{{ route('waffle.events', ['ip' => $topIp->ip]) }}">{{ $topIp->ip }}</a> — {{ number_format($topIp->n) }} event{{ $activeIps->has($topIp->ip) ? ', sudah di-ban' : '' }}. Satu IP yang dominan biasanya satu pemindai, bukan pengguna sah.
              @else
                Belum ada IP yang memicu temuan.
              @endif
            </span>
          </div>
        </li>
      </ul>
      @if ($examples->isNotEmpty())
        <p class="examples-title">Contoh event yang akan diblokir</p>
        <ul class="examples">
          @foreach ($examples as $ex)
            <li><a href="{{ route('waffle.event', $ex->id) }}"><span class="pill would plain">#{{ $ex->id }}</span><span class="mono">{{ $ex->method }} {{ \Illuminate\Support\Str::limit($ex->path, 48) }}</span>@if ($ex->class)<span class="muted">· {{ $ex->class }}</span>@endif</a></li>
          @endforeach
        </ul>
      @endif
    </div>
  </section>
@elseif ($mode === 'off')
  <section class="hero off" aria-labelledby="hero-title">
    <div class="hero-main">
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'power'])Nonaktif</p>
      <h2 id="hero-title">Waffle sedang nonaktif.</h2>
      <p>Tidak ada request yang diperiksa dan tidak ada event yang dicatat. Aktifkan minimal mode shadow untuk mulai mencatat.</p>
      <div class="actions"><a class="btn primary" href="{{ route('waffle.settings') }}">Aktifkan @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a></div>
    </div>
    <div class="hero-stat">
      <p class="hs-label">Request diperiksa</p>
      <p class="hs-value">{{ number_format($totals['requests']) }}</p>
      <p class="hs-foot">Hanya sisa angka dari sebelum Waffle dinonaktifkan.</p>
    </div>
  </section>
@else
  <section class="hero enforce" aria-labelledby="hero-title">
    <div class="hero-main">
      <p class="eyebrow">@include('waffle::panel.partials.icon', ['n' => 'shield-check'])Mode enforce · melindungi</p>
      <h2 id="hero-title">Mode enforce aktif.</h2>
      <p>Request yang melewati ambang blokir akan ditolak, dan IP berulang dapat di-ban otomatis. Tinjau event yang diblokir untuk memastikan tidak ada pengguna sah yang tertahan.</p>
      <div class="actions">
        <a class="btn primary" href="{{ route('waffle.events', ['action' => 'block']) }}">Lihat yang diblokir @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a>
        <a class="btn" href="{{ route('waffle.settings') }}">Tinjau pengaturan</a>
      </div>
    </div>
    <div class="hero-stat">
      <p class="hs-label">@include('waffle::panel.partials.icon', ['n' => 'shield'])Diblokir dalam 24 jam</p>
      <p class="hs-value"><a href="{{ route('waffle.events', ['action' => 'block']) }}">{{ number_format($totals['blocked']) }}</a></p>
      <p class="hs-foot">dari {{ number_format($totals['requests']) }} request · {{ number_format($totals['bans']) }} ban IP aktif. Sudah ditolak oleh firewall.</p>
    </div>
  </section>
@endif

<div class="stats">
  <div class="card stat t-req">
    <div class="label">@include('waffle::panel.partials.icon', ['n' => 'activity'])Request diperiksa</div>
    <div class="row"><div class="value">{{ number_format($totals['requests']) }}</div>@include('waffle::panel.partials.spark', ['values' => array_column($hourly, 'requests')])</div>
    <div class="foot">Seluruh request dalam 24 jam terakhir.</div>
  </div>
  <div class="card stat t-flag">
    <div class="label">@include('waffle::panel.partials.icon', ['n' => 'flag'])Ditandai</div>
    <div class="row"><div class="value"><a href="{{ route('waffle.events', ['action' => 'flag']) }}">{{ number_format($totals['flagged']) }}</a></div>@include('waffle::panel.partials.spark', ['values' => array_column($hourly, 'flagged')])</div>
    <div class="foot">Cocok dengan aturan. Belum tentu serangan — perlu ditinjau.</div>
  </div>
  <div class="card stat t-block">
    <div class="label">@include('waffle::panel.partials.icon', ['n' => 'shield'])Diblokir</div>
    <div class="row"><div class="value"><a href="{{ route('waffle.events', ['action' => 'block']) }}">{{ number_format($totals['blocked']) }}</a></div>@include('waffle::panel.partials.spark', ['values' => array_column($hourly, 'blocked')])</div>
    <div class="foot">{{ $mode === 'enforce' ? 'Sudah ditolak oleh firewall.' : 'Hanya terjadi pada mode enforce.' }}</div>
  </div>
  @if ($mode !== 'shadow' && $wouldBlock > 0)
    <div class="card stat would t-would">
      <div class="label">@include('waffle::panel.partials.icon', ['n' => 'radar'])Akan diblokir / di-ban</div>
      <div class="row"><div class="value"><a href="{{ route('waffle.events', ['would' => 'block']) }}">{{ number_format($wouldBlock) }}</a></div></div>
      <div class="foot">Prediksi yang dicatat saat mode shadow, masih dalam 24 jam terakhir.</div>
    </div>
  @endif
  <div class="card stat t-ban">
    <div class="label">@include('waffle::panel.partials.icon', ['n' => 'ban'])Ban IP aktif</div>
    <div class="row"><div class="value"><a href="{{ route('waffle.bans') }}">{{ number_format($totals['bans']) }}</a></div></div>
    <div class="foot">IP atau jaringan yang sedang diblokir.</div>
  </div>
</div>

<details class="disclosure">
  <summary>@include('waffle::panel.partials.icon', ['n' => 'info'])Cara membaca panel ini @include('waffle::panel.partials.icon', ['n' => 'chevron-down', 'iclass' => 'chev'])</summary>
  <div class="disc-body">
    <div class="grid cols-2">
      <div>
        <p class="small"><b>Ditandai</b> berarti ada parameter request yang cocok dengan salah satu aturan. Ini sinyal untuk diperiksa, bukan bukti serangan berhasil.</p>
        <p class="small"><b>Diblokir</b> hanya terjadi di mode enforce. Di mode shadow, angka ini tetap 0; gunakan kolom “akan diblokir” untuk melihat dampaknya.</p>
        <p class="small" style="margin:0"><b>Ban</b> memblokir seluruh request dari satu IP atau jaringan, biasanya karena reputasinya menumpuk.</p>
      </div>
      <div>
        <p class="small"><b>Kelas</b> adalah jenis tanda tangan yang cocok. Yang paling sering:</p>
        <ul class="gloss">
          <li><code>sqli</code> injeksi SQL</li>
          <li><code>xss</code> skrip lintas situs</li>
          <li><code>cmdi</code> injeksi perintah sistem</li>
          <li><code>traversal</code> akses berkas di luar folder</li>
          <li><code>ssrf</code> server diminta mengakses alamat lain</li>
          <li><code>crlf</code> penyisipan baris pada header</li>
        </ul>
      </div>
    </div>
  </div>
</details>

<div class="grid cols-21 mb">
  <div class="card">
    <div class="card-header"><h2>Aktivitas per jam</h2><span class="aside">24 jam terakhir</span></div>
    <div class="legend">
      <span><i style="background:var(--series-1)"></i>Request</span>
      <span><i style="background:var(--series-2)"></i>Ditandai</span>
      <span><i style="background:var(--series-7)"></i>Diblokir</span>
    </div>
    <div class="chart-title"><span>Request per jam</span><span class="num">{{ number_format($totalRequests) }} total</span></div>
    @if ($totalRequests === 0)
      <div class="empty compact"><strong>Belum ada trafik tercatat.</strong><p>Pastikan mode bukan “off” dan aplikasi menerima request.</p></div>
    @else
      @include('waffle::panel.partials.columns', ['rows' => $reqRows, 'title' => 'Request per jam, 24 jam terakhir', 'h' => 104, 'labels' => false])
    @endif
    <div class="chart-title"><span>Temuan per jam</span><span class="num">{{ number_format($totalFlagged) }} ditandai · {{ number_format($totals['blocked']) }} diblokir</span></div>
    @if ($totalFlagged === 0 && $totals['blocked'] === 0)
      <div class="empty compact"><strong>Belum ada temuan.</strong><p>Ini normal bila trafik masih sedikit atau aturan belum cocok.</p></div>
    @else
      @include('waffle::panel.partials.columns', ['rows' => $detRows, 'title' => 'Temuan per jam: ditandai dan diblokir', 'h' => 88])
    @endif
    <details class="inline">
      <summary>Tabel data per jam @include('waffle::panel.partials.icon', ['n' => 'chevron-down', 'iclass' => 'chev'])</summary>
      <div class="table-wrap">
        <table class="tbl">
          <caption class="sr-only">Jumlah request, temuan, dan blokir per jam selama 24 jam terakhir</caption>
          <thead><tr><th scope="col">Jam</th><th scope="col" class="num">Request</th><th scope="col" class="num">Ditandai</th><th scope="col" class="num">Diblokir</th></tr></thead>
          <tbody>
          @foreach (array_reverse($hourly) as $h)
            <tr><td>{{ $hourLabel($h['hour']) }}</td><td class="num">{{ number_format($h['requests']) }}</td><td class="num">{{ number_format($h['flagged']) }}</td><td class="num">{{ number_format($h['blocked']) }}</td></tr>
          @endforeach
          </tbody>
        </table>
      </div>
    </details>
  </div>

  <div class="grid">
    <div class="card">
      <div class="card-header"><h2>Kelas serangan</h2><span class="aside">8 teratas</span></div>
      @forelse ($classes as $c)
        <div class="hbar">
          <a class="mono" href="{{ route('waffle.events', ['class' => $c->class]) }}">{{ $c->class }}</a>
          <div class="track" aria-hidden="true"><div class="fill" style="width:{{ round($c->n / $maxClass * 100, 1) }}%"></div></div>
          <span class="count">{{ number_format($c->n) }}</span>
        </div>
      @empty
        <div class="empty compact">
          <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => 'shield-check'])</span>
          <strong>Belum ada temuan dalam 24 jam.</strong>
          <p>Kelas serangan akan muncul di sini setelah ada request yang cocok dengan aturan.</p>
        </div>
      @endforelse
    </div>

    <div class="card flush">
      <div class="card-header"><h2>IP teratas</h2><span class="aside">paling sering ditandai</span></div>
      <div class="table-wrap">
        <table class="tbl stack ident" role="table">
          <caption class="sr-only">IP yang paling sering memicu temuan dalam 24 jam terakhir</caption>
          <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">IP</th><th scope="col" role="columnheader" class="num">Event</th><th scope="col" role="columnheader" class="num">Skor maks</th></tr></thead>
          <tbody role="rowgroup">
          @forelse ($ips as $row)
            <tr role="row">
              <td role="cell" data-label="IP"><a class="mono" href="{{ route('waffle.events', ['ip' => $row->ip]) }}">{{ $row->ip }}</a> @if ($activeIps->has($row->ip))<span class="pill ban">di-ban</span>@endif<span class="sub when">terakhir {{ \Illuminate\Support\Carbon::parse($row->last)->diffForHumans() }}</span></td>
              <td role="cell" class="num" data-label="Event">{{ number_format($row->n) }}</td>
              <td role="cell" class="num" data-label="Skor maks"><span class="score">{{ $row->top }}</span></td>
            </tr>
          @empty
            <tr role="row" class="tbl-empty"><td role="cell" colspan="3" class="no-label">Belum ada IP yang memicu temuan.</td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="card flush mb">
  <div class="card-header">
    <h2>Event terbaru</h2>
    <span class="aside"><a href="{{ route('waffle.events') }}">lihat semua →</a></span>
  </div>
  @include('waffle::panel.partials.event-table', ['events' => $recent])
</div>
@endsection

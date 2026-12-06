@extends('waffle::panel.layout')
@section('title', 'Event #'.$event->id)
@section('content')
@php
  $created = \Illuminate\Support\Carbon::parse($event->created_at)->timezone(config('app.timezone'));
  $actionLabels = ['flag' => 'dicatat', 'block' => 'diblokir', 'ban' => 'di-ban', 'error' => 'galat mesin', 'oversize' => 'nilai terlalu besar'];
  $wouldLabels = ['block' => 'diblokir', 'ban' => 'di-ban'];
  $wouldVerbs = ['block' => 'memblokir', 'ban' => 'mem-ban'];
  $isBlocked = in_array($event->action, ['block', 'ban'], true);

  // Temuan paling berat (skor tertinggi) untuk blok "Tinjau cepat".
  $sorted = $findings;
  usort($sorted, fn ($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
  $top = $sorted[0] ?? null;
  $topValue = $top['value'] ?? '';
  $topTruncated = $top && (($top['bytes'] ?? 0) > strlen($topValue));
@endphp

<div class="breadcrumb">
  <a href="{{ route('waffle.events') }}">Event</a>
  <span aria-hidden="true">/</span>
  <span>#{{ $event->id }}</span>
</div>

<div class="page-head">
  <h1>Event #{{ $event->id }}</h1>
  <span class="pill {{ $event->action }}">{{ $actionLabels[$event->action] ?? $event->action }}</span>
  @if ($event->would)<span class="pill would">pada enforce: {{ $wouldLabels[$event->would] ?? $event->would }}</span>@endif
  <span class="chip">@include('waffle::panel.partials.icon', ['n' => 'clock'])<time datetime="{{ $created->toIso8601String() }}">{{ $created->format('d M Y H:i:s') }}</time></span>
  <p class="sub">Detail satu request yang memicu aturan Waffle. Periksa parameter dan nilainya sebelum memutuskan ban atau pengecualian.</p>
</div>

<div class="banner {{ $isBlocked ? 'danger' : ($event->would ? 'warn' : 'info') }}">
  @include('waffle::panel.partials.icon', ['n' => $isBlocked ? 'shield' : ($event->would ? 'eye' : 'info')])
  <div class="grow">
    @if ($isBlocked)
      <strong>Request ini sudah diblokir.</strong>
      Waffle menolak request dan mencatatnya. Jika ini pengguna sah, cabut ban atau tambahkan pengecualian.
    @elseif ($event->would)
      <strong>Request ini tetap diteruskan.</strong>
      Mode shadow hanya mencatat. Bila mode enforce diaktifkan, Waffle akan {{ $wouldVerbs[$event->would] ?? 'menindak' }} request ini.
    @else
      <strong>Request ini dicatat, tidak diblokir.</strong>
      Skornya belum melewati ambang blokir. Tinjau apakah ini temuan yang wajar atau perlu pengecualian.
    @endif
  </div>
  <div class="actions">
    <a class="btn small" href="{{ route('waffle.events', ['ip' => $event->ip]) }}">Semua event IP ini</a>
    @if ($event->class)<a class="btn small" href="{{ route('waffle.events', ['class' => $event->class]) }}">Kelas {{ $event->class }}</a>@endif
  </div>
</div>

<div class="detail-grid">
  <section class="card a-quick" aria-labelledby="quick-h">
    <div class="card-header"><h2 id="quick-h">Tinjau cepat</h2><span class="aside">temuan paling berat</span></div>
    @if ($top)
      <div class="chips">
        <div class="fact"><span>Kelas</span><b class="mono">{{ $top['class'] ?? ($event->class ?? '—') }}</b></div>
        <div class="fact"><span>Skor</span><b>{{ $top['score'] ?? $event->score }}</b></div>
        <div class="fact"><span>Lokasi</span><b>{{ $top['location'] ?? '—' }}</b></div>
        <div class="fact"><span>Parameter</span><b class="mono">{{ $top['param'] ?? '—' }}</b></div>
      </div>
      <figure class="payload">
        <figcaption>Nilai yang cocok{{ $topTruncated ? ' (dipotong, '.number_format($top['bytes']).' byte asli)' : '' }}</figcaption>
        <pre><code>{{ $topValue !== '' ? $topValue : '—' }}</code></pre>
      </figure>
      @if (! empty($top['rules']))
        <p class="hint" style="margin-top:10px">Aturan yang cocok: <span class="mono">{{ implode(', ', $top['rules']) }}</span></p>
      @endif
      @if (count($findings) > 1)
        <p class="small muted" style="margin:10px 0 0">+ {{ count($findings) - 1 }} temuan lain pada request ini. <a href="#temuan">Lihat semua temuan</a></p>
      @endif
    @else
      <div class="empty compact">
        <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => 'info'])</span>
        <strong>Tidak ada rincian parameter.</strong>
        <p>Event ini mungkin berasal dari batas ukuran atau galat mesin.</p>
      </div>
    @endif
  </section>

  <section class="card a-detail" aria-labelledby="req-h">
    <div class="card-header"><h2 id="req-h">Detail request</h2><span class="aside"><time datetime="{{ $created->toIso8601String() }}">{{ $created->format('d M Y H:i:s') }}</time></span></div>
    <dl class="kv">
      <dt>Request</dt><dd class="mono"><span class="method">{{ $event->method }}</span>{{ $event->path }}</dd>
      <dt>User-Agent</dt><dd class="mono">{{ $event->user_agent ?: '—' }}</dd>
      <dt>Kelas / skor</dt><dd>{{ $event->class ?? '—' }} / {{ $event->score }}</dd>
      <dt>Mode saat itu</dt><dd>{{ $event->mode }}</dd>
      <dt>Reputasi saat event</dt><dd>{{ number_format((float) $event->reputation, 1) }} poin</dd>
    </dl>
  </section>

  <section class="card flush a-find" id="temuan" aria-labelledby="find-h">
    <div class="card-header"><h2 id="find-h">Temuan</h2><span class="aside">{{ count($findings) }} parameter</span></div>
    @if (count($findings) === 0)
      <div class="empty"><strong>Tidak ada rincian parameter.</strong><p>Event ini mungkin berasal dari batas ukuran atau galat mesin.</p></div>
    @else
      <div class="table-wrap">
        <table class="tbl stack" role="table">
          <caption class="sr-only">Parameter yang memicu aturan pada event ini</caption>
          <thead role="rowgroup">
            <tr role="row"><th scope="col" role="columnheader">Lokasi</th><th scope="col" role="columnheader">Parameter</th><th scope="col" role="columnheader">Kelas</th><th scope="col" role="columnheader" class="num">Skor</th><th scope="col" role="columnheader">Aturan</th><th scope="col" role="columnheader">Nilai (potongan)</th></tr>
          </thead>
          <tbody role="rowgroup">
          @foreach ($findings as $f)
            <tr role="row">
              <td role="cell" data-label="Lokasi">{{ $f['location'] ?? '—' }}</td>
              <td role="cell" class="mono" data-label="Parameter">{{ $f['param'] ?? '—' }}</td>
              <td role="cell" class="mono" data-label="Kelas">{{ $f['class'] ?? '—' }}</td>
              <td role="cell" class="num" data-label="Skor"><span class="score">{{ $f['score'] ?? 0 }}</span></td>
              <td role="cell" class="mono" data-label="Aturan">{{ implode(', ', $f['rules'] ?? []) }}</td>
              <td role="cell" class="mono" data-label="Nilai">{{ $f['value'] ?? '' }}@if (($f['bytes'] ?? 0) > strlen($f['value'] ?? ''))<span class="muted"> … ({{ number_format($f['bytes']) }} byte)</span>@endif</td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>

  <aside class="a-side" aria-label="Keputusan untuk IP ini">
    <div class="card" style="margin-bottom:20px">
      <div class="card-header"><h2>IP</h2><span class="mono">{{ $event->ip }}</span></div>
      <p class="small muted" style="margin-top:0">
        Sumber: <b>{{ $event->ip_source ?? 'remote_addr' }}</b>@if ($event->remote_ip && $event->remote_ip !== $event->ip), lewat proxy <span class="mono">{{ $event->remote_ip }}</span>@endif.
      </p>
      @if ($event->ip_source === 'spoofed')
        <div class="banner warn inset">
          @include('waffle::panel.partials.icon', ['n' => 'alert'])
          <div class="grow">Klien mengirim header penerusan (X-Forwarded-For dan sejenisnya) tanpa proxy tepercaya. Header itu diabaikan, jadi IP di atas adalah koneksi langsung.</div>
        </div>
      @endif
      @if ($subject !== $event->ip)
        <p class="small">Reputasi dan ban berlaku untuk jaringan <span class="mono">{{ $subject }}</span>.</p>
      @endif
      <p class="small">Reputasi saat ini: <b>{{ number_format($reputation, 1) }}</b> poin.</p>
      @if ($ban)
        <p><span class="pill ban">di-ban</span> {{ $ban['expires_at'] ? 'sampai '.\Illuminate\Support\Carbon::createFromTimestamp($ban['expires_at'], config('app.timezone'))->format('d M H:i') : 'permanen' }}</p>
        <form method="post" action="{{ route('waffle.unban') }}" onsubmit="return confirm('Cabut ban untuk IP ini?')">
          @csrf
          <input type="hidden" name="ip" value="{{ $event->ip }}">
          <button class="btn">@include('waffle::panel.partials.icon', ['n' => 'undo'])Cabut ban</button>
        </form>
      @else
        <form method="post" action="{{ route('waffle.ban') }}" onsubmit="return confirm('Ban IP ini? Semua request dari IP ini akan diblokir sampai batas waktu yang dipilih.')">
          @csrf
          <input type="hidden" name="ip" value="{{ $event->ip }}">
          <input type="hidden" name="reason" value="manual dari event #{{ $event->id }}">
          <div class="field" style="margin-bottom:12px">
            <label for="ban-minutes">Lama ban</label>
            <select id="ban-minutes" name="minutes">
              <option value="60">1 jam</option>
              <option value="1440">1 hari</option>
              <option value="10080">7 hari</option>
              <option value="">permanen</option>
            </select>
          </div>
          <button class="btn danger">@include('waffle::panel.partials.icon', ['n' => 'ban'])Ban IP ini</button>
        </form>
      @endif
      <p class="hint" style="margin-top:12px">Ban memblokir semua request dari IP atau jaringan tersebut, bukan hanya path ini.</p>
    </div>

    <div class="card">
      <div class="card-header"><h2>Salah tandai?</h2></div>
      <p class="small muted">Bila request ini sah, jangan ban. Kecualikan path-nya atau naikkan ambang blokir di pengaturan.</p>
      <div class="actions">
        <a class="btn small" href="{{ route('waffle.settings') }}#f-except__paths">Kecualikan path</a>
        <a class="btn small" href="{{ route('waffle.settings') }}#f-block_threshold">Ubah ambang</a>
      </div>
    </div>
  </aside>
</div>

<p style="margin-top:20px"><a class="btn" href="{{ route('waffle.events') }}">@include('waffle::panel.partials.icon', ['n' => 'arrow-left'])Kembali ke daftar event</a></p>
@endsection

@extends('waffle::panel.layout')
@section('title', 'Ban IP')
@section('content')
@php
  $oldMinutes = (string) old('minutes', '60'); // bawaan 1 jam: ban permanen harus dipilih sengaja
@endphp

<div class="page-head">
  <h1>Ban IP</h1>
  <span class="pill {{ $active->count() > 0 ? 'ban' : 'plain' }}">{{ $active->count() }} ban aktif</span>
</div>

<div class="bans-grid">
  <section class="card a-form" aria-labelledby="manual-h">
    <div class="card-header"><h2 id="manual-h">@include('waffle::panel.partials.icon', ['n' => 'ban'])Ban manual</h2></div>
    <form method="post" action="{{ route('waffle.ban') }}" onsubmit="return confirm('Ban alamat ini? Semua request dari IP/jaringan tersebut akan diblokir.')">
      @csrf
      <div class="ban-form">
        <div class="field">
          <label for="ban-ip">IP atau CIDR</label>
          <input id="ban-ip" name="ip" value="{{ old('ip') }}" placeholder="203.0.113.7 atau 198.51.100.0/24" required autocomplete="off" aria-describedby="ban-ip-help"@if ($errors->has('ip')) aria-invalid="true"@endif>
        </div>
        <div class="field">
          <label for="ban-minutes">Lama ban</label>
          <select id="ban-minutes" name="minutes">
            @if ($oldMinutes !== '' && ! in_array($oldMinutes, ['60', '1440', '10080'], true))
              <option value="{{ $oldMinutes }}" selected>{{ $oldMinutes }} menit</option>
            @endif
            <option value="60" @selected($oldMinutes === '60')>1 jam</option>
            <option value="1440" @selected($oldMinutes === '1440')>1 hari</option>
            <option value="10080" @selected($oldMinutes === '10080')>7 hari</option>
            <option value="" @selected($oldMinutes === '')>permanen</option>
          </select>
        </div>
        <div class="field">
          <label for="ban-reason">Alasan <span class="muted">(opsional)</span></label>
          <input id="ban-reason" name="reason" value="{{ old('reason') }}" placeholder="mis. percobaan login berulang" maxlength="200" autocomplete="off">
        </div>
        <div class="actions"><button class="btn danger">@include('waffle::panel.partials.icon', ['n' => 'ban'])Ban</button></div>
      </div>
      <p class="hint" id="ban-ip-help" style="margin-top:10px">IPv4/IPv6, jaringan /64, atau CIDR.</p>
      @foreach ($errors->all() as $err)<p class="err" role="alert" style="margin-top:8px">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err }}</p>@endforeach
    </form>
  </section>

  <section class="card flush a-active" aria-labelledby="active-h">
    <div class="card-header">
      <h2 id="active-h">Ban aktif</h2>
      @if ($active->count() > 5)
        <label class="sr-only" for="ban-filter">Saring ban aktif</label>
        <input id="ban-filter" class="tfilter" data-tfilter="tbl-active" placeholder="Saring IP atau alasan" autocomplete="off" style="margin-left:auto">
      @else
        <span class="aside">{{ $active->count() }} alamat</span>
      @endif
    </div>
    @if ($active->isEmpty())
      <div class="empty">
        <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => 'shield-check'])</span>
        <strong>Tidak ada ban aktif.</strong>
        <p>Tidak ada IP yang sedang diblokir saat ini.</p>
      </div>
    @else
      @include('waffle::panel.partials.ban-table', ['rows' => $active, 'actions' => true, 'tid' => 'tbl-active'])
    @endif
  </section>

  <section class="card flush a-hist" aria-labelledby="hist-h">
    <div class="card-header">
      <h2 id="hist-h">Riwayat</h2>
      <span class="aside">50 terakhir</span>
    </div>
    @if ($history->isEmpty())
      <div class="empty"><strong>Belum ada riwayat.</strong><p>Ban yang dicabut atau kedaluwarsa akan muncul di sini.</p></div>
    @else
      @include('waffle::panel.partials.ban-table', ['rows' => $history, 'actions' => false])
    @endif
  </section>
</div>

<details class="disclosure" style="margin-top:20px">
  <summary>@include('waffle::panel.partials.icon', ['n' => 'info'])Cara kerja ban otomatis @include('waffle::panel.partials.icon', ['n' => 'chevron-down', 'iclass' => 'chev'])</summary>
  <div class="disc-body">
    <div class="grid cols-2">
      <div>
        <p class="small">Temuan menambah poin reputasi yang meluruh seiring waktu. Melewati ambang = ban, makin lama untuk pelanggar berulang:</p>
        <ol class="steps-row" aria-label="Eskalasi durasi ban">
          <li><b>10 menit</b><span>pelanggaran 1</span></li>
          <li><b>1 jam</b><span>pelanggaran 2</span></li>
          <li><b>1 hari</b><span>pelanggaran 3</span></li>
          <li><b>7 hari</b><span>berikutnya</span></li>
        </ol>
      </div>
      <p class="small" style="margin:0">Ban manual berlaku segera. Mulai dari durasi pendek; permanen hanya untuk sumber yang jelas berbahaya.</p>
    </div>
  </div>
</details>
@endsection

@extends('waffle::panel.layout')
@section('title', 'Ban IP')
@section('content')
@php
  $oldMinutes = (string) old('minutes', '60'); // bawaan 1 jam: ban permanen harus dipilih sengaja
@endphp

<div class="page-head">
  <h1>Ban IP</h1>
  <span class="pill {{ $active->count() > 0 ? 'ban' : 'plain' }}">{{ $active->count() }} ban aktif</span>
  <p class="sub">Ban memblokir seluruh request dari satu IP atau jaringan. Ban otomatis berasal dari reputasi; ban manual berguna saat Anda sudah yakin dari detail event.</p>
</div>

<div class="bans-grid">
  <section class="card a-form" aria-labelledby="manual-h">
    <div class="card-header"><h2 id="manual-h">Ban manual</h2><span class="aside">berlaku segera</span></div>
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
      <p class="hint" id="ban-ip-help" style="margin-top:10px">Satu alamat IPv4/IPv6, jaringan IPv6 /64, atau rentang CIDR. Alasan tercatat di riwayat supaya Anda ingat kenapa.</p>
      @foreach ($errors->all() as $err)<p class="err" role="alert" style="margin-top:8px">@include('waffle::panel.partials.icon', ['n' => 'alert']){{ $err }}</p>@endforeach
    </form>
  </section>

  <section class="card flush a-active" aria-labelledby="active-h">
    <div class="card-header">
      <h2 id="active-h">Ban aktif</h2>
      <span class="aside">{{ $active->count() }} alamat</span>
    </div>
    @if ($active->isEmpty())
      <div class="empty">
        <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => 'shield-check'])</span>
        <strong>Tidak ada ban aktif.</strong>
        <p>Tidak ada IP yang sedang diblokir saat ini.</p>
      </div>
    @else
      @include('waffle::panel.partials.ban-table', ['rows' => $active, 'actions' => true])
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
        <p class="small">Setiap temuan menambah poin reputasi. Poin meluruh setengah setiap 10 menit (bawaan). Jika poin melewati ambang, IP di-ban dengan durasi bertingkat untuk pelanggar berulang:</p>
        <ol class="steps-row" aria-label="Eskalasi durasi ban">
          <li><b>10 menit</b><span>pelanggaran 1</span></li>
          <li><b>1 jam</b><span>pelanggaran 2</span></li>
          <li><b>1 hari</b><span>pelanggaran 3</span></li>
          <li><b>7 hari</b><span>berikutnya</span></li>
        </ol>
      </div>
      <p class="small" style="margin:0">Ban manual di sini tidak menunggu reputasi. Gunakan durasi pendek lebih dulu; ban permanen hanya untuk sumber yang berulang dan jelas berbahaya.</p>
    </div>
  </div>
</details>
@endsection

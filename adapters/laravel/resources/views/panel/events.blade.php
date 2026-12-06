@extends('waffle::panel.layout')
@section('title', 'Event')
@section('content')
@php
  $hasFilters = (bool) array_filter($filters);
  $actionLabels = ['flag' => 'Dicatat', 'block' => 'Diblokir', 'ban' => 'Di-ban', 'error' => 'Galat mesin', 'oversize' => 'Nilai terlalu besar'];
  $wouldLabels = ['block' => 'Akan diblokir', 'ban' => 'Akan di-ban'];
  $filterNames = ['ip' => 'IP', 'class' => 'Kelas', 'action' => 'Tindakan', 'would' => 'Jika enforce'];
  $active = array_filter($filters);
  // Pintasan satu-klik untuk triase. Aktif bila hanya itu satu-satunya filter.
  $presets = [
      ['Semua', [], 'list'],
      ['Akan diblokir', ['would' => 'block'], 'radar'],
      ['Diblokir', ['action' => 'block'], 'shield'],
      ['Dicatat', ['action' => 'flag'], 'flag'],
  ];
  $isPreset = fn ($q) => $active == $q;
@endphp

<div class="page-head">
  <h1>Event</h1>
  <span class="chip">@include('waffle::panel.partials.icon', ['n' => 'list'])50 per halaman</span>
  <span class="chip">@include('waffle::panel.partials.icon', ['n' => 'clock'])terbaru lebih dulu</span>
  <p class="sub">Setiap baris adalah request yang memicu minimal satu aturan. Gunakan filter untuk mempersempit, lalu buka detail untuk melihat parameter dan nilainya.</p>
</div>

<nav class="seg" aria-label="Pintasan filter">
  @foreach ($presets as [$label, $query, $icon])
    <a href="{{ route('waffle.events', $query) }}" @if ($isPreset($query)) aria-current="true" @endif>{{ $label }}</a>
  @endforeach
</nav>

<div class="card mb">
  <form method="get" action="{{ route('waffle.events') }}">
    <div class="filter-grid">
      <div class="field span-all">
        <label for="filter-ip">IP</label>
        <input id="filter-ip" name="ip" value="{{ $filters['ip'] ?? '' }}" placeholder="mis. 203.0.113.7" inputmode="text" autocomplete="off">
      </div>
      <div class="field">
        <label for="filter-class">Kelas</label>
        <select id="filter-class" name="class">
          <option value="">Semua kelas</option>
          @foreach ($classes as $class)
            <option value="{{ $class }}" @selected(($filters['class'] ?? '') === $class)>{{ $class }}</option>
          @endforeach
          @if (($filters['class'] ?? '') !== '' && ! $classes->contains($filters['class']))
            <option value="{{ $filters['class'] }}" selected>{{ $filters['class'] }}</option>
          @endif
        </select>
      </div>
      <div class="field">
        <label for="filter-action">Tindakan</label>
        <select id="filter-action" name="action">
          <option value="">Semua tindakan</option>
          @foreach ($actionLabels as $value => $label)
            <option value="{{ $value }}" @selected(($filters['action'] ?? '') === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="field">
        <label for="filter-would">Jika enforce</label>
        <select id="filter-would" name="would" aria-describedby="would-hint">
          <option value="">Semua</option>
          @foreach ($wouldLabels as $value => $label)
            <option value="{{ $value }}" @selected(($filters['would'] ?? '') === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="actions span-all">
        <button class="btn primary" type="submit">@include('waffle::panel.partials.icon', ['n' => 'search'])Terapkan</button>
        @if ($hasFilters)<a class="btn" href="{{ route('waffle.events') }}">Hapus filter</a>@endif
      </div>
    </div>
    <p class="hint" id="would-hint" style="margin-top:12px">“Jika enforce” hanya terisi pada mode shadow: ini prediksi apa yang akan diblokir bila mode diubah.</p>
  </form>
  @if ($hasFilters)
    <div class="active-filters">
      <span>Filter aktif:</span>
      @foreach ($active as $name => $value)
        <span class="fchip">{{ $filterNames[$name] ?? $name }}: {{ $name === 'action' ? ($actionLabels[$value] ?? $value) : ($name === 'would' ? ($wouldLabels[$value] ?? $value) : $value) }}
          <a href="{{ request()->fullUrlWithoutQuery([$name, 'page']) }}" aria-label="Hapus filter {{ $filterNames[$name] ?? $name }}">@include('waffle::panel.partials.icon', ['n' => 'x'])</a>
        </span>
      @endforeach
    </div>
  @endif
</div>

@if ($events->isEmpty())
  <div class="card empty">
    <span class="empty-ic">@include('waffle::panel.partials.icon', ['n' => $hasFilters ? 'search' : 'inbox'])</span>
    <strong>Tidak ada event yang cocok.</strong>
    @if ($hasFilters)
      <p>Coba longgarkan filter atau tampilkan semua event.</p>
      <div class="actions"><a class="btn" href="{{ route('waffle.events') }}">Tampilkan semua event</a></div>
    @else
      <p>Belum ada request yang memicu aturan. Pastikan mode bukan “off” dan sudah ada trafik.</p>
      <div class="actions"><a class="btn" href="{{ route('waffle.settings') }}">Buka pengaturan</a></div>
    @endif
  </div>
@else
  <div class="card flush">
    <div class="card-header">
      <h2>Daftar event</h2>
      <span class="aside">
        Menampilkan {{ number_format($events->firstItem() ?? 0) }}–{{ number_format($events->lastItem() ?? 0) }}
        dari {{ number_format($events->total()) }} event
      </span>
    </div>
    @include('waffle::panel.partials.event-table', ['events' => $events])
    <nav class="pager" aria-label="Halaman event">
      @if ($events->previousPageUrl())
        <a class="btn" href="{{ $events->previousPageUrl() }}" rel="prev">@include('waffle::panel.partials.icon', ['n' => 'arrow-left'])Sebelumnya</a>
      @else
        <span class="btn" aria-disabled="true">@include('waffle::panel.partials.icon', ['n' => 'arrow-left'])Sebelumnya</span>
      @endif
      <span class="muted small">Halaman {{ $events->currentPage() }} dari {{ $events->lastPage() }}</span>
      @if ($events->nextPageUrl())
        <a class="btn" href="{{ $events->nextPageUrl() }}" rel="next">Berikutnya @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</a>
      @else
        <span class="btn" aria-disabled="true">Berikutnya @include('waffle::panel.partials.icon', ['n' => 'arrow-right'])</span>
      @endif
    </nav>
  </div>
@endif
@endsection

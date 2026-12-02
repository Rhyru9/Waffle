@extends('wafer::panel.layout')
@section('title', 'Event')
@section('content')
<h1>Event</h1>
<div class="card">
  <form class="inline" method="get">
    <input name="ip" placeholder="IP" value="{{ $filters['ip'] ?? '' }}">
    <input name="class" placeholder="kelas (sqli, xss, ...)" value="{{ $filters['class'] ?? '' }}">
    <select name="action">
      <option value="">semua aksi</option>
      @foreach (['flag', 'block', 'ban'] as $a)<option value="{{ $a }}" @selected(($filters['action'] ?? '') === $a)>{{ $a }}</option>@endforeach
    </select>
    <button class="btn">Filter</button>
    @if (array_filter($filters))<a href="{{ route('wafer.events') }}">reset</a>@endif
  </form>
</div>
<div class="card">
  @include('wafer::panel.partials.event-table', ['events' => $events])
  <div class="pager">
    @if ($events->previousPageUrl())<a class="btn" href="{{ $events->previousPageUrl() }}">← Sebelumnya</a>@endif
    <span class="muted" style="align-self:center">Halaman {{ $events->currentPage() }} dari {{ $events->lastPage() }} · {{ number_format($events->total()) }} event</span>
    @if ($events->nextPageUrl())<a class="btn" href="{{ $events->nextPageUrl() }}">Berikutnya →</a>@endif
  </div>
</div>
@endsection

@extends('wafer::panel.layout')
@section('title', 'Ban IP')
@section('content')
<h1>Ban IP</h1>
<div class="card">
  <h2>Ban manual</h2>
  <form class="inline" method="post" action="{{ route('wafer.ban') }}">@csrf
    <input name="ip" placeholder="203.0.113.7 atau 198.51.100.0/24" value="{{ old('ip') }}" required size="28">
    <input name="minutes" type="number" min="1" placeholder="menit (kosong = permanen)" value="{{ old('minutes') }}">
    <input name="reason" placeholder="alasan" value="{{ old('reason') }}" size="30">
    <button class="btn danger">Ban</button>
  </form>
  @foreach ($errors->all() as $err)<div class="err">{{ $err }}</div>@endforeach
</div>
<div class="card">
  <h2>Aktif ({{ $active->count() }})</h2>
  @include('wafer::panel.partials.ban-table', ['rows' => $active, 'actions' => true])
</div>
<div class="card">
  <h2>Riwayat</h2>
  @include('wafer::panel.partials.ban-table', ['rows' => $history, 'actions' => false])
</div>
@endsection

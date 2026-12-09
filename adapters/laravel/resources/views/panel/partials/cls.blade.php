{{-- Tag kelas serangan berwarna. $c = nama kelas; $link = tautan ke event terfilter (bawaan true); $clsColor = variabel warna pengganti (opsional). Penjelasan singkat di title. --}}
@php
  $classHelp = trans('waffle::panel.class_help', [], $panelLocale ?? null);
  $classHelp = is_array($classHelp) ? $classHelp : [];
  $link = $link ?? true;
@endphp
@php $style = isset($clsColor) ? 'style="--cc: var('.e($clsColor).')"' : ''; @endphp
@if ($c)
  @if ($link)<a class="cls" data-c="{{ $c }}" {!! $style !!} href="{{ route('waffle.events', ['class' => $c]) }}" title="{{ $classHelp[$c] ?? $c }}">{{ $c }}</a>@else<span class="cls" data-c="{{ $c }}" {!! $style !!} title="{{ $classHelp[$c] ?? $c }}">{{ $c }}</span>@endif
@else<span class="muted">—</span>@endif

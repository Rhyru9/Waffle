{{-- Tag kelas serangan berwarna. $c = nama kelas; $link = tautan ke event terfilter (bawaan true). Penjelasan singkat di title. --}}
@php
  $classHelp = [
      'sqli' => 'injeksi SQL', 'xss' => 'skrip lintas situs', 'cmdi' => 'injeksi perintah sistem', 'traversal' => 'akses berkas di luar folder',
      'recon' => 'pemindaian berkas/endpoint', 'ssrf' => 'server diminta mengakses alamat lain', 'crlf' => 'penyisipan baris header',
      'xxe' => 'entitas XML eksternal', 'ssti' => 'injeksi template', 'codei' => 'injeksi kode', 'ldapi' => 'injeksi LDAP', 'nosqli' => 'injeksi NoSQL',
      'redirect' => 'pengalihan terbuka', 'upload' => 'unggahan berbahaya', 'jndi' => 'lookup JNDI (Log4Shell)', 'deser' => 'deserialisasi',
      'xpathi' => 'injeksi XPath', 'csvi' => 'injeksi formula CSV', 'protopol' => 'prototype pollution', 'graphql' => 'penyalahgunaan GraphQL',
      'fuzz' => 'masukan fuzzing', 'scanner' => 'alat pemindai',
  ];
  $link = $link ?? true;
@endphp
@if ($c)
  @if ($link)<a class="cls" data-c="{{ $c }}" href="{{ route('waffle.events', ['class' => $c]) }}" title="{{ $classHelp[$c] ?? $c }}">{{ $c }}</a>@else<span class="cls" data-c="{{ $c }}" title="{{ $classHelp[$c] ?? $c }}">{{ $c }}</span>@endif
@else<span class="muted">—</span>@endif

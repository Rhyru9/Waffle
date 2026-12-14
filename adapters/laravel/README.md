<sub>[Waffle](../../README.md) › Panduan Laravel</sub>

# Waffle untuk Laravel

**Bahasa Indonesia** · [English](README.en.md) · [中文](README.zh.md) · [Русский](README.ru.md)

**Di halaman ini:** [Pasang](#pasang) · [Peluncuran](#alur-yang-disarankan) · [Panel](#panel) · [Keputusan](#cara-memutuskan) · [Konfigurasi](#konfigurasi) · [IP klien](#ip-asli-klien-origin-ip) · [Redis](#redis) · [Ban](#ban) · [Perintah](#perintah) · [Catatan](#catatan-perilaku)

Web Application Firewall di dalam aplikasi Laravel: memeriksa setiap parameter request (query, form, JSON, cookie,
header terpilih, segmen path) dengan 381 aturan (21 kelas), memblokir serangan, mem-ban IP secara bertingkat, dan
menyediakan panel analytics di `/waf`.

Tidak butuh Python, Node, atau layanan luar. Laravel 11, 12, 13; PHP 8.2+ 64-bit dengan `mbstring`.

## Pasang

```sh
composer require rhyru9/waffle
php artisan migrate
php artisan waffle:cache        # verifikasi + kompilasi aturan; jalankan juga di setiap deploy
```

Kunci versi dengan `composer require rhyru9/waffle:^0.6`.

<!-- sementara: hapus setelah flag malware dicabut -->
> [!NOTE]
> Bila Composer menolak instalasi karena tanda dari pemindai malware, lihat [SECURITY.md](../../SECURITY.md#flagged-by-malware-scanners).

Package discovery mendaftarkan service provider dan memasang firewall ke semua request. Mode awal adalah **shadow**:
semua dicatat, tidak ada yang diblokir.

## Alur yang disarankan

1. Biarkan shadow 1–2 minggu. Buka `/waf`, periksa event. Kolom "→ block/ban" menunjukkan apa yang terjadi bila enforce.
2. Event yang salah tandai: kecualikan path (`except.paths`) atau naikkan `block_threshold`.
3. Pindah ke enforce dari panel (Pengaturan) atau `WAFFLE_MODE=enforce`.

## Panel

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="../../docs/screenshots/dashboard-id-dark.webp">
  <img src="../../docs/screenshots/dashboard-id.webp" alt="Dasbor Waffle" width="100%">
</picture>

`/waf` (ubah lewat `panel.path`). Bawaan hanya terbuka di environment `local`. Untuk produksi, pilih salah satu:

**Basic auth dari `.env`** (tanpa tabel user):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Buat hash dengan `php artisan waffle:hash-password`, lalu `php artisan config:cache`. Panduan lengkap, checklist
produksi, dan troubleshooting ada di **[AUTH.md](AUTH.md)** ([English](AUTH.en.md) · [中文](AUTH.zh.md) ·
[Русский](AUTH.ru.md)).

**Gate Laravel** (bila aplikasi punya user/role):

```php
// app/Providers/AppServiceProvider.php, method boot()
Gate::define('viewWaffle', fn ($user) => $user->is_admin);
```

Keduanya bisa dipakai bersama: Basic auth harus lolos, lalu Gate host juga harus mengizinkan.

Isi: ringkasan 24 jam (request, ditandai, diblokir, ban aktif, grafik per jam, kelas serangan, IP teratas), daftar
event dengan filter, detail temuan per parameter, ban/cabut ban manual, dan pengaturan (mode, ambang, reputasi,
kebijakan kegagalan, pengecualian). Pengaturan di panel menimpa `config/waffle.php`.

<table>
<tr>
<td width="50%" valign="top">
<img src="../../docs/screenshots/events-id.webp" alt="Event"><br>
<sub><b>Event</b> · saring menurut status, kelas, dan waktu</sub>
</td>
<td width="50%" valign="top">
<img src="../../docs/screenshots/event-id.webp" alt="Detail event"><br>
<sub><b>Detail event</b> · nilai yang cocok, aturan, dan IP klien</sub>
</td>
</tr>
<tr>
<td width="50%" valign="top">
<img src="../../docs/screenshots/bans-id.webp" alt="Ban IP"><br>
<sub><b>Ban IP</b> · ban otomatis dan manual</sub>
</td>
<td width="50%" valign="top">
<img src="../../docs/screenshots/settings-id.webp" alt="Pengaturan"><br>
<sub><b>Pengaturan</b> · mode, ambang, dan pengecualian tanpa deploy</sub>
</td>
</tr>
</table>

Zona waktu panel mengikuti `WAFFLE_TIMEZONE`, lalu `APP_TIMEZONE`, lalu `app.timezone`. Skeleton Laravel terbaru
menulis `'timezone' => 'UTC'` di `config/app.php`, sehingga `APP_TIMEZONE` diabaikan aplikasi; panel tetap
memakainya. Data tetap disimpan dalam `app.timezone`. Zona yang dipakai tampil di footer panel.

Panel tersedia dalam bahasa Indonesia, Inggris, Mandarin, dan Rusia. Pilih bahasa di footer panel; pilihan disimpan di
cookie dan berlaku untuk browser itu. Tanpa pilihan, bahasa mengikuti `WAFFLE_PANEL_LOCALE` (bawaan `auto`: bahasa
browser, lalu `app.locale`, lalu Inggris).

### Halaman blokir

Pengunjung yang diblokir melihat halaman dengan kode insiden, waktu, IP, dan status HTTP; alasan dan kelas serangan
tidak pernah dikirim. Ada tiga jenis: diblokir (403), IP di-ban (403), dan rate limit (429, dengan hitung mundur dari
`Retry-After`). Klien JSON tetap menerima `{message, incident}`; selama `response.message` tidak diubah, `message`
memakai bahasa yang sama dengan halaman (Accept-Language atau `response.locale`).

<p align="center">
<img src="../../docs/screenshots/blocked-id.webp" alt="Yang dilihat pengunjung yang diblokir: ID insiden, bukan aturan yang cocok." width="560"><br>
<sub>Yang dilihat pengunjung yang diblokir: ID insiden, bukan aturan yang cocok.</sub>
</p>

Halaman tersedia dalam bahasa Indonesia, Inggris, Mandarin, dan Rusia. Bahasanya dipilih dari `Accept-Language`
pengunjung, lalu `app.locale`, lalu Inggris. Untuk mengunci satu bahasa, set `WAFFLE_BLOCK_LOCALE=id|en|zh|ru`. Teks
dapat diubah lewat `php artisan vendor:publish --tag=waffle-lang`, lalu sunting `lang/vendor/waffle/{locale}/blocked.php`
(halaman blokir) atau `panel.php` (panel).

## Cara memutuskan

| Langkah | Shadow | Enforce |
|---|---|---|
| IP sedang di-ban | dicatat | 403, tidak ditulis ke event (banjir tidak membanjiri DB) |
| Skor parameter ≥ `detect_threshold` (3) | dicatat | dicatat |
| Skor ≥ `block_threshold` (4) | dicatat, "→ block" | 403 + nomor insiden |
| Reputasi IP ≥ `reputation.ban_threshold` (15) | dicatat, "→ ban" | ban 10 menit → 1 jam → 1 hari → 7 hari |
| Mesin gagal pada nilai jahat | dicatat | 403 (fail-closed, `on_error`) |
| Redis/cache tidak bisa dipakai | deteksi dan ban dari database tetap berjalan; rate limit, reputasi dan statistik berhenti sementara (dilaporkan sekali) | sama |
| Nilai > 128 KB atau di luar anggaran | dipindai per potongan, dicatat `oversize` | sesuai `limits.oversize_action` (bawaan 403) |
| Upload file yang bisa dijalankan server | dicatat `upload`, "→ block" | 403, berapa pun `block_threshold` |
| Parameter redirect ke host lain | dicatat `redirect`, "→ block" | 403 (`redirect.action`: `block` bawaan, `flag`, `off`) |

Reputasi = jumlah skor temuan, meluruh setengah setiap 10 menit (`reputation.half_life`). Satu temuan kecil tidak
berarti apa-apa; serangan beruntun cepat menumpuk. Respons 403 tidak menyebut aturan yang cocok, hanya nomor insiden.

## Konfigurasi

```sh
php artisan vendor:publish --tag=waffle-config
```

Yang paling sering diubah: `mode`, `block_threshold`, `client_ip.trusted_proxies`, `except.paths`, `except.params`
(bawaan: `password`, `_token`, ...), `except.ips` (CIDR dan preset didukung; bawaan kosong), `inspect.headers`.
Preset untuk field bersintaks (editor kode, markdown, log, filter LDAP, DSN) ada di
[`docs/EXCEPT-PARAMS.md`](../../docs/EXCEPT-PARAMS.md). Model reputasi, ambang ban, dan cara
kalibrasi ada di [`docs/REPUTATION.md`](../../docs/REPUTATION.md).

Upload diperiksa terpisah dari skor (`upload`): ekstensi yang bisa dijalankan (`shell.php`, juga `shell.php.jpg`,
`shell.asp;.jpg`, `shell.php::$DATA`, `shell.php.`), `.htaccess`/`.user.ini`/`web.config`, file berisi kode PHP, gambar
berisi kode PHP atau stub Phar, isi arsip zip, juga bila didahului data lain (zip slip, symlink, file yang bisa dijalankan; arsip di atas
`upload.archive_max_entries` entri, bawaan 20.000, diblokir utuh; `upload.inspect_archives`),
file yang dikirim sebagai `data:` URI atau base64, field nama file dari uploader bertahap (`resumableFilename`,
`qqfilename`, ...), dan bila request membawa file: field `name`, `path`, `key`, `ext`, ... yang dipakai untuk menamainya.
Atur daftar lewat `upload.block_extensions`, batasi ke daftar putih lewat `upload.allow_extensions`, kecualikan route
lewat `upload.except_paths`, atau matikan dengan `WAFFLE_UPLOAD_GUARD=false`. Validasi tipe file di aplikasi tetap wajib.

Parameter redirect (`next`, `redirect_to`, `return_url`, `continue`, ...) yang menunjuk ke host lain diperiksa
terpisah: URL dibaca seperti peramban membacanya (`//evil`, `/\evil`, `/%09/evil`, `https://app@evil`, `http:evil`).
Host request dan host `APP_URL` selalu diizinkan; host lain lewat `redirect.allowed_hosts` (`*.example.com` =
subdomain). `url`, `callback`, dan `redirect_uri` (OAuth) sengaja tidak diperiksa; ubah daftarnya lewat
`redirect.params`. Pilih `WAFFLE_REDIRECT_GUARD=flag` untuk hanya mencatat, atau `off`.

## IP asli klien (origin IP)

Waffle menentukan IP sendiri, tidak bergantung pada `TrustProxies` Laravel. Header penerusan hanya dibaca bila koneksi
langsung (`REMOTE_ADDR`) berasal dari `client_ip.trusted_proxies`:

| Penempatan | `WAFFLE_TRUSTED_PROXIES` |
|---|---|
| PHP-FPM langsung, tanpa proxy | kosong |
| nginx/Caddy di mesin yang sama (bawaan) | `127.0.0.1,::1` |
| Docker, Kubernetes, load balancer privat | `private` |
| Di belakang Cloudflare | `cloudflare` (tambah `,private` bila ada proxy lokal di belakangnya) |

- Urutan header: `CF-Connecting-IP`, `True-Client-IP`, `X-Forwarded-For`, `Forwarded` (RFC 7239).
- `CF-Connecting-IP` dan `True-Client-IP` hanya dipercaya bila hop yang menyerahkannya adalah proxy tepercaya publik
  (mis. preset `cloudflare`). Di belakang nginx lokal saja, header itu diabaikan: nginx meneruskan nilai kiriman klien.
- `X-Real-IP` tidak dibaca secara bawaan: nginx dengan `proxy_pass` tanpa `proxy_set_header` meneruskan nilai kiriman
  klien, dan IP palsu dari `except.ips` melewati firewall. Kirim `X-Forwarded-For`; tambahkan `x-real-ip` ke
  `client_ip.headers` hanya bila proxy menimpanya.
- `X-Forwarded-For` dibaca dari kanan: entri paling kanan yang bukan proxy tepercaya adalah klien. Entri di kiri
  ditulis klien sendiri dan diabaikan. Entri rusak menghentikan pembacaan (tidak menebak ke kiri).
- Header penerusan dari klien yang tidak tepercaya diabaikan dan event-nya ditandai `spoof` di panel. Penyerang tidak
  bisa memilih IP orang lain untuk di-ban, dan tidak bisa lolos dari ban dengan IP palsu per request.
- `php artisan waffle:doctor` memeriksa event 7 hari terakhir: event dari proxy tepercaya tanpa `X-Forwarded-For`, atau
  yang IP-nya diambil dari `Forwarded`, berarti proxy tidak menulis `X-Forwarded-For` dan IP klien bisa dipalsukan.
  Entri `trusted_proxies` yang bukan IP, CIDR, atau preset juga dilaporkan.
- IPv6 dinormalisasi (`::ffff:1.2.3.4` menjadi `1.2.3.4`, port dan zona dibuang). Reputasi dan ban IPv6 berlaku untuk
  seluruh jaringan `/64` (`client_ip.ipv6_prefix`), karena satu pelanggan memegang satu /64.

Event menyimpan IP asli, IP koneksi langsung (proxy), dan header sumbernya.

## Redis

```sh
composer require predis/predis      # atau ekstensi phpredis
```

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=predis
WAFFLE_STORE=redis                   # bawaan "auto": redis bila CACHE_STORE=redis
```

Dengan Redis, reputasi dihitung oleh satu skrip Lua di dalam Redis (baca, luruhkan, tambah, tulis dalam satu langkah
atomik) memakai jam Redis, jadi beberapa server aplikasi di belakang load balancer berbagi reputasi, ban, rate limit,
dan statistik yang sama. Karena penambahan terjadi di dalam satu skrip, request paralel dari satu subjek tidak saling
menimpa, dan setiap kunci mendapat TTL di langkah yang sama sehingga tidak ada state yang tertinggal. Driver `cache`
(database/file/memcached) juga atomik: reputasi disimpan sebagai jumlah berbobot yang cukup ditambah dengan `increment()`
cache (di store file dibungkus lock), jadi request paralel tidak saling menimpa. Bedanya, peluruhan memakai jam tiap
server aplikasi, dan cache database di SQLite hanya punya satu penulis: untuk banyak request paralel pakai Redis, atau
set `'transaction_mode' => 'IMMEDIATE'` (PHP >= 8.4) pada koneksi SQLite.

| Kunci Redis | Isi | TTL |
|---|---|---|
| `waffle:rep:{subjek}` | hash `p` (poin), `t` (waktu) | 10 × half-life |
| `waffle:ban:{subjek}` | status ban (JSON) atau `0` = tidak di-ban | sampai ban berakhir (maks. 1 hari) / 60 s |
| `waffle:ban-ranges` | daftar ban CIDR aktif | 60 s |
| `waffle:rate:{subjek}:{jendela}` | penghitung rate limit | panjang jendela |
| `waffle:stats:{YmdH}:{counter}` | penghitung per jam | 8 hari |

## Ban

- Otomatis dari reputasi: 10 menit → 1 jam → 1 hari → 7 hari untuk pelanggar berulang (`reputation.ban_durations`).
- Manual: IP tunggal, jaringan IPv6, atau rentang CIDR (`waffle:ban 198.51.100.0/24`, atau dari panel).
- Rate limit (`WAFFLE_RATE_LIMIT=true`, bawaan 300 request/60 detik per subjek): melewati batas memberi 429 dengan
  `Retry-After` dan poin reputasi per request, sehingga pembanjir berkelanjutan akhirnya di-ban. Hanya request pertama
  yang melewati batas yang ditulis ke event.

Untuk memasang hanya di route tertentu: `WAFFLE_GLOBAL=false`, lalu pakai middleware `waffle`.

## Perintah

| Perintah | Fungsi |
|---|---|
| `waffle:cache` / `waffle:cache --clear` | kompilasi aturan ke `bootstrap/cache/waffle-pack.php`, atau `storage/framework` bila folder itu read-only (±160 ms → beberapa ms per request); gagal bila keduanya tidak bisa ditulis |
| `waffle:status` | mode, ambang, ban aktif, driver state, proxy tepercaya, rate limit |
| `waffle:ban {ip/cidr} --minutes= --reason=` | ban manual (kosong = permanen) |
| `waffle:unban {ip/cidr}` | cabut ban + nolkan reputasi (IPv6: seluruh /64) |
| `waffle:prune --days=` | hapus event lama; dijadwalkan harian otomatis lewat `schedule:run` (matikan: `WAFFLE_AUTO_PRUNE=false`) |
| `waffle:hash-password` | buat hash untuk `WAFFLE_PASSWORD_HASH` (panel auth) |
| `waffle:doctor` | cetak PHP/PCRE/bitness/JIT dan uji kompilasi semua aturan |

## Penyimpanan

- `waffle_events`: hanya request yang memicu temuan (potongan nilai ≤ 512 byte, bukan nilai penuh).
- `waffle_bans`, `waffle_settings`.
- State cepat (reputasi, status ban, rate limit, penghitung): Redis atau cache Laravel, lihat bagian Redis.

## Catatan perilaku

- **Body multipart.** Aturan injeksi hanya membaca nama file; penjaga upload memeriksa isi untuk kode yang bisa
  dijalankan dan arsip (`upload` di [Konfigurasi](#konfigurasi)). Body biner (`application/octet-stream`, `image/*`,
  ...) tidak diperiksa; body teks (XML, `text/plain`, JSON dengan Content-Type apa pun) diperiksa sebagai `_raw`.
- **Pengecualian.** `except.params` hanya melewati nilai skalar dengan nama yang persis sama, termasuk huruf besar/kecil:
  `password[$ne]=1` dan `PASSWORD=...` tetap diperiksa. `except.cookies`
  hanya melewati cookie yang isinya terenkripsi Laravel; cookie lain dengan nama yang cocok tetap diperiksa.
- **Field sensitif.** Nilai parameter yang namanya mirip kata sandi, token, atau data kartu (`new_password`,
  `user[pass]`, `api_key`, `otp`, `cvv`, ...) tetap diperiksa, tetapi disimpan di event sebagai `[redacted]`.
- **Penghitung request.** Dengan cache `database` atau `file`, penghitung request di dasbor dicuplik (satu dari sepuluh
  request menulis) dan jumlahnya perkiraan; jumlah yang ditandai dan diblokir tetap tepat. Redis menghitung setiap request.
- **Rate limit.** Rate limit bawaan dihitung per IP; batas per akun atau per endpoint menjadi tugas aplikasi.

Akurasi terukur dan batas ukuran: [docs/COVERAGE.md](../../docs/COVERAGE.md).

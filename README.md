# Waffle

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/logo-light.png">
    <img src="assets/logo.png" alt="Waffle" width="360">
  </picture>
</p>

**WAF parameter-level untuk PHP dan JavaScript.** Waffle memeriksa setiap parameter request — query, form, JSON,
cookie, header terpilih, dan segmen path — lalu memberi kelas serangan, skor, dan famili aturan. 251 aturan dalam
21 kelas, dijalankan oleh dua mesin (PHP dan JS) yang diuji memberi keputusan identik.

[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2-777BB4.svg)](#instalasi)
[![Node](https://img.shields.io/badge/Node-%E2%89%A520-339933.svg)](#mesin-php-dan-javascript)
[![Versi](https://img.shields.io/badge/version-0.2.0-blue.svg)](pack.json)
[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle.svg)](https://packagist.org/packages/rhyru9/waffle)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)

[Instalasi](#instalasi) · [Mulai cepat](#mulai-cepat-laravel) · [Integrasi Laravel](#integrasi-laravel) ·
[Panel](#panel) · [Dokumentasi](#dokumentasi) · [Keamanan](SECURITY.md)

**Bahasa Indonesia** · [English](README.en.md) · [中文](README.zh.md) · [Русский](README.ru.md)

---

## Apa ini

Waffle adalah lapisan deteksi dan pemblokiran **di dalam aplikasi**, bukan appliance jaringan. Ia cocok dipasang di
Laravel (middleware, reputasi IP, ban bertingkat, panel `/waf`) atau dipanggil langsung sebagai library dari PHP dan
Node. Aturan dan mesinnya tidak butuh layanan luar, Python, atau CDN.

Yang dijamin:

- **Dua mesin, satu jawaban.** Mesin PHP dan JS menerjemahkan dialek regex Python `re` saat memuat, dan diuji pada
  ribuan kasus yang sama. Jawaban yang berubah terlihat sebagai selisih yang harus direkam ulang dengan sengaja.
- **Aturan terkunci hash.** `pack.json` menyimpan sha256 setiap berkas kelas; `integrity.json` mengunci berkas
  runtime yang ikut dist, dan `integrity.test.json` mengunci korpus uji di repo. Checkout yang mengubah akhir baris
  (CRLF) ditolak, bukan dibaca setengah benar.
- **Fail-closed.** Galat mesin pada nilai jahat tidak pernah dianggap "tidak cocok"; adapter Laravel memblokirnya.

> Waffle **bukan pengganti** validasi input, query terparameter, autentikasi, atau kontrol akses. Ia menangkap tanda
> tangan injeksi; parameter tampering tanpa tanda injeksi tidak terdeteksi (lihat [Batas yang diketahui](#batas-yang-diketahui)).

| Bagian | Isi |
|---|---|
| `pack.json`, `classes/`, `integrity.json` | aturan + kunci hash runtime |
| `integrity.test.json`, `fixtures/` | kunci korpus uji (repo/CI; tidak ikut dist Composer) |
| `engines/php`, `engines/js` | mesin inspeksi |
| `adapters/laravel` | firewall Laravel: middleware, reputasi IP, ban, panel, perintah artisan |
| `fixtures/`, `schema/` | kontrak aturan (vektor, regresi, skema) |
| `tools/` | alat pengembang (integritas, rekam regresi, pemeriksa dialek) |

<details>
<summary><b>Cakupan aturan — 251 aturan / 21 kelas</b></summary>

| Kelas | Aturan | Yang dideteksi |
|---|---:|---|
| `sqli` | 68 | SQL injection (union, stacked, komentar, literal hex, `ORDER BY`) |
| `cmdi` | 37 | Command injection (shell, Windows `cmd`, PHP exec, substitusi) |
| `traversal` | 20 | Path traversal, LFI/RFI, berkas sensitif, null byte, encoding eksotis |
| `codei` | 18 | Code injection (PHP, Node, Python, Ruby, Java, SSI) |
| `xss` | 15 | Cross-site scripting (tag, event handler, skema `javascript:`, DOM sink) |
| `recon` | 15 | Recon: `.git`, `.env`, dotfile, backup, manifest dependensi, panel admin |
| `deser` | 13 | Deserialisasi tidak aman (Java, PHP, pickle, .NET, YAML, gadget) |
| `xpathi` | 9 | XPath injection (fungsi, axis, union, node test) |
| `ssti` | 8 | Server-side template injection (Jinja, Freemarker, Velocity, ERB) |
| `nosqli` | 8 | NoSQL injection (operator MongoDB, `$where`, Redis) |
| `xxe` | 6 | XML external entity (`DOCTYPE`, entity, XInclude, XSLT) |
| `ssrf` | 5 | SSRF (loopback, IP privat, metadata cloud, skema) |
| `ldapi` | 5 | LDAP injection (filter, wildcard, break-out) |
| `crlf` | 5 | CRLF / header injection, injeksi header email |
| `jndi` | 4 | JNDI injection (Log4Shell, lookup bersarang) |
| `upload` | 3 | Indikator upload berbahaya (ekstensi ganda, null byte) |
| `fuzz` | 3 | Format string, overflow, null byte |
| `redirect` | 3 | Open redirect (`//host`, userinfo, skema) |
| `graphql` | 2 | GraphQL introspection dan operasi mencurigakan |
| `protopol` | 2 | Prototype pollution (`__proto__`, `constructor.prototype`) |
| `csvi` | 2 | CSV injection (formula, DDE) |

</details>

## Mulai cepat (Laravel)

Prasyarat: PHP 8.2+ dengan `mbstring`, Laravel 11/12/13, Composer.

```sh
# dari root aplikasi Laravel
composer require rhyru9/waffle

php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache    # verifikasi hash + kompilasi aturan
```

Tambahkan ke `.env`:

```dotenv
WAFFLE_MODE=shadow
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1
```

Jalankan aplikasi dan buka `/waf`. Mode awal **shadow**: semua dicatat, tidak ada yang diblokir. Setelah data cukup,
pindah ke **enforce** dari panel (Pengaturan) atau `WAFFLE_MODE=enforce`, lalu `php artisan config:cache`.

> Paket dipasang dari Packagist (<https://packagist.org/packages/rhyru9/waffle>). Untuk mengunci versi:
> `composer require rhyru9/waffle:^0.2`.

## Instalasi

### Laravel

Paket dipasang dari Packagist:

```sh
composer require rhyru9/waffle
php artisan migrate
php artisan waffle:cache
```

Package discovery mendaftarkan `Waffle\Laravel\WaffleServiceProvider` dan memasang firewall ke semua request
(`WAFFLE_GLOBAL=true`, bawaan). Tidak ada aset frontend atau langkah build; CSS panel ditulis inline.

Konfigurasi bisa diterbitkan bila ingin diubah di file:

```sh
php artisan vendor:publish --tag=waffle-config      # config/waffle.php
php artisan vendor:publish --tag=waffle-migrations  # opsional: salin migrasi
```

Panduan lengkap (alur shadow → enforce, proxy, Redis, ban, penyimpanan) ada di
**[adapters/laravel/README.md](adapters/laravel/README.md)**.

### PHP mandiri

```sh
composer require rhyru9/waffle
```

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Waffle\Inspector;

// $root = folder yang memuat pack.json dan integrity.json
$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null, atau ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

`load()` memverifikasi `integrity.json`, hash tiap kelas, lalu mengompilasi semua pola. Panggil sekali per proses
(bukan per request) dan simpan hasilnya. Butuh PCRE2 ≥ 10.23.

### Node / JavaScript

Mesin JS dan paket aturan masih `private: true` dan belum dipublikasikan ke npm. Pakai langsung dari checkout:

```js
// jalankan dari root checkout repo
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null, atau { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

Node ≥ 20 (ESM). Untuk memakai sebagai dependency proyek lain, arahkan lewat `file:`/workspace ke folder
`engines/js`, dan `@waffle/rules` ke root repo.

## Pembaruan

```sh
composer update rhyru9/waffle
php artisan waffle:cache        # wajib: kompilasi ulang setelah aturan berubah
php artisan waffle:status       # cek mode, ambang, driver state, proxy
```

`waffle:cache` memverifikasi ulang hash dan menulis `bootstrap/cache/waffle-pack.php`. Jalankan juga di setiap deploy:
tanpa langkah ini request pertama membayar ±160 ms untuk memuat dan mengompilasi aturan.

Untuk mengunci versi, gunakan constraint rilis, misalnya `"rhyru9/waffle": "^0.2"`.

## Integrasi Laravel

### Global atau per-route

Bawaan: semua request diperiksa. Untuk hanya route tertentu:

```dotenv
WAFFLE_GLOBAL=false
```

```php
// routes/web.php — alias 'waffle' sudah didaftarkan service provider
Route::middleware('waffle')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/checkout', [CheckoutController::class, 'store']);
});
```

### Environment minimum

```dotenv
WAFFLE_MODE=shadow                  # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=private      # kosong, 127.0.0.1,::1, private, atau cloudflare
WAFFLE_STORE=auto                   # auto | redis | cache
```

Sisanya (ambang, reputasi, batas ukuran, pengecualian, header yang diperiksa) ada di `config/waffle.php` dan bisa
diubah dari panel. Nilai panel menimpa file config.

### Redis untuk banyak server

```sh
composer require predis/predis      # atau ekstensi phpredis
```

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=predis
WAFFLE_STORE=redis
```

Dengan Redis, reputasi, ban, rate limit, dan statistik dihitung atomik oleh skrip Lua di dalam Redis, sehingga
beberapa server aplikasi berbagi state yang sama. Driver `cache` (file/database) tetap jalan tetapi tidak atomik.

### Di belakang proxy

Waffle menentukan IP klien sendiri, tidak bergantung pada `TrustProxies` Laravel. Header penerusan hanya dibaca bila
koneksi langsung berasal dari `WAFFLE_TRUSTED_PROXIES`:

| Penempatan | Nilai |
|---|---|
| PHP-FPM langsung, tanpa proxy | kosong |
| nginx/Caddy di mesin yang sama | `127.0.0.1,::1` |
| Docker / Kubernetes / LB privat | `private` |
| Di belakang Cloudflare | `cloudflare` (+ `,private` bila ada proxy lokal) |

Salah konfigurasi di sini berarti ban mengenai IP proxy (semua pengunjung) atau penyerang bisa memalsukan IP.
Detail urutan header dan normalisasi IPv6 ada di [adapters/laravel/README.md](adapters/laravel/README.md#ip-asli-klien-origin-ip).

## Panel

Panel analytics di `/waf` (ubah lewat `panel.path`): ringkasan 24 jam, grafik per jam, kelas serangan, IP teratas,
daftar event dengan filter, detail temuan per parameter, ban/cabut ban manual, dan pengaturan mode/ambang/reputasi.

| Halaman | Endpoint |
|---|---|
| Dashboard | `GET /waf` |
| Event | `GET /waf/events`, `GET /waf/events/{id}` |
| Ban | `GET/POST /waf/bans`, `POST /waf/bans/lift` |
| Pengaturan | `GET/POST /waf/settings`, `POST /waf/settings/reset` |

Bawaan panel hanya terbuka di environment `local`. Untuk produksi, aktifkan Basic auth dari `.env` (tanpa tabel user):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Buat hash-nya dengan `php artisan waffle:hash-password` — perintah ini yang menghasilkan hash, bukan menulis password
polos. `WAFFLE_PASSWORD_HASH` **harus** berisi hash (bcrypt/argon), dan tanda kutip tunggal mencegah `$` ditafsirkan
shell. Setelah mengubah `.env`, jalankan `php artisan config:cache`.

Auth Basic punya pembatasan brute-force (`WAFFLE_AUTH_MAX_ATTEMPTS`, bawaan 10 percobaan per 60 detik per IP) dan
mewajibkan HTTPS di luar `local`/`testing`. Bila aplikasi sudah punya user/role, panel juga bisa dijaga Gate
`viewWaffle`. Checklist produksi dan troubleshooting: **[adapters/laravel/AUTH.md](adapters/laravel/AUTH.md)**.

## Konfigurasi

Hanya sebagian pengaturan punya variabel `.env`; sisanya di `config/waffle.php` atau panel.

| Variabel | Bawaan | Keterangan |
|---|---|---|
| `WAFFLE_MODE` | `shadow` | `off`, `shadow`, `enforce`. Nilai panel menimpa. |
| `WAFFLE_GLOBAL` | `true` | `false` = pasang middleware `waffle` sendiri per route. |
| `WAFFLE_TRUSTED_PROXIES` | `127.0.0.1,::1` | Proxy tepercaya; preset `private`, `cloudflare`. |
| `WAFFLE_RATE_LIMIT` | `false` | Batas 300 request/60 detik per subjek (atur di config). |
| `WAFFLE_STORE` | `auto` | `auto`, `redis`, atau `cache`. |
| `WAFFLE_REDIS_CONNECTION` | `default` | Nama koneksi Redis Laravel. |
| `WAFFLE_AUTH` | `false` | Aktifkan Basic auth panel. |
| `WAFFLE_USER` | — | Username panel. |
| `WAFFLE_PASSWORD_HASH` | — | Hash dari `waffle:hash-password` (disarankan). |
| `WAFFLE_PASSWORD` | — | Alternatif password polos (kurang disarankan). |
| `WAFFLE_AUTH_REALM` | `Waffle panel` | Realm pada `WWW-Authenticate`. |
| `WAFFLE_AUTH_MAX_ATTEMPTS` | `10` | Percobaan gagal maksimum per IP per jendela. |
| `WAFFLE_AUTH_DECAY_SECONDS` | `60` | Panjang jendela pembatasan percobaan. |
| `WAFFLE_AUTH_REQUIRE_HTTPS` | non-`local` | Wajib TLS untuk panel. |

Kunci penting di `config/waffle.php`: `block_threshold` (bawaan 4), `detect_threshold` (bawaan paket: 3),
`reputation.*`, `limits.*` (nilai > 8 KB tidak diperiksa penuh), `except.paths`, `except.params`, `inspect.headers`,
`on_error` (`block` = fail-closed).

## Perintah artisan

| Perintah | Fungsi |
|---|---|
| `waffle:cache` / `waffle:cache --clear` | Verifikasi + kompilasi aturan ke `bootstrap/cache/waffle-pack.php`. |
| `waffle:status` | Mode, ambang, ban aktif, driver state, proxy, rate limit. |
| `waffle:ban {ip} --minutes= --reason=` | Ban manual IP/CIDR; kosong = permanen. |
| `waffle:unban {ip}` | Cabut ban dan nolkan reputasi (IPv6: seluruh /64). |
| `waffle:prune --days=` | Hapus event lebih lama dari N hari; jadwalkan harian. |
| `waffle:hash-password` | Buat hash untuk `WAFFLE_PASSWORD_HASH`. |
| `waffle:doctor` | PHP/PCRE/bitness/JIT + kompilasi semua aturan (untuk laporan dukungan). |

## Mesin PHP dan JavaScript

Kedua mesin menerima `(param, value)` dan mengembalikan kelas pemenang di atas ambang, atau `null`:

```php
$engine = \Waffle\Inspector::load($root);
$engine->inspect('file', '../../etc/passwd');   // ?array
$engine->classify('<script>alert(1)</script>'); // tanpa nama parameter
$engine->scoreClasses('q', "' OR 1=1 -- ");     // skor semua kelas
```

```js
const pack = await loadPack(root);
inspect('file', '../../etc/passwd', pack);
classify('<script>alert(1)</script>', pack);
scoreClasses('q', "' OR 1=1 -- ", pack);
```

Aturan ditulis dalam dialek **Python `re`**, bukan PCRE atau JS. Tiap mesin menerjemahkannya saat memuat sehingga
`\w`, `\d`, `\s`, `\b`, `.`, `$`, `str.lower()`, `unquote_plus`, dan `html.unescape` berperilaku seperti Python —
termasuk tabel Unicode 15.1. Konstruksi yang tidak bisa dijamin (mis. `\B`, `[]a]`) ditolak saat memuat, bukan
ditebak. Rincian peta modul ada di [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

Untuk data request: `engines/js` juga menyediakan `loadCatalog`, `matchCatalog`, `matchPath`, `observeHar`,
`observeParamlog`, dan `pathParams` (katalog OpenAPI/Swagger dan observasi HAR/paramlog).

## Mengubah aturan

`pack.json` + `classes/*.json` adalah sumber kebenaran; tidak perlu Python.

1. Ubah `classes/<kelas>.json` (pola dialek Python `re`, harus linear).
2. Tambah bukti di `fixtures/vectors/<kelas>.json`: `fires`, `detect`, dan `benign` bila relevan.
3. Jalankan `node tools/integrity.mjs`, `node tools/record-regression.mjs`, lalu `node tools/integrity.mjs` lagi.
4. `npm test` dan `composer test`.

Jangan menyunting `pack.json`, `integrity.json`, `integrity.test.json`, atau `fixtures/regression.json` dengan tangan. Alur lengkap:
**[docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md)**.

## Pengujian

```sh
npm test          # JS: regresi, vektor aturan, lintas-mesin JS↔PHP, pack rusak, request/
composer test     # PHP: 10 tahap (fixture, byte mentah, PCRE, dialek, bad packs, skema, linear, regresi, vektor)
```

- `node tools/integrity.mjs --check` — hash kelas di `pack.json`, manifest runtime `integrity.json`, dan manifest uji `integrity.test.json` masih cocok.
- `node tools/record-regression.mjs --check` — jawaban paket masih sama dengan `fixtures/regression.json`.
- `node ../shadow/eval-rules.mjs --split dev|test` — recall/FPR pada CSIC 2010 (di repo riset, bukan bagian paket).
- Alat pengembang Python opsional: `tools/check_rules.py`, `check_dialect.py`, `check_pytables.py`, `check_perf.py`,
  `check_schema.py`, `check_layout.py`.

Apa yang dibuktikan dan apa yang tidak: **[docs/COVERAGE.md](docs/COVERAGE.md)**.

## Batas yang diketahui

- **Berbasis tanda tangan.** Parameternya diperiksa polanya; parameter tampering tanpa tanda injeksi (mis. mengubah
  `price=100` menjadi `price=1`) tidak terdeteksi. Pada CSIC 2010 recall 25% dari serangan berparameter dengan 0
  false positive.
- **Multipart:** hanya nama file yang diperiksa, bukan isi file.
- **Ukuran:** nilai > 8 KB tidak diperiksa penuh (bawaan `flag` + 1 poin reputasi). Batas ini melindungi dari biaya
  regex linear yang tetap sebanding ukuran.
- **Hash ≠ keaslian.** Hash menjamin berkas saling cocok, bukan bahwa paket asli. Bila keaslian penting, catat
  sha256 `integrity.json` (manifest runtime) di pipeline rilis dan bandingkan sebelum memuat. `integrity.test.json`
  hanya ada di repo dan tidak ikut dist.
- **CRLF.** Checkout Windows dengan `core.autocrlf=true` mengubah byte dan membuat paket ditolak (fail-closed).
  `.gitattributes` meminta `eol=lf`.
- **Batas PCRE.** Nilai sekitar 1 juta karakter dapat mencapai `pcre.backtrack_limit` pada beberapa aturan; PHP
  melempar `RuntimeException`, bukan "tidak cocok". Tangkap dan tolak/karantina.
- **Celah aturan yang diketahui.** `ldapi.ldap_composite` tidak menyala pada operator tanpa kurung pembuka; payload
  tetap terdeteksi kelas lain dengan skor lebih rendah. `redirect.redir_scheme` berjalan pada view `n`, jadi `data:`
  di parameter apa pun terhitung redirect.
- **Windows/PCRE.** Butuh PHP **64-bit** dan PCRE2 >= 10.23. Bila `pola gagal dikompilasi`, jalankan
  `php artisan waffle:doctor`; sejak 0.1.1, translasi compact dicoba otomatis, dan `pcre.jit=0` adalah workaround
  bila build PCRE2 menolak pola besar.

Angka performa dan batas lengkap: [docs/COVERAGE.md](docs/COVERAGE.md).

## Dokumentasi

| Dokumen | Isi |
|---|---|
| [adapters/laravel/README.md](adapters/laravel/README.md) | Pemasangan Laravel, alur shadow → enforce, panel, proxy, Redis, ban |
| [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md) | Basic auth panel, checklist produksi, troubleshooting |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Peta modul, "kalau X salah, ubah di sini" |
| [docs/COVERAGE.md](docs/COVERAGE.md) | Rantai bukti, apa yang diuji, batas dan performa |
| [docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md) | Alur menambah/mengubah aturan |
| [SECURITY.md](SECURITY.md) | Kebijakan pelaporan kerentanan |
| [CITATION.cff](CITATION.cff) | Metadata sitasi |
| [NOTICE](NOTICE) | Atribusi aturan dan tabel Unicode/HTML5 |
| [LICENSE](LICENSE) | Lisensi MIT |

## Keamanan dan sitasi

Jangan membuka issue publik yang memuat detail eksploit. Gunakan
[GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new) atau hubungi maintainer untuk
kanal privat. Kebijakan lengkap: [SECURITY.md](SECURITY.md).

Bila Waffle dipakai dalam karya ilmiah, sitasi memakai metadata di [CITATION.cff](CITATION.cff).

## Lisensi

MIT — lihat [LICENSE](LICENSE).

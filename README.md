# Waffle

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo-light.png">
    <img src="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo.png" alt="Waffle" width="360">
  </picture>
</p>

**WAF parameter-level untuk PHP dan JavaScript.** Waffle memeriksa setiap parameter request (query, form, JSON, cookie, header terpilih, segmen path) dan mengembalikan kelas serangan, skor, dan famili aturan. Mesin PHP dan JS menjalankan aturan yang sama.

[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2-777BB4.svg)](#instalasi)
[![Node](https://img.shields.io/badge/Node-%E2%89%A520-339933.svg)](#pemakaian-mandiri)
[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle.svg)](https://packagist.org/packages/rhyru9/waffle)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)

[Instalasi](#instalasi) · [Pemakaian mandiri](#pemakaian-mandiri) · [Panel](#panel) · [Batas](#batas-yang-diketahui) · [Dokumentasi](#dokumentasi)

**Bahasa Indonesia** · [English](README.en.md) · [中文](README.zh.md) · [Русский](README.ru.md)

---

## Apa ini

Lapisan deteksi dan pemblokiran **di dalam aplikasi**, bukan appliance jaringan. Dipasang di Laravel (middleware, reputasi IP, ban, panel `/waf`) atau dipanggil sebagai library dari PHP dan Node. Tidak butuh layanan luar, Python, atau CDN.

Kelas yang dideteksi: SQLi, XSS, command/code injection, path traversal, SSRF, XXE, deserialisasi, NoSQL/LDAP/XPath injection, SSTI, CRLF, JNDI, open redirect, prototype pollution, CSV injection, recon, upload berbahaya, GraphQL, dan fuzzing (format string, overflow). Daftar lengkap ada di folder `classes/`.

- **Dua mesin, satu jawaban.** Keduanya diuji pada korpus regresi yang sama. Jawaban yang berubah muncul sebagai selisih yang harus direkam ulang dengan sengaja.
- **Aturan terkunci hash.** `pack.json` dan `integrity.json` mengunci aturan; berkas yang berubah ditolak saat dimuat.
- **Fail-closed.** Galat mesin pada nilai jahat tidak dianggap "tidak cocok"; adapter Laravel memblokirnya.

> Waffle bukan pengganti validasi input, query terparameter, autentikasi, atau kontrol akses.

## Instalasi

Prasyarat: PHP 8.2+ dengan `mbstring`, Laravel 11/12/13, Composer.

```bash
composer require rhyru9/waffle
php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache   # verifikasi hash + kompilasi aturan
```

`.env`:

```
WAFFLE_MODE=shadow                    # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1
```

Mode awal `shadow`: semua dicatat, tidak ada yang diblokir. Buka `/waf`, lalu setelah data cukup ganti ke `enforce` (dari panel atau `.env`) dan jalankan `php artisan config:cache`.

Service provider terdaftar otomatis dan firewall berlaku untuk semua request. Untuk route tertentu saja, set `WAFFLE_GLOBAL=false` dan pakai `Route::middleware('waffle')`.

Kunci versi dengan `composer require rhyru9/waffle:^0.5`. Setelah update dan di setiap deploy, jalankan `php artisan waffle:cache`; tanpa itu request pertama memuat dan mengompilasi aturan (±160 ms).

<!-- sementara: hapus setelah flag malware dicabut -->
> Composer 2.10+ menolak versi yang ditandai scanner malware. Waffle memuat signature serangan sebagai data deteksi. Lihat [SECURITY.md](SECURITY.md) bila instalasi ditolak.

### Di belakang proxy

Header penerusan hanya dipercaya bila koneksi langsung berasal dari `WAFFLE_TRUSTED_PROXIES`. Salah isi berarti ban mengenai IP proxy, atau IP klien bisa dipalsukan.

| Penempatan                      | Nilai                                            |
| ------------------------------- | ------------------------------------------------ |
| PHP-FPM langsung, tanpa proxy   | kosong                                           |
| nginx/Caddy di mesin yang sama  | `127.0.0.1,::1`                                  |
| Docker / Kubernetes / LB privat | `private`                                        |
| Di belakang Cloudflare          | `cloudflare` (+ `,private` bila ada proxy lokal) |

Beberapa server aplikasi: pakai Redis (`WAFFLE_STORE=redis`). Detail ada di [adapters/laravel/README.md](adapters/laravel/README.md).

## Pemakaian mandiri

PHP:

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Waffle\Inspector;

$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null, atau ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

`load()` memverifikasi integritas dan mengompilasi semua pola. Panggil sekali per proses. Butuh PCRE2 ≥ 10.23. Tersedia juga `classify($value)` (tanpa nama parameter) dan `scoreClasses($param, $value)` (skor per kelas).

Node ≥ 20 (ESM). Mesin JS belum dipublikasikan ke npm; pakai dari checkout:

```js
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null, atau { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

## Panel

Panel di `/waf` (ubah lewat `panel.path`): ringkasan, event dan detail temuan, ban manual, pengaturan mode dan ambang. Bawaannya hanya terbuka di environment `local`. Untuk produksi, aktifkan Basic auth:

```
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Buat hash dengan `php artisan waffle:hash-password`. Panel mewajibkan HTTPS di luar `local`/`testing` dan membatasi percobaan login gagal. Setelah mengubah `.env`, jalankan `php artisan config:cache`. Checklist produksi: [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md).

## Perintah artisan

| Perintah         | Fungsi                                                            |
| ---------------- | ----------------------------------------------------------------- |
| `waffle:cache`   | Verifikasi dan kompilasi aturan (`--clear` untuk menghapus).      |
| `waffle:status`  | Mode, ambang, ban aktif, driver state, proxy.                     |
| `waffle:doctor`  | PHP/PCRE/JIT dan kompilasi semua aturan, untuk laporan dukungan.  |

Perintah lain (`waffle:ban`, `waffle:unban`, `waffle:prune`, `waffle:hash-password`) dan seluruh konfigurasi ada di [adapters/laravel/README.md](adapters/laravel/README.md).

## Batas yang diketahui

- **Berbasis tanda tangan.** Parameter tampering tanpa pola injeksi (mis. `price=100` menjadi `price=1`) tidak terdeteksi. Pada CSIC 2010 (split test, 9.713 serangan berparameter): recall deteksi 28,0%, recall blok 27,0%, 0 false positive dari 8.039 request normal. Lewat adapter Laravel (path, cookie, dan User-Agent ikut diperiksa; `password` dikecualikan bawaan), dari seluruh 12.490 serangan termasuk yang tanpa parameter: deteksi 31,7%, blok 20,8%, 0 false positive dari 18.021 request normal.
- **File upload:** aturan injeksi hanya membaca nama file, bukan isinya. Guard upload adapter Laravel memeriksa isi file untuk hal yang bisa dijalankan server (kode PHP, PHP di dalam gambar, isi zip), bukan untuk payload injeksi.
- **Ukuran:** nilai sampai 128 KB dipindai utuh (`limits.max_value_bytes`, anggaran 512 KB per request di `limits.max_scan_bytes`). Nilai yang lebih besar dipindai per potongan tetapi dianggap tidak terpindai utuh dan diblokir pada enforce (`limits.oversize_action`, bawaan `block`).
- **Body mentah:** body yang tidak diurai PHP diperiksa sebagai `_raw` bila isinya teks (UTF-8 sah tanpa byte NUL), apa pun Content-Type-nya. Body biner (gambar, zip, PDF) tidak diperiksa.
- **Hash ≠ keaslian.** Hash menjamin berkas saling cocok, bukan bahwa paket asli. Bila keaslian penting, catat sha256 `integrity.json` (manifest runtime) di pipeline rilis dan bandingkan sebelum memuat. `integrity.test.json` hanya ada di repositori.
- **CRLF.** Checkout Windows dengan `core.autocrlf=true` mengubah byte dan paket ditolak. `.gitattributes` meminta `eol=lf`.
- **Batas PCRE.** Nilai sekitar 1 juta karakter dapat mencapai `pcre.backtrack_limit`; PHP melempar `RuntimeException`, bukan "tidak cocok". Tangkap dan tolak atau karantina.
- **Windows.** Butuh PHP 64-bit dan PCRE2 ≥ 10.23. Bila muncul `pola gagal dikompilasi`, jalankan `php artisan waffle:doctor`.

Batas lengkap dan angka performa: [docs/COVERAGE.md](docs/COVERAGE.md).

## Dokumentasi

- [adapters/laravel/README.md](adapters/laravel/README.md): pemasangan Laravel, shadow → enforce, proxy, Redis, ban, konfigurasi
- [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md): Basic auth panel dan troubleshooting
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): peta modul
- [docs/COVERAGE.md](docs/COVERAGE.md): apa yang diuji, batas, performa
- [docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md): mengubah aturan dan menjalankan test (korpus regresi, vektor, katalog, dan `integrity.test.json` hanya ada di repositori, tidak ikut paket Composer)

## Keamanan, sitasi, lisensi

Jangan membuka issue publik yang memuat detail eksploit; gunakan [GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new). Kebijakan lengkap: [SECURITY.md](SECURITY.md). Sitasi: [CITATION.cff](CITATION.cff). Lisensi MIT: [LICENSE](LICENSE); atribusi aturan di [NOTICE](NOTICE).

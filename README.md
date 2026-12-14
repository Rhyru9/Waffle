<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo-light.png">
  <img src="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo.png" alt="Waffle" width="320">
</picture>

### Firewall aplikasi untuk Laravel dan PHP

Waffle memeriksa setiap parameter request di dalam aplikasi Anda, memblokir serangan injeksi, upload berbahaya, dan open redirect,<br>
lalu menampilkan setiap keputusan di dasbor bawaan. Tanpa proxy, tanpa layanan eksternal.

[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle?label=packagist&color=0f766e)](https://packagist.org/packages/rhyru9/waffle)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](#mulai-cepat)
[![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-FF2D20?logo=laravel&logoColor=white)](#mulai-cepat)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

[Mulai cepat](#mulai-cepat) · [Fitur](#fitur) · [Cara kerja](#cara-kerja) · [Dasbor](#dasbor) · [Dokumentasi](#dokumentasi)

**Bahasa Indonesia** · [English](README.en.md) · [中文](README.zh.md) · [Русский](README.ru.md)

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/dashboard-id-dark.webp">
  <img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/dashboard-id.webp" alt="Dasbor Waffle" width="900">
</picture>

</div>

---

## Fitur

<table>
<tr>
<td width="33%" valign="top">

**381 aturan deteksi**<br>
21 kelas serangan, dari SQL injection dan XSS sampai SSRF, SSTI, dan Log4Shell, termasuk varian penghindarannya.

</td>
<td width="33%" valign="top">

**Shadow dulu, lalu enforce**<br>
Catat apa yang akan diblokir, tinjau di dasbor, lalu nyalakan pemblokiran saat Anda sudah yakin.

</td>
<td width="33%" valign="top">

**Dasbor bawaan**<br>
Event dengan temuan per parameter, ban, dan pengaturan di `/waf`, dalam empat bahasa.

</td>
</tr>
<tr>
<td width="33%" valign="top">

**Penjaga upload dan redirect**<br>
Menghentikan file yang bisa dijalankan, PHP di dalam gambar, zip slip, file base64, dan redirect ke host lain.

</td>
<td width="33%" valign="top">

**Reputasi IP dan ban**<br>
Ban bertingkat, rate limit opsional, dan IP asli klien di belakang Cloudflare, load balancer, atau proxy.

</td>
<td width="33%" valign="top">

**Satu paket aturan, dua mesin**<br>
Jawaban identik di PHP dan JavaScript. Aturan dikunci hash, dan galat mesin tidak pernah dianggap "tidak cocok".

</td>
</tr>
</table>

## Cara kerja

```mermaid
flowchart LR
    R([Request]) --> M{{Middleware Waffle}}
    M -->|di-ban atau kena rate limit| X[403 / 429]
    M --> E[Baca setiap parameter<br>query · body · JSON · cookie · header · path]
    E --> S[Nilai setiap value<br>dengan 381 aturan]
    E --> G[Penjaga upload<br>dan redirect]
    S --> D{Keputusan}
    G --> D
    D -->|di bawah ambang| A([Aplikasi Anda])
    D -->|serangan| B[403 + ID insiden]
    D -.->|setiap temuan| P[(Dasbor<br>/waf)]
```

Setiap nilai mendapat skor per kelas serangan. Skor yang mencapai `block_threshold` (bawaan 4) memblokir request dalam mode `enforce`, dan pengunjung melihat halaman blokir dengan ID insiden, bukan aturan yang cocok. Serangan berulang menaikkan reputasi klien sampai IP-nya di-ban: 10 menit, lalu 1 jam, 1 hari, dan 7 hari.

<p align="center">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/blocked-id.webp" alt="Yang dilihat pengunjung yang diblokir: ID insiden, bukan aturan yang cocok." width="560"><br>
<sub>Yang dilihat pengunjung yang diblokir: ID insiden, bukan aturan yang cocok.</sub>
</p>

> [!TIP]
> Waffle menambah satu lapis pertahanan. Tetap validasi input, pakai query terparameter, dan periksa otorisasi di aplikasi Anda.

## Mulai cepat

Butuh PHP 8.2+ (64-bit, `mbstring`) dan Laravel 11, 12, atau 13.

**1. Pasang**

```sh
composer require rhyru9/waffle:^0.6
php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache   # verifikasi dan kompilasi aturan; jalankan di setiap deploy
```

**2. Mulai dalam mode shadow**

```dotenv
WAFFLE_MODE=shadow                     # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1   # lihat "Di belakang proxy atau CDN"
```

Firewall kini berjalan di setiap request. Semuanya dicatat, tidak ada yang diblokir.

**3. Tinjau, lalu enforce**

Buka `/waf`, tinjau event **Would block** selama satu sampai dua minggu, lalu pindah ke `enforce` dari dasbor atau `.env` dan jalankan `php artisan config:cache`.

<details>
<summary><b>Di belakang proxy atau CDN</b></summary>
<br>

Header penerusan hanya dipercaya bila koneksi langsung berasal dari `WAFFLE_TRUSTED_PROXIES`. Nilai yang salah membuat ban mengenai proxy, bukan klien.

| Deployment | `WAFFLE_TRUSTED_PROXIES` |
|---|---|
| PHP-FPM langsung, tanpa proxy | kosong |
| nginx atau Caddy di mesin yang sama | `127.0.0.1,::1` |
| Docker, Kubernetes, load balancer privat | `private` |
| Di belakang Cloudflare | `cloudflare` (tambah `,private` bila ada proxy lokal di belakangnya) |

Dengan beberapa server aplikasi, pakai Redis (`WAFFLE_STORE=redis`).

</details>

<details>
<summary><b>Lindungi route tertentu saja</b></summary>
<br>

Set `WAFFLE_GLOBAL=false`, lalu pasang middleware di tempat yang Anda perlukan:

```php
Route::middleware('waffle')->group(function () {
    // ...
});
```

</details>

<details>
<summary><b>Composer menolak instalasi</b></summary>
<br>

Waffle membawa tanda tangan serangan sebagai data deteksi, dan sebagian pemindai malware menandainya. Lihat [SECURITY.md](SECURITY.md#flagged-by-malware-scanners) untuk cara memeriksa dan mengizinkan paket ini.

</details>

## Dasbor

Dasbor di `/waf` menampilkan aktivitas dari waktu ke waktu, kelas serangan dan sumber teratas, setiap event beserta parameter pemicunya, ban manual, dan pengaturan yang bisa diubah tanpa deploy. Tersedia dalam bahasa Indonesia, Inggris, Tionghoa, dan Rusia.

<table>
<tr>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/events-id.webp" alt="Event"><br>
<sub><b>Event</b> · saring menurut status, kelas, dan waktu</sub>
</td>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/event-id.webp" alt="Detail event"><br>
<sub><b>Detail event</b> · nilai yang cocok, aturan, dan IP klien</sub>
</td>
</tr>
<tr>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/bans-id.webp" alt="Ban IP"><br>
<sub><b>Ban IP</b> · ban otomatis dan manual</sub>
</td>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/settings-id.webp" alt="Pengaturan"><br>
<sub><b>Pengaturan</b> · mode, ambang, dan pengecualian tanpa deploy</sub>
</td>
</tr>
</table>

Di luar environment `local`, dasbor tertutup sampai Anda menyalakan Basic auth:

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'   # php artisan waffle:hash-password
```

Setelah itu dasbor mewajibkan HTTPS dan membatasi percobaan login yang gagal. Checklist produksi: [AUTH.md](adapters/laravel/AUTH.md).

## Yang dideteksi

| Kelompok | Kelas |
|---|---|
| **Injeksi** | SQL · NoSQL · LDAP · XPath · perintah OS · kode · template sisi server (SSTI) · CRLF dan header |
| **Sisi server** | SSRF · XXE · path traversal dan file inclusion · Log4Shell (JNDI) · deserialisasi tidak aman |
| **Sisi klien** | XSS · open redirect · prototype pollution · CSV dan formula injection |
| **Penyalahgunaan dan pemindaian** | upload berbahaya · GraphQL batching · probe rekon · fuzzing |

Aturannya ada di [`classes/`](classes), satu file per kelas.

## Tanpa Laravel

<details>
<summary><b>PHP</b></summary>
<br>

```php
use Waffle\Inspector;

$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');   // sekali per proses

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null, atau ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

Tersedia juga `classify($value)` tanpa nama parameter, dan `scoreClasses($param, $value)` untuk skor setiap kelas.

</details>

<details>
<summary><b>JavaScript (Node 20+)</b></summary>
<br>

Mesin JS belum ada di npm; pakai dari checkout:

```js
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null, atau { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

</details>

## Perintah artisan

| Perintah | Fungsi |
|---|---|
| `waffle:cache` | Verifikasi dan kompilasi aturan (`--clear` menghapus cache) |
| `waffle:status` | Mode, ambang, ban aktif, penyimpanan, dan proxy |
| `waffle:doctor` | Periksa PHP, PCRE, setiap aturan, dan sumber IP klien (proxy yang tidak menulis `X-Forwarded-For`), untuk laporan dukungan |
| `waffle:ban` · `waffle:unban` | Ban atau cabut ban IP, jaringan IPv6, atau rentang CIDR |
| `waffle:prune` | Hapus event lama |
| `waffle:hash-password` | Buat hash kata sandi dasbor |

## Dokumentasi

| | |
|---|---|
| **[Panduan Laravel](adapters/laravel/README.md)** | Peluncuran, konfigurasi, IP asli klien, Redis, ban, upload, dan redirect |
| **[Autentikasi dasbor](adapters/laravel/AUTH.md)** | Basic auth, checklist produksi, troubleshooting |
| **[Semua dokumentasi](docs/README.md)** | Arsitektur, cakupan tes dan akurasi, kalibrasi reputasi, alur kerja aturan |

## Keamanan

Laporkan kerentanan secara privat lewat [GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new), bukan di issue publik. Kebijakan lengkapnya ada di [SECURITY.md](SECURITY.md).

## Lisensi

MIT, lihat [LICENSE](LICENSE). Atribusi aturan ada di [NOTICE](NOTICE). Untuk mengutip Waffle, pakai [CITATION.cff](CITATION.cff).

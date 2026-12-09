<sub>[Waffle](../../README.md) › [Panduan Laravel](README.md) › Autentikasi dasbor</sub>

# Auth panel Waffle

**Bahasa Indonesia** · [English](AUTH.en.md) · [中文](AUTH.zh.md) · [Русский](AUTH.ru.md)

Panel `/waf` adalah alat operasional: ia menampilkan payload, IP, dan pengaturan yang bisa mematikan firewall. Jangan pernah membiarkannya terbuka di produksi.

Waffle menyediakan dua cara mengunci panel:

| Cara | Cocok untuk | Dikendalikan oleh |
|---|---|---|
| **Basic auth dari `.env`** | Satu admin, tanpa tabel user, cepat dipasang | `WAFFLE_AUTH`, `WAFFLE_USER`, `WAFFLE_PASSWORD`/`WAFFLE_PASSWORD_HASH` |
| **Gate Laravel `viewWaffle`** | Aplikasi yang sudah punya user/role, SSO, atau multi-admin | `Gate::define('viewWaffle', …)` di aplikasi host |

Keduanya bisa dipakai bersama. Bila `WAFFLE_AUTH=true`, Basic auth harus lolos **dan** Gate (bila didefinisikan host) harus mengizinkan. Bila Gate tidak didefinisikan, Waffle memakai Gate bawaan yang mengizinkan request yang sudah lolos Basic auth.

> **Gate host dan Basic auth:** Basic auth Waffle **tidak** membuat user Laravel. Jika host mendefinisikan Gate seperti `fn ($user) => $user->isAdmin()`, `$user` akan `null` dan panel bisa 403 meski kredensial benar. Saat memakai Basic auth saja, buat Gate yang mengizinkan guest/null, atau jangan definisikan Gate sama sekali.

> **`@can('viewWaffle')` di luar panel:** dengan `WAFFLE_AUTH=true`, Gate bawaan hanya `true` pada request panel yang sudah lolos auth. Tautan di halaman host yang memakai `@can('viewWaffle')` akan hilang. Tampilkan tautan panel secara eksplisit, atau definisikan Gate host sendiri.

> **Penting:** `WAFFLE_AUTH=false` bukan berarti panel publik. Panel kembali ke Gate `viewWaffle`; bawaan Gate hanya mengizinkan `APP_ENV=local`. Jika host mendefinisikan Gate yang selalu `true`, panel menjadi publik — itu tanggung jawab host.

---

## Mulai cepat

### 1. Isi `.env`

Pilihan paling aman (hash):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Atau password polos (lebih mudah, kurang aman karena nilai asli tersimpan di environment):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD='frase-panjang-yang-unik-dan-sulit-ditebak'
```

Jika keduanya diisi, **`WAFFLE_PASSWORD_HASH` yang dipakai**.

### 2. Buat hash password

```sh
php artisan waffle:hash-password
# masukkan password dua kali saat diminta (tidak tampil di layar)
```

Perintah ini menolak password di bawah 16 karakter. Tempel hasilnya ke `.env` dengan tanda kutip tunggal (hash mengandung `$`).

Alternatif tanpa artisan:

```sh
php -r "echo password_hash('password-panjang-anda', PASSWORD_DEFAULT), PHP_EOL;"
```

### 3. Muat ulang konfigurasi

```sh
php artisan config:clear     # local
# atau, di produksi:
php artisan config:cache
```

Jika memakai Octane/queue worker, restart prosesnya agar environment baru terbaca.

### 4. Buka panel

```
https://aplikasi-anda.example/waf
```

Browser akan meminta username/password. Tidak ada halaman login, tidak ada sesi tambahan: kredensial dikirim pada setiap request panel.

---

## Variabel `.env`

| Variabel | Bawaan | Arti |
|---|---|---|
| `WAFFLE_AUTH` | `false` | `true` = wajib Basic auth untuk semua route panel. |
| `WAFFLE_USER` | — | Username panel. Wajib bila auth aktif. Jangan memakai tanda titik dua (`:`); jika ada, panel menolak dengan 503 karena `:` adalah pemisah Basic auth. |
| `WAFFLE_PASSWORD` | — | Password polos. Dipakai bila hash kosong. |
| `WAFFLE_PASSWORD_HASH` | — | Hash `password_hash()`; diprioritaskan di atas password polos. |
| `WAFFLE_AUTH_REALM` | `Waffle panel` | Teks realm pada prompt browser. Hanya huruf, angka, spasi, `. _ -`. |
| `WAFFLE_AUTH_MAX_ATTEMPTS` | `10` | Percobaan gagal maksimum per subjek IP (IPv6 per prefix) dalam satu jendela. |
| `WAFFLE_AUTH_DECAY_SECONDS` | `60` | Panjang jendela rate limit (detik). |
| `WAFFLE_AUTH_REQUIRE_HTTPS` | `true` kecuali `APP_ENV=local`/`testing` | Tolak akses non-HTTPS dengan 403. |

Semua nilai dibaca lewat `config/waffle.php`, jadi aman untuk `php artisan config:cache`.

---

## Perilaku keamanan

### Perbandingan kredensial

- Username dibandingkan dengan `hash_equals()` (constant-time).
- Password hash diverifikasi dengan `password_verify()`; password polos dengan `hash_equals()`.
- Kedua bagian selalu dievaluasi agar waktu respons tidak menunjukkan bagian mana yang salah.
- Tidak ada pesan “username tidak ditemukan” vs “password salah”; semuanya `401 Authentication required.`

### Rate limit

- Kunci: `waffle-panel-auth:{subjek}`. Subjek memakai IP asli menurut konfigurasi `client_ip` Waffle; IPv6 dikelompokkan per prefix (`client_ip.ipv6_prefix`, bawaan `/64`) supaya penyerang tidak bisa berpindah alamat dalam satu jaringan.
- Setelah `WAFFLE_AUTH_MAX_ATTEMPTS` kegagalan dalam `WAFFLE_AUTH_DECAY_SECONDS`, permintaan berikutnya mendapat **429** + `Retry-After`.
- Tantangan awal tanpa kredensial (handshake browser) **tidak** dihitung; hanya request yang membawa kredensial yang menambah hitungan.
- Login yang berhasil menghapus hitungan.
- IP mengikuti `WAFFLE_TRUSTED_PROXIES` (logika `ClientIp` yang sama dengan firewall). Di belakang proxy/CDN, konfigurasikan `WAFFLE_TRUSTED_PROXIES` dengan benar; jika tidak, semua pengunjung bisa terlihat sebagai satu IP proxy dan saling memengaruhi rate limit. `TrustProxies` Laravel tetap diperlukan untuk pemeriksaan HTTPS.
- Rate limit memakai cache Laravel. Gunakan store **persisten** (`redis`, `database`, atau `file`), bukan `array`; dengan `array` hitungan hilang tiap request dan proteksi brute-force tidak bekerja. Untuk lebih dari satu server, gunakan cache bersama (Redis/database); `file` bersifat per server.

### Fail-closed

Bila `WAFFLE_AUTH=true` tetapi `WAFFLE_USER` kosong/mengandung `:`, tidak ada password/hash, atau `WAFFLE_PASSWORD_HASH` bukan hash yang dikenali:

- Panel membalas **503** dan mencatat satu laporan ke log.
- Panel **tidak** terbuka. Ini sengaja: salah konfigurasi tidak boleh membuat firewall dapat dimatikan siapa pun.

### Wajib HTTPS

Bila `WAFFLE_AUTH_REQUIRE_HTTPS=true` dan request bukan HTTPS:

- Panel membalas **403** sebelum kredensial diperiksa.
- Basic auth mengirim kredensial (base64) pada setiap request. Tanpa TLS, kredensial bisa dibaca di jaringan.

Di belakang reverse proxy TLS, `$request->isSecure()` bergantung pada `TrustProxies` Laravel. Bila panel menolak akses padahal URL sudah HTTPS:

1. Perbaiki `TrustProxies` (lebih disarankan), atau
2. Set `WAFFLE_AUTH_REQUIRE_HTTPS=false` secara sadar, atau
3. Terminasi TLS di aplikasi.

### Header respons

Respons panel yang lolos auth diberi:

```
Cache-Control: no-store, private
X-Robots-Tag: noindex, nofollow
```

Halaman panel juga sudah memakai `<meta name="robots" content="noindex, nofollow">`.

---

## Matriks akses

| `WAFFLE_AUTH` | Gate `viewWaffle` | Hasil |
|---|---|---|
| `false` | tidak didefinisikan (bawaan) | Hanya `APP_ENV=local`. |
| `false` | didefinisikan host | Mengikuti Gate host. |
| `true` | tidak didefinisikan (bawaan) | Basic auth benar → boleh; salah → 401; terlalu sering → 429. |
| `true` | didefinisikan host | Basic auth **dan** Gate host harus lolos. |

Catatan: Gate bawaan Waffle membaca penanda `waffle.panel.authenticated` yang dipasang middleware setelah Basic auth berhasil. Jika middleware auth dilepas dari route (mis. host menimpa `panel.middleware`), Gate bawaan kembali hanya mengizinkan `local`.

`except.ips` dan `except.paths` hanya memengaruhi inspeksi WAF, **bukan** Basic auth panel. Panel path sendiri sudah otomatis dikecualikan dari WAF (termasuk cek ban) agar admin tidak terkunci saat harus mencabut ban, tetapi tetap berada di balik Basic auth.

---

## Checklist produksi

- [ ] **HTTPS aktif** dan `WAFFLE_AUTH_REQUIRE_HTTPS=true` (bawaan sudah `true` di staging/produksi).
- [ ] Password unik, minimal 16 karakter (lebih baik frasa acak 24+ karakter), tidak dipakai di layanan lain. Untuk bcrypt, gunakan frasa ≤ 72 byte agar tidak terpotong.
- [ ] Pakai `WAFFLE_PASSWORD_HASH`, bukan password polos.
- [ ] `.env` tidak masuk git; izin file ketat (mis. `chmod 600 .env`). File `bootstrap/cache/config.php` juga memuat hash/password; lindungi izinnya.
- [ ] Akses CLI/server terbatas; Basic auth hanya melindungi HTTP.
- [ ] `WAFFLE_AUTH=true` dan `WAFFLE_USER` terisi; uji login di staging.
- [ ] `php artisan config:cache` setelah mengubah `.env`; restart Octane/worker.
- [ ] `WAFFLE_TRUSTED_PROXIES` (subjek rate limit/WAF) dan `TrustProxies` Laravel (pemeriksaan HTTPS) benar di belakang CDN/LB.
- [ ] `CACHE_STORE` persisten (redis/database/file), bukan `array`, agar rate limit bekerja.
- [ ] Cookie sesi Laravel `Secure` + `HttpOnly` (`SESSION_SECURE_COOKIE=true` di produksi) karena panel memakai middleware `web`.
- [ ] Panel tidak diindeks mesin pencari (sudah `noindex`).
- [ ] Rotasi kredensial: ganti `.env` → `config:cache` → restart; beri tahu admin lain.
- [ ] Pantau log untuk `503 Panel authentication is not configured` (salah konfigurasi) dan lonjakan 429.
- [ ] Batasi akses jaringan bila bisa (VPN, IP allowlist di firewall/reverse proxy) sebagai lapisan tambahan.
- [ ] Jangan bagikan URL panel; panel menampilkan payload dan pengaturan.

---

## Batasan Basic auth

- Tidak ada logout eksplisit; browser menyimpan kredensial sampai ditutup (atau cache kredensial dibersihkan).
- Tidak ada 2FA, audit per pengguna, atau peran. Untuk itu gunakan Gate + sistem user/SSO host.
- Kredensial dikirim setiap request; TLS wajib.
- Basic auth tidak melindungi akses CLI/server: siapa pun yang bisa menjalankan `php artisan`, membaca `.env`, atau membaca `bootstrap/cache/config.php` dapat mengubah kredensial atau mem-ban IP. Lindungi server dan izin file.
- Setelah mengganti password, browser bisa terus mengirim kredensial lama yang tersimpan; tutup semua jendela atau bersihkan cache kredensial Basic.
- Satu username untuk semua admin. Jika butuh beberapa admin dengan hak berbeda, pakai Gate.
- Rate limit per subjek IP (IPv6 per prefix), bukan per username; penyerang dengan banyak IP/prefix tetap bisa mencoba, jadi password harus kuat.

Jika kebutuhan Anda salah satu dari ini, pakai **Gate Laravel** (dan tetap aktifkan Basic auth sebagai lapisan kedua bila diinginkan).

---

## Troubleshooting

| Gejala | Penyebab umum | Solusi |
|---|---|---|
| Prompt login berulang | Password salah; hash salah kutip; `config:cache` belum dijalankan | Cek `.env`, buat ulang hash, `config:cache`, restart. |
| 503 | `WAFFLE_AUTH=true` tetapi user/password kosong | Isi `WAFFLE_USER` dan `WAFFLE_PASSWORD(_HASH)`. |
| 403 padahal URL HTTPS | `require_https` aktif dan `TrustProxies` belum benar | Perbaiki `TrustProxies` atau set `WAFFLE_AUTH_REQUIRE_HTTPS=false`. |
| Prompt tidak muncul, 401 terus | Apache/FastCGI membuang header `Authorization` | Aktifkan `CGIPassAuth On` (Apache 2.4.13+) atau teruskan header `Authorization` ke PHP-FPM; uji dengan `curl -u`. |
| 429 terus | Terlalu banyak percobaan gagal dari IP/subjek itu | Tunggu `Retry-After`, lalu coba lagi; saat pengujian, state bisa dibersihkan dengan `php artisan cache:clear`. |
| Panel tetap terbuka tanpa login | `WAFFLE_AUTH` tidak terbaca (config cache) atau host menimpa route/middleware | `config:cache`, cek `php artisan route:list --path=waf -v`, pastikan `waffle.panel.auth` ada. |
| Tautan panel hilang di halaman host | `@can('viewWaffle')` dievaluasi di luar request panel saat auth aktif | Tampilkan tautan secara eksplisit atau definisikan Gate host. |
| Gate host menolak setelah login | Gate host tidak mengizinkan user/null | Sesuaikan Gate; Basic auth bukan pengganti otorisasi host. |

---

## Untuk pengembang paket

Berkas yang terlibat:

| Berkas | Peran |
|---|---|
| `config/waffle.php` | Blok `panel.auth` (env + bawaan). |
| `src/Http/Middleware/WafflePanelAuth.php` | Basic auth, rate limit, HTTPS, fail-closed. |
| `src/WaffleServiceProvider.php` | Alias `waffle.panel.auth`, pemasangan middleware, Gate bawaan. |
| `src/Console/HashPasswordCommand.php` | `php artisan waffle:hash-password`. |
| `routes/panel.php` | 12 route panel (dashboard, aset, event, ban, pengaturan). |

Urutan middleware panel: `waffle.panel.auth` → middleware host (`panel.middleware`, bawaan `web`) → `can:viewWaffle`. Auth sengaja paling depan agar request tanpa kredensial tidak memulai sesi/CSRF dan rate limit berlaku untuk semua method; middleware host dan Gate hanya berjalan setelah auth lolos. Jika host butuh middleware yang harus jalan sebelum auth (mis. allowlist IP), pasang di global middleware atau reverse proxy, bukan di `panel.middleware`. Middleware auth membaca konfigurasi saat request (bukan saat boot), sehingga aman diuji dan aman bila config di-cache.

Menambah cara auth lain (mis. TOTP) sebaiknya dilakukan sebagai middleware terpisah yang juga menandai `waffle.panel.authenticated`, lalu letakkan sebelum `can:viewWaffle`.

Jangan menambahkan route panel kustom di bawah prefix `panel.path` tanpa middleware group yang sama (`waffle.panel.auth` + `can:viewWaffle`). Route seperti itu tidak terlindungi. Realm Basic auth sebaiknya unik (`WAFFLE_AUTH_REALM`) agar browser tidak memakai ulang kredensial untuk area lain di origin yang sama.

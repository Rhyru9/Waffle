<sub>[Waffle](../README.en.md) › [Documentation](README.md) › Field bersintaks</sub>

# Preset `except.params` (field bersintaks)

Dokumen ini menjelaskan cara memakai `except.params` untuk field yang **memang** berisi sintaks
(kode, markdown, log, filter LDAP, DSN) supaya tidak diperiksa sebagai serangan. Ini adalah
mitigasi untuk false positive `legit_syntax_field`, **bukan** cara mematikan WAF.

## Kenapa ini perlu (angka terukur)

Diukur pada `corpus/benign-real.jsonl` (566 nilai realistis, tulisan sendiri, di luar repo):

| Konteks | n | ≥3 (detect) | ≥4 (block) |
|---|---|---|---|
| `accidental` (URL, form, prosa, JSON) | 376 | 4 (1,1%) | **0** |
| `legit_syntax_field` (kode, config, markdown, log) | 190 | 25 (13,2%) | **4 (2,1%)** |

Artinya: pada nilai sehari-hari WAF sudah tidak memblokir. Semua blok terjadi di field yang
memang berisi sintaks:

| Nilai | param | Skor | Rule |
|---|---|---|---|
| `/var/log/nginx/access.log` | `log` | 7 | `traversal.nix_abs_path` + `log_file` + `nix_sensitive_lo` |
| `/var/log/apache2/error.log` | `log` | 7 | sama |
| `C:\xampp\htdocs\app\index.php` | `log` | 5 | `drive_path` + `win_abs_path` |
| `SELECT COUNT(*) FROM orders WHERE status = 'lunas';` | `code` | 8 | `sqli.select_struct` + `from_obj` + `quote_break` + `heavy_count` |

Nilai seperti ini **memang pola serangan** (LFI/SQLi) bila datang dari field biasa. Yang salah
adalah tidak adanya konteks field — itulah yang diselesaikan preset di bawah.

## Cara kerja `except.params` (semantik sebenarnya)

Dari `adapters/laravel/src/Support/Extractor.php`:

- Daftar berisi **nama kunci** parameter, dicocokkan **persis**, termasuk huruf besar/kecil
  (`in_array($key, $skip, true)`), sama seperti PHP dan Laravel membaca nama parameter. **Bukan** pola/glob,
  bukan substring. `content` tidak melewati `Content` atau `CONTENT`: bagi aplikasi itu field lain, dan model
  tanpa guard tetap menulisnya ke kolom (nama kolom MySQL/SQLite tidak peka huruf). Bila form Anda memang memakai
  `Content`, tulis `Content`.
- Dicek **per level** saat meratakan struktur bersarang. Untuk `user.address.city`, kunci
  `address` atau `city` yang dicocokkan; untuk `code[]`, kuncinya `code`.
- Berlaku untuk **query**, **body** (form dan JSON), dan **nama file upload**.
- **Tidak** berlaku untuk cookie (pakai `except.cookies`, pola `Str::is`), header
  (atur daftarnya di `inspect.headers`), atau path (pakai `except.paths`, pola `Str::is`).

Konsekuensinya: menambahkan sebuah nama berarti **seluruh nilai dengan kunci itu tidak
diperiksa sama sekali** (semua kelas), di semua route.

## Preset siap pakai

Tambahkan ke `config/waffle.php` → `except.params`. Mulai dari bawaan, lalu tambah sesuai kebutuhan:

```php
'params' => [
    // bawaan
    'password', 'password_confirmation', 'current_password', '_token', '_method',

    // editor kode / konsol SQL (hanya bila route admin atau output di-escape)
    'code', 'snippet', 'sql', 'query_text', 'source_code', 'expression',

    // editor markdown / rich text (hanya bila HTML disanitasi di hilir)
    'markdown', 'content', 'body_html',

    // penampil log / path (JANGAN tambahkan 'path' atau 'file', lihat peringatan)
    'log', 'log_path', 'file_path', 'dir', 'directory',

    // form admin filter LDAP
    'filter', 'ldap_filter', 'search_filter',

    // editor konfigurasi / DSN (admin saja)
    'dsn', 'config', 'connection_string',
],
```

Sesuaikan dengan nama field aplikasi Anda. Karena pencocokan persis, `content` tidak akan
mengecualikan `content_html`; daftarkan masing-masing.

## Peringatan (jangan asal tambah)

1. **`path` dan `file` jangan dikecualikan.** Kelas `recon` bergantung pada nama parameter
   `path` (gate `^path$`) dan kelas `upload` memeriksa nama file pada `file`. Mengecualikannya
   mematikan deteksi pemindaian berkas dan upload berbahaya.
2. **`query` jangan dikecualikan.** Dipakai API GraphQL/REST; mengecualikannya mematikan
   inspeksi GraphQL.
3. **`url`, `next`, `return_url`, `redirect` jangan dikecualikan.** Ini jalur SSRF/open-redirect;
   mengecualikannya membuka celah.
4. **Hanya untuk field yang aman di hilir.** Pengecualian = titik buta. Pakai bila salah satu
   benar: (a) route admin dengan autentikasi, (b) nilai divalidasi/disanitasi sebelum dipakai,
   (c) nilai tidak pernah mencapai sink berbahaya (shell, SQL, filesystem, template).
5. **Jangan mengecualikan kunci JSON seperti `__proto__`, `$where`, `constructor`.** Itu justru
   serangan; lihat `Extractor.php` yang sengaja memeriksa kunci JSON.

## Alternatif yang lebih aman

| Kebutuhan | Pengaturan |
|---|---|
| Hanya route admin yang menerima kode/SQL | `except.paths` (pola `Str::is`), mis. `'admin/tools/*'` |
| Nilai besar (log, dokumen) membuat lambat | `limits.max_scan_bytes`, `limits.oversize_action`, atau `except.paths` untuk route-nya |
| Cookie terenkripsi Laravel | `except.cookies` (pola `Str::is`, mis. `'*_session'`) |
| Header yang tidak perlu diperiksa | kurangi `inspect.headers` |
| Nilai hanya boleh dianggap sinyal, bukan blok | `block_threshold` > 4, atau mode `monitor` |

## Catatan

- False positive `data:image/png;base64,...` pada open redirect sudah diperbaiki di aturan
  (`redirect.redir_scheme`), jadi tidak perlu preset untuk itu.
- Skor 3 (di bawah `block_threshold` 4) tetap menambah `flag_points`; field bersintaks yang
  sering diulang bisa memicu ban walau tidak pernah diblokir. Bila itu mengganggu, naikkan
  `block_threshold`/kalibrasi reputasi atau gunakan preset di sini.
- Ukur ulang setelah menambah preset: `corpus/benign-real.jsonl` menyediakan 566 nilai acuan.

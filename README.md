# wafer

Web Application Firewall untuk aplikasi PHP dan JavaScript: 166 aturan deteksi (SQLi, XSS, command injection,
traversal, SSRF, SSTI, XXE, NoSQLi, JNDI, deserialisasi, dan lainnya), dengan mesin PHP dan JS yang dibuktikan
memberi keputusan identik. Dilisensikan MIT (lihat [`LICENSE`](LICENSE)).

```sh
composer require rhyru9/wafer   # Laravel: middleware, ban IP bertingkat, panel /waf — lihat adapters/laravel/README.md
```

Runtime hanya PHP (mbstring) atau Node. Python dipakai oleh alat uji pengembang di `tools/` saja dan tidak ikut
arsip Composer.

| Bagian | Isi |
|---|---|
| `classes/`, `pack.json`, `integrity.json` | aturan, terkunci hash |
| `engines/php`, `engines/js` | mesin inspeksi |
| `adapters/laravel` | firewall Laravel: middleware, reputasi IP, ban, panel, perintah artisan |

Muat mesin langsung lewat `Wafer\Inspector::load($root)` (PHP) atau `loadPack(root)` (JS). `integrity.json` mengunci
`pack.json`, fixture dan skema; hash di dalam `pack.json` mengunci tiap berkas kelas. Jangan glob `classes/*`.
Jangan ambil aturan dari URL.

GraphQL dan gRPC belum masuk.

## Menambah atau mengubah aturan

`pack.json` + `classes/*.json` adalah sumber kebenaran (kunci ke detektor Python v3 sudah dilepas). Alurnya tanpa Python:

1. Ubah `classes/<kelas>.json`; aturan baru di akhir daftar kelasnya. Pola ditulis dalam dialek Python `re` tanpa flag
   (kedua mesin menerjemahkannya), dan harus linear: jangan biarkan dua `\s*` berdampingan membagi spasi yang sama.
2. Tambah sampel di `fixtures/vectors/<kelas>.json`: `fires[<id>]` wajib (aturan harus menyala pada tiap sampel), `detect`
   (serangan nyata harus mencapai ambang dengan kelas itu) dan `benign` (nilai wajar yang tidak boleh ditandai) bila relevan.
3. `node tools/integrity.mjs`, `node tools/record-regression.mjs` (mencetak setiap jawaban lama yang berubah: tinjau),
   `node tools/integrity.mjs` lagi.
4. `npm test` dan `composer test`. Ukur pada data nyata dengan `node ../shadow/eval-rules.mjs --split dev` (analisis) dan
   `--split test` (angka yang dilaporkan).

Yang dijamin: mesin JS dan PHP memberi jawaban identik (4.296 kasus terekam + korpus lintas-mesin), setiap perubahan jawaban
terlihat sebagai selisih yang harus direkam ulang dengan sengaja, dan tiap aturan memenuhi kontraknya di `fixtures/vectors/<kelas>.json`.

## Struktur dan cara memperbaiki

Kode dipecah per tugas (`py/`, `v3/`, `pack/`, `request/` di tiap mesin) dan tiap modul menyebut pembuktinya di baris `Proven by:`. Peta lengkap, tabel "kalau X salah, ubah di sini" dan alur perubahan ada di [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md); `python3 -I tools/check_layout.py` menjaga peta itu tetap benar.

`request/` (katalog OpenAPI/Swagger, observasi HAR dan paramlog) hanya ada di JS dan tidak punya referensi Python; ia dibuktikan oleh tesnya sendiri (`engines/js/test/request-*.test.js`), bukan oleh v3.

## Dialek regex: sama dengan Python `re`, bukan hampir sama

Pola di paket ditulis dalam dialek Python `re` (tanpa flag); dialek ini diwarisi dari detektor v3 tempat aturan berasal. Tiap mesin menerjemahkannya saat memuat, sehingga JS, PHP dan Python `re` menjawab sama:

- `\w \d \s \W \D \S \b`: tabel Unicode dari Python (`tools/gen_pydata.py` membuat `engines/js/src/py/data.js` dan `engines/php/src/Py/Data.php`; sekarang dari Python 3.13 / Unicode 15.1). JS hanya ASCII untuk `\w \d \b`; PCRE-UCP beda dari Python pada 5.010 titik kode untuk `\w`, 20 untuk `\d`, 5 untuk `\s`; `\s` Python memuat U+001C..U+001F dan tidak memuat U+180E/U+FEFF.
- `.` = `[^\n]` dan `$` = akhir teks atau sebelum `\n` terakhir (JS dan PCRE berbeda dari Python di keduanya).
- Huruf kecil memakai tabel `str.lower()` Python (termasuk U+0130, U+212A, sigma akhir), bukan `toLowerCase()`/`mb_strtolower()` yang mengikuti versi Unicode runtime.
- `norm()` mengikuti `contoh.py`: `\xNN`, hingga 3 putaran `unquote_plus` Python (di tiap deret ASCII, `%XX` jadi byte lalu didekode UTF-8 dengan U+FFFD per bagian maksimal yang rusak: `%c2%a0` menjadi U+00A0, `%a0` sendirian menjadi U+FFFD, `%e2%82` menjadi satu U+FFFD; karakter >= U+0080 memotong deret), komentar versi `/*!\d*` dengan `\d` Unicode (`/*!٥٠٠٠٠ select*/` ikut terbuang angkanya), komentar, spasi, dan huruf kecil Python. Pencarian komentar ditulis linear.
- View `h` memakai port `html.unescape` Python: satu putaran, nama dengan atau tanpa `;` (`&lt` menjadi `<`, `&ltx;` menjadi `<x;`), tabel HTML5 2.231 nama, tabel numerik WHATWG, U+FFFD untuk surrogat dan > U+10FFFF, titik kode terlarang dihapus.
- Nama parameter di-trim dengan himpunan `str.strip()` Python (29 titik kode, termasuk U+00A0, U+0085, U+001C..U+001F, bukan U+FEFF), dan view dibangun seperti `score_classes()`: `param + "\x1f" + value` dipecah di `\x1f` PERTAMA, jadi nama parameter yang memuat `\x1f` menggeser batas kunci/nilai (perilaku v3, ditiru).
- `\B` dan `[]a]` ditolak saat memuat (Python <= 3.13 dan 3.14 beda pada `\B` di string kosong; v3 tidak memakainya) daripada menebak.

Tabel saat ini dibangkitkan dari Python 3.13 / Unicode 15.1 (`python3 -I tools/gen_pydata.py`, alat pengembang); runtime tidak membutuhkan Python.

PHP butuh PCRE2 >= 10.23 (panggilan subrutin `(?&PYW)` untuk menghindari batas 64 KB pola terkompilasi); semua aturan dikompilasi saat memuat, jadi PCRE lama gagal di sana, bukan saat mencocokkan.

Sebelum kunci dilepas, paket diperiksa identik dengan v3 (aturan, `pack.json`, dan `norm()` pada 4,8 juta kasus). Sejak itu `norm()` dan dialek tetap dijaga `check_pytables.py` dan `check_rules.py`; isi aturan boleh berbeda dari v3.

Yang belum bisa dibuktikan dari sini: Python dan Unicode di mesin Anda (tabel dibuat dari 3.13 / 15.1; lihat di atas), dan teks dengan surrogat tunggal di PHP (string Python boleh memuat `\ud800` lepas, misalnya dari `json.loads`; JS meneruskannya persis seperti Python dan diuji 0 selisih, PHP hanya menerima UTF-8 sah dan mengganti byte rusak dengan U+FFFD).

## Pengujian

- `npm test`: tes JS (regresi terekam, vektor aturan, fixture, lintas-mesin JS dan PHP, pack rusak, kunci hash, `request/`, dialek). Tidak butuh Python; tes tabel Python di-skip bila `python3` tidak ada. Tes yang butuh `php` (dengan mbstring) di-skip dengan alasan bila tidak ada.
- `composer test`: fixture, byte mentah (bukan UTF-8, nilai besar), 113 pack rusak bersama JS (`fixtures/bad-packs.json`), konstanta vs skema, waktu linear pada masukan jahat, jawaban terekam (`fixtures/regression.json`) dan vektor aturan (`fixtures/vectors/<kelas>.json`) di mesin PHP.
- `node tools/integrity.mjs [--check]`: hash kelas di `pack.json` dan `integrity.json` (menolak CRLF, menulis LF di semua OS).
- `node tools/record-regression.mjs [--check]`: merekam ulang jawaban paket ke `fixtures/regression.json` dan mencetak yang berubah.
- `node ../shadow/eval-rules.mjs --split dev|test`: recall/FPR pada CSIC 2010 (di repo riset, bukan bagian paket).
- Alat pengembang Python (opsional, memeriksa lapisan dialek): `tools/check_rules.py` (tiap aturan sendirian, Python `rx.search` vs JS dan PHP, string dari `tools/rulegen.py`), `tools/check_dialect.py` (83 konstruksi `re`: sama atau ditolak), `tools/check_pytables.py` (tabel, `norm()` vs `tools/engine_norm.py`, semua titik kode), `tools/check_perf.py` (waktu per aturan pada masukan jahat; `--large` sampai 1 MB), `tools/check_schema.py`, `tools/check_layout.py`.
- Apa yang dibuktikan dan apa yang tidak: [`docs/COVERAGE.md`](docs/COVERAGE.md).

## Pola yang ditulis ulang

15 pola v3 dulu diganti padanan yang backtrack linear (`\n\s*...` di cmdi, `crlf.crlf_split`, spasi yang bisa dibagi dua cara di sqli dan xss, `union ... select`, `graphql.gql_op`, `fuzz.overflow`), dengan bukti kesetaraan terhadap pola v3 aslinya. Sejak kunci v3 dilepas, pola di `classes/` adalah sumbernya dan bukti itu tidak dijalankan lagi.

Tiga aturan yang dulu kuadratik (`sqli.union`, `cmdi.ps_enc`, `traversal.rfi_script_url`) ditulis ulang linear; lihat "Biaya terburuk" di bawah.

## Kecepatan (Node 22, PHP 8.3)

Terjemahan dialek tidak gratis. Per nilai (rata-rata, korpus `fixtures/regression.json`): JS sekitar 30-35 us untuk teks ASCII dan 450-540 us untuk teks yang memuat karakter >= U+0080 (Python v3: 50-60 us; sebelum terjemahan dialek JS 20-30 us di kedua kasus, tetapi tidak sama dengan v3). JS memilih terjemahan ASCII yang setara untuk teks tanpa karakter >= U+0080 (`PyRegExp`); untuk teks lain V8 tidak bisa melompat ke literal setelah `\b` dan melambat pada kelas karakter besar. PHP (PCRE JIT) hampir tidak terpengaruh. Banjir 20.000 karakter (newline, spasi, kombinasi kata kunci, ASCII dan non-ASCII): terburuk 31 ms di JS, 6 ms di PHP; per aturan tidak ada yang melewati 150 ms.

## Batas yang diketahui

- Windows / `core.autocrlf=true`: hash di `pack.json` dan `integrity.json` adalah hash byte persis, jadi checkout dengan akhir baris CRLF membuat kedua mesin menolak paket (fail-closed). Pesan galatnya menyebut "CRLF" bila itulah penyebabnya; `.gitattributes` meminta `eol=lf`. Bila paket disalin lewat alat arsip yang mengubah akhir baris, hasilnya sama.
- Hash di paket menjamin berkas-berkasnya cocok satu sama lain (konsistensi), bukan bahwa paket itu asli: siapa pun yang dapat mengubah repo juga dapat menjalankan `tools/integrity.mjs`. Bila keaslian penting, catat sha256 `integrity.json` di tempat lain (pipeline rilis, konfigurasi penyebaran) dan bandingkan sebelum memuat.
- PHP: bila PCRE gagal (`pcre.backtrack_limit`, tumpukan JIT, rekursi), `inspect()` melempar `RuntimeException` dan tidak lagi menganggapnya "tidak cocok". Satu galat diulang sekali oleh interpreter PCRE karena penyebabnya JIT, bukan teksnya: tumpukan JIT PHP paling besar 192 KB, dan `fuzz.fmtstr` kehabisannya pada nilai ±64-100 KB berisi potongan berulang (Python dan V8 menjawabnya tanpa masalah; ditemukan `check_perf.py --large`; `cmdi.ps_enc` dulu juga, tetapi tidak lagi sejak ditulis ulang linear). Dengan cadangan itu nilai tersebut dijawab sampai ±262 KB (hasil sama dengan Python); di atas itu `pcre.recursion_limit` (100.000) menghentikan interpreter dan `RuntimeException` dilempar seperti sebelumnya (batas diketahui; `check_perf.py --large` mencatatnya dan menggagalkan temuan yang lebih kecil atau di aturan lain). Nilai sekitar satu juta karakter atau lebih (apa pun isinya, mis. `1` atau newline, bukan hanya whitespace) mencapai `pcre.backtrack_limit` pada aturan seperti `sqli.order_by` (`^\s*\d+...`, yang di Python linear: 36 ms pada 1 MB); 500.000 aman. JS: 1 juta newline sekitar 0,6 detik. Tangkap pengecualiannya dan tolak atau karantina permintaan itu; jangan perlakukan sebagai jinak.
- Biaya terburuk. Tidak ada aturan yang diketahui kuadratik. Tiga aturan v3 yang dulu kuadratik (`sqli.union`, `cmdi.ps_enc`, `traversal.rfi_script_url`: banyak titik awal yang masing-masing memindai sisa teks yang sama) ditulis ulang dengan token yang tidak boleh melewati titik awal berikutnya, ditambah satu cabang untuk kasus ketika titik awal berikutnya itu sendiri gagal, sehingga jawabannya sama persis dengan pola lama: 0 selisih pada 1 juta string per aturan yang disusun dari payload cocok (49-69% cocok) dan 0 selisih terhadap Python `re` di `check_rules.py`; korpus regresi tidak berubah satu jawaban pun. Teks terburuk lewat pipeline penuh (Node 22, PHP 8.3): 128 KB kini 33-40 ms di PHP dan 80-110 ms di JS (sebelumnya ±11-15 detik dan ±95 detik), 1 MB `cmdi.ps_enc` 280 ms di PHP tanpa galat JIT. Batas ukuran per nilai di hulu tetap disarankan (adapter Laravel: 8 KB) karena biaya linear tetap sebanding dengan ukuran. Batas PCRE (`pcre.backtrack_limit`, `pcre.recursion_limit`) sengaja tidak dinaikkan: keduanya bukan batas CPU.
- Celah yang diketahui (`ldapi.ldap_composite`): kurung `(` sesudah operator `|`, `&`, `!` wajib supaya teks wajar seperti `(&lang=en)` atau `fn(&buf=1)` tidak terbaca LDAP. Akibatnya payload `admin*)((|userPassword=*)` (operator tanpa kurung pembuka sendiri) hanya mendapat skor 3 dari `ldapi.ldap_break`, tidak lagi 6, dan tidak mencapai block@4. Tetap terdeteksi.
- `redirect.redir_scheme` berjalan pada view `n` yang tidak digerbang `redirectKey`, jadi `data:` di parameter apa pun terhitung redirect. Itu perilaku yang diwarisi dari v3; ubah di `classes/redirect.json` bila bukan maksudnya.

## Keamanan dan sitasi

- Kebijakan kerentanan: [SECURITY.md](SECURITY.md)
- Sitasi: [CITATION.cff](CITATION.cff)

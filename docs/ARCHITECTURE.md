# Arsitektur: di mana memperbaiki apa

Dokumen ini adalah peta. Tiap modul punya satu tugas, satu tes (atau lebih) yang membuktikannya, dan, bila ada
referensi Python, satu alat yang membandingkannya dengan referensi itu. `python3 -I tools/check_layout.py`
memeriksa bahwa peta ini lengkap dan tidak menunjuk berkas yang tidak ada; CI menjalankannya.

Istilah: **referensi** = `deteksi_luas_v3.py` + `contoh.py` (Python). **Mesin** = engine JS atau PHP.
Bagian `request/` (katalog OpenAPI, observasi HAR/paramlog) hanya ada di JS dan **tidak punya referensi Python**;
spesifikasinya adalah tesnya.

## 1. Satu pemeriksaan dari ujung ke ujung

```
inspect(param, value)
  v3/views.js     buildViews: pecah "param\x1fvalue" di \x1f pertama; bangun view r n h j k g
    v3/norm.js      norm()            <- contoh.py: \xNN, unquote_plus x3, komentar, spasi, lower
      py/urlquote.js   unquote_plus   <- urllib.parse
      py/lower.js      str.lower()    <- tabel dari tools/gen_pydata.py (py/data.js)
    py/html.js      html.unescape     <- html (WHATWG)
    py/strip.js     str.strip()       <- untuk gerbang redirect
    v3/unwrap.js    _unwrap           <- ${lower:x}, ${a:b-x}
  v3/score.js     scoreClasses: tiap aturan di pack menguji view-nya (rule.rx.test); inspect/classify memilih
                  skor tertinggi, imbang -> kelas paling awal, dan hanya bila skor >= ambang
pack (dimuat sekali):
  pack/load.js    integrity.json -> pack.json -> tiap berkas kelas (hash dari pack.json) -> aturan terkompilasi
    pack/integrity.js  kunci hash, path aman (realpath), byte yang di-hash = byte yang diurai
    pack/validate.js   bentuk pack.json dan berkas kelas (kontrak schema/*.schema.json)
    py/dialect.js      teks pola Python re -> RegExp JS yang cocok sama persis (\w \d \s \b . $)
```

PHP identik, dengan nama modul PHP (`engines/php/src/...`); `Inspector.php` hanya fasad.

## 2. Fungsi referensi -> modul -> bukti

| Fungsi referensi | JS | PHP | Tes | Alat pembanding |
|---|---|---|---|---|
| `str.lower()` | `engines/js/src/py/lower.js` | `engines/php/src/Py/Lower.php` | `engines/js/test/internals.test.js` | `tools/check_pytables.py` (lower) |
| `str.strip()` | `engines/js/src/py/strip.js` | `engines/php/src/Py/Strip.php` | `engines/js/test/py-strip.test.js` | `tools/check_pytables.py` (strip) |
| `urllib.parse.unquote_plus` | `engines/js/src/py/urlquote.js` | `engines/php/src/Py/UrlQuote.php` | `engines/js/test/py-urlquote.test.js` | `tools/check_pytables.py` (unquote) |
| `html.unescape` | `engines/js/src/py/html.js` | `engines/php/src/Py/Html.php` | `engines/js/test/internals.test.js` | `tools/check_pytables.py` (unescape) |
| tabel `\w \d \s`, lower, entitas | `engines/js/src/py/data.js` (dibangkitkan) | `engines/php/src/Py/Data.php` (dibangkitkan) | `engines/js/test/pytables.test.js` | `tools/gen_pydata.py` (CI: diff), `tools/check_pytables.py` |
| dialek `re` | `engines/js/src/py/dialect.js` | `engines/php/src/Py/Dialect.php`, `engines/php/src/Py/Preg.php` | `engines/js/test/pydialect.test.js`, `engines/php/test/dialect.php` | `tools/check_pytables.py` (match), `tools/check_rules.py`, `tools/check_dialect.py` |
| byte bukan UTF-8 | (string JS) | `engines/php/src/Py/Utf8.php` | `engines/php/test/raw.php` | |
| galat PCRE bukan "tidak cocok"; tumpukan JIT habis -> ulang dengan interpreter | (regex JS tidak punya galat ini) | `engines/php/src/Py/Preg.php` | `engines/php/test/pcre.php` | `tools/check_perf.py --large` |
| `norm()` (contoh.py) | `engines/js/src/v3/norm.js` | `engines/php/src/V3/Norm.php` | `engines/js/test/internals.test.js`, `engines/js/test/regress.test.js` | `tools/check_pytables.py` (norm), `tools/engine_norm.py` |
| `_unwrap()` | `engines/js/src/v3/unwrap.js` | `engines/php/src/V3/Unwrap.php` | `engines/js/test/v3-unwrap.test.js`, `engines/php/test/unwrap.php` | `tools/check_v3.py` |
| view di `score_classes()` | `engines/js/src/v3/views.js` | `engines/php/src/V3/Views.php` | `engines/js/test/internals.test.js` | `tools/check_v3.py` |
| `score_classes/classify/classify_kv` | `engines/js/src/v3/score.js` | `engines/php/src/V3/Score.php` | `engines/js/test/v3-score.test.js`, `engines/js/test/v3oracle.test.js`, `engines/php/test/v3oracle.php` | `tools/check_v3.py`, `tools/check_rules.py` |
| 159 aturan = pola v3 | `classes/*.json`, `pack.json` | sama | `engines/js/test/parity.test.js`, `engines/js/test/rewrites.test.js` | `tools/check_parity.py` (dengan v3, dan `--manifest` tanpa v3 terhadap `fixtures/v3-rules.json`), `tools/check_rewrites.py`, `tools/export_rules.py` |
| API publik (`classify`, `inspect`, `scoreClasses`, `loadPack`, katalog) | `engines/js/src/index.js` | `engines/php/src/Inspector.php` | `engines/js/test/inspect.test.js`, `engines/php/test/inspect.php` | `tools/check_v3.py` |
| JS dan PHP sama | | | `engines/js/test/crossengine.test.js` | |
| JS dan PHP tidak melambat pada masukan jahat | | | `engines/js/test/engine-linear.test.js`, `engines/php/test/linear.php` | `tools/check_perf.py` |

## 3. Pemuat paket (tanpa referensi Python; kontraknya skema dan daftar pack rusak)

| Tugas | JS | PHP |
|---|---|---|
| kunci hash, path aman, symlink | `engines/js/src/pack/integrity.js` | `engines/php/src/Pack/Integrity.php` |
| bentuk `pack.json` dan berkas kelas | `engines/js/src/pack/validate.js` | `engines/php/src/Pack/Validator.php` |
| memuat dan mengompilasi | `engines/js/src/pack/load.js` | `engines/php/src/Pack/Loader.php` |

Bukti: `fixtures/bad-packs.json` (113 pack rusak atau sengaja valid, satu daftar untuk dua mesin) dijalankan oleh
`engines/js/test/pack-bad.test.js` dan `engines/php/test/badpacks.php`; `engines/js/test/pack-load.test.js`,
`engines/js/test/pack-validate.test.js` dan `engines/php/test/schema.php` menjaga konstanta kode tidak menyimpang dari
`schema/rule-pack.schema.json` dan `schema/class-file.schema.json`; `tools/check_schema.py` membandingkan skema
dengan daftar itu (skema menolak apa yang ditolak mesin pada hal yang bisa ia nyatakan).

## 4. `request/` (JS saja): katalog dan observasi

| Modul | Tugas | Tes |
|---|---|---|
| `engines/js/src/request/target.js` | `"/a?x=1"` atau URL absolut -> path dan query | `engines/js/test/request-target.test.js` |
| `engines/js/src/request/body.js` | query/form/JSON -> pasangan (nama, nilai); `[*]`, `$`, dekode `unquote_plus` | `engines/js/test/request-body.test.js` |
| `engines/js/src/request/observe.js` | rekaman paramlog / entri HAR -> observasi | `engines/js/test/request-observe.test.js`, `engines/js/test/catalog.test.js` |
| `engines/js/src/request/segment.js` | satu segmen `{a}.{b}` -> pencocok linear | `engines/js/test/request-segment.test.js` |
| `engines/js/src/request/template.js` | template path -> skor dan tangkapan; peringkat unik/ambigu | `engines/js/test/request-template.test.js` |
| `engines/js/src/request/refs.js` | `$ref` lokal (OpenAPI 3 dan Swagger 2) | `engines/js/test/request-refs.test.js` |
| `engines/js/src/request/openapi.js` | dokumen -> katalog; `servers`/`basePath`, `securitySchemes`, validasi bentuk | `engines/js/test/request-openapi.test.js` |
| `engines/js/src/request/schema.js` | apakah `items[*].sku` ada di skema body (allOf, oneOf, rekursi, kedalaman) | `engines/js/test/request-schema.test.js` |
| `engines/js/src/request/catalog.js` | observasi -> documented / undocumented / allowed / unknown | `engines/js/test/request-catalog.test.js`, `engines/js/test/catalog.test.js` |

Fixture: `fixtures/catalog/openapi3.json`, `fixtures/catalog/swagger2.json`, `fixtures/catalog/sample.har.json`,
`fixtures/catalog/paramlog.json`.

Hasil `matchCatalog`: `documented` (ada di spesifikasi), `allowed` (tidak tercatat tetapi skema tidak melarang),
`undocumented` (tidak ada dan dilarang, atau path/metode/jenis konten tidak ada), `unknown` (tidak bisa dipastikan:
`$ref` rusak, pola, terlalu dalam, path ambigu, nama "$").

## 5. Kalau X salah, ubah di sini

| Gejala | Ubah | Jalankan |
|---|---|---|
| Label akhir beda dari v3 untuk satu masukan | cari modul dengan `node engines/js/probe/explain.mjs` (atau `php engines/php/probe/explain.php`) yang menampilkan view dan aturan yang menyala | `python3 -I tools/check_v3.py` |
| Satu aturan menyala/tidak menyala beda dari Python | `engines/js/src/py/dialect.js` + `engines/php/src/Py/Dialect.php` (terjemahan), atau `tools/rewrites.py` (pola yang ditulis ulang) | `python3 -I tools/check_rules.py`, `python3 -I tools/check_rewrites.py` |
| Huruf besar/kecil, `\w`, entitas HTML beda di karakter tertentu | bangun ulang tabel: `python3 -I tools/gen_pydata.py` (dengan Python yang menjalankan v3) | `python3 -I tools/check_pytables.py` |
| `%XX` atau `\xNN` atau komentar `/*! */` salah | `engines/js/src/v3/norm.js` dan `engines/php/src/V3/Norm.php` (kedua-duanya) | `python3 -I tools/check_pytables.py` (norm), `engines/js/test/internals.test.js` |
| Kunci parameter/nilai tertukar, gerbang redirect salah | `engines/js/src/v3/views.js`, `engines/php/src/V3/Views.php` | `engines/js/test/internals.test.js`, `tools/check_v3.py` |
| Pemenang kelas atau ambang salah | `engines/js/src/v3/score.js`, `engines/php/src/V3/Score.php` | `engines/js/test/v3-score.test.js` |
| Pack ditolak/diterima padahal tidak seharusnya | `engines/js/src/pack/validate.js` + `engines/php/src/Pack/Validator.php`; tambah kasus di `fixtures/bad-packs.json` dulu | `npm test`, `composer test`, `python3 -I tools/check_schema.py` |
| Hash tidak cocok setelah mengubah fixture/kelas/skema | `python3 -I tools/integrity.py` (menolak mengunci berkas CRLF, menulis LF di semua OS) | `engines/js/test/pack-load.test.js`, `engines/js/test/tools-integrity.test.js` |
| Hash tidak cocok di checkout Windows (`core.autocrlf`) | `.gitattributes` (`eol=lf`); pesan galat kedua mesin menyebut CRLF bila itu penyebabnya | `fixtures/bad-packs.json` (kasus "CRLF"), `engines/js/test/pack-bad.test.js` |
| Aturan di v3 berubah | ekspor ulang: `python3 -I tools/export_rules.py` lalu `tools/integrity.py` | `tools/check_parity.py`, `tools/check_v3.py --record` |
| Engine melambat pada masukan jahat | cari aturan lewat `python3 -I tools/check_perf.py`; bila di norm/views, lihat `engines/js/test/engine-linear.test.js` dan `engines/php/test/linear.php` | sama |
| Katalog menyebut parameter yang terdokumentasi sebagai `undocumented` | `engines/js/src/request/openapi.js` (parameter, `servers`, keamanan) atau `engines/js/src/request/catalog.js` (pencocokan) | `engines/js/test/request-openapi.test.js` |
| Field body salah diklasifikasi (documented/allowed/undocumented) | `engines/js/src/request/schema.js` | `engines/js/test/request-schema.test.js` |
| Path tidak cocok dengan template yang benar | `engines/js/src/request/template.js` atau `engines/js/src/request/segment.js` | `engines/js/test/request-template.test.js`, `engines/js/test/request-segment.test.js` |
| Query/form/JSON menghasilkan nama atau nilai yang salah | `engines/js/src/request/body.js` atau `engines/js/src/request/target.js` | `engines/js/test/request-body.test.js`, `engines/js/test/request-target.test.js` |
| Peta ini sendiri tidak lengkap | `docs/ARCHITECTURE.md` | `python3 -I tools/check_layout.py` |

## 6. Alat

| Alat | Membuktikan | Lama |
|---|---|---|
| `tools/check_v3.py` | kelas, skor, family, dan daftar aturan yang menyala = v3 asli, JS dan PHP, puluhan ribu masukan, dan tiap dari 159 aturan menyala >= 3 kali (kasus terarah dari `tools/rulegen.py`); `--record` memperbarui `fixtures/v3-oracle.json` (n=12000) | menit |
| `tools/check_rules.py` | tiap aturan sendirian = `rx.search` Python, 1,04 juta string dari `tools/rulegen.py`; `--manifest` memakai pola dari `fixtures/v3-rules.json` sehingga bisa jalan di CI tanpa v3 | menit |
| `tools/check_dialect.py` | 83 konstruksi `re` di luar pola v3 x ~12.000 string: tiap konstruksi menjawab sama dengan Python atau ditolak mesin, tidak pernah beda diam-diam; konstruksi yang PCRE/V8 baca lain (`(?i)`, `\\Z`, `{,n}`, ...) wajib ditolak | detik |
| `tools/check_pytables.py` | tabel dan dialek, `lower`, `strip`, `unquote`, `unescape`, `norm`, `\w \d \s . $ \b` untuk semua titik kode (`--quick` untuk cepat) | menit |
| `tools/check_rewrites.py` | tiap penulisan ulang di `tools/rewrites.py` setara dengan pola v3 | detik |
| `tools/check_parity.py` | `pack.json` dan kelas = struktur v3 (urutan, id, family, bobot, view, flag, ambang, pola); `--manifest` membandingkan dengan salinan terkunci `fixtures/v3-rules.json` (CI, tanpa v3), tanpa flag dengan v3 juga memastikan salinan itu tidak basi, `--record` merekam ulang salinan | detik |
| `tools/check_perf.py` | tidak ada aturan yang lebih lambat dari linear pada bentuk yang dicoba (selain tiga warisan v3 yang dicatat: `sqli.union`, `cmdi.ps_enc`, `traversal.rfi_script_url`); keluarga bentuk `potongan*n + penutup` menemukannya, `--self-test` menjaganya; median 3 putaran (5 untuk pembanding Python), batch kecil, bentuk masukan deterministik; `--self-test` (tanpa v3) menjaga dua hal terakhir; `--large` 131 KB sampai 1 MB, teks yang membuat mesin melempar galat jadi temuan (batas yang diketahui dicatat); `--manifest` tanpa v3 | menit |
| `tools/check_schema.py` | skema JSON sejalan dengan mesin dan `fixtures/bad-packs.json` | detik |
| `tools/check_layout.py` | peta di dokumen ini lengkap; setiap rujukan "Proven by" menunjuk berkas yang ada | detik |
| `tools/export_rules.py`, `tools/integrity.py`, `tools/gen_pydata.py` | pembangkit (bukan pemeriksa): aturan dari v3, hash, tabel | detik |
| `tools/v3rules.py` | bukan pemeriksa: membaca, menulis, dan mengompilasi salinan terkunci aturan v3 (`fixtures/v3-rules.json`) untuk `check_parity.py` dan `check_rules.py` | detik |

## 7. Alur perubahan

1. **Ubah modul `v3/` atau `py/`**: ubah JS dan PHP bersama; jalankan `tools/check_pytables.py --quick`, `tools/check_v3.py`,
   `npm test`, `composer test`.
2. **Ubah aturan (pola, bobot, view)**: ubah di v3, `tools/export_rules.py`, `tools/check_parity.py <folder_v3> --record`
   (merekam ulang `fixtures/v3-rules.json`; tanpa langkah ini `check_parity.py --manifest` di CI menolak perubahan),
   `tools/check_rules.py`, `tools/check_v3.py <folder_v3> --record` (memakai n=12000; kasus terarah dibuat ulang),
   `tools/integrity.py` lagi. Mengubah pack tanpa mengubah v3 dan salinannya sengaja gagal di CI.
3. **Ubah pemuat paket**: tambah kasus di `fixtures/bad-packs.json` dulu (dengan anotasi `schema`), lalu ubah dua mesin;
   `npm test`, `composer test`, `tools/check_schema.py`.
4. **Ubah `request/`**: tulis tes yang gagal di berkas tes modul itu dulu; tidak ada referensi Python yang mengoreksi Anda.

## 8. Yang tidak dijamin

- `request/` tidak dibandingkan dengan apa pun selain tesnya. Cakupan skema: `$ref` lokal, `allOf`, `oneOf`/`anyOf`, `items`,
  `properties`, `additionalProperties`, `patternProperties` (hasil `unknown`); tidak ada `not`, `if/then/else`, `discriminator`,
  `$ref` ke berkas lain, `multipart/form-data`, gaya query `form`/`explode` untuk objek, `name[]` gaya PHP.
- Kedalaman nama bidang di atas 64 (`schema.js`: `MAX_DEPTH`) dijawab `unknown/depth`.
- Tabel Python dibuat dari 3.13 / Unicode 15.1; Python lain dengan Unicode berbeda membuat `check_pytables.py` berhenti dengan status 3.
- Pola v3 yang kuadratik tetap kuadratik di mesin (`sqli.union`, `cmdi.ps_enc`, `traversal.rfi_script_url`): dicatat oleh `tools/check_perf.py`, bukan diubah (memperbaikinya berarti membatasi jarak pindai, yaitu mengubah semantik: pekerjaan audit v3.1). Angka biaya dan batas ukuran per nilai yang disarankan ada di README ("Batas yang diketahui") dan `docs/COVERAGE.md` bagian 5.

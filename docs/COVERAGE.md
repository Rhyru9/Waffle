# Apa yang dibuktikan, di mana, dan apa yang tidak

Dokumen ini menjawab satu pertanyaan: kalau sesuatu di paket bergeser, gerbang mana yang berbunyi, dan di mana gerbang itu berjalan.
Peta modul ada di [`ARCHITECTURE.md`](ARCHITECTURE.md); di sini hanya rantai bukti dan batasnya.

## 1. Rantai bukti

```
pack.json + classes/*.json                  sumber kebenaran aturan (kunci ke detektor v3 dilepas 2 Des 2026)
        │  integrity.json / hash di pack.json     berkas runtime cocok satu sama lain (tools/integrity.mjs, --check di CI)
        │  integrity.test.json                    korpus uji dikunci di repo, diverifikasi CI (bukan runtime)
        ▼
fixtures/vectors/<kelas>.json                  kontrak tiap aturan: fires (tiap aturan menyala pada sampelnya; tiap aturan
        │                                   punya >= 1), detect (serangan nyata -> kelas), benign (nilai wajar < ambang)
        │  rule-vectors.test.js, vectors.php  (CI, JS dan PHP)
        ▼
mesin JS dan PHP                            dialek Python re diterjemahkan saat memuat
        │  fixtures/regression.json     (CI)      4.597 kasus; jawaban direkam dari JS (tools/record-regression.mjs),
        │                                         PHP wajib sama persis; tiap aturan menyala >= 3 kali
        │  crossengine.test.js          (CI)      JS == PHP pada korpus lain
        │  check_rules.py               (CI, Py)  tiap aturan sendirian == Python re pada teks polanya sendiri
        │  check_dialect.py, check_pytables.py (CI, Py)  konstruksi regex dan tabel Unicode == Python, atau ditolak
        ▼
data nyata                                  shadow/eval-rules.mjs: CSIC 2010, belahan dev untuk analisis, test untuk angka
```

Yang berubah dari revisi 4.x: dulu pack dikunci sama persis dengan `deteksi_luas_v3.py` (salinan `fixtures/v3-rules.json`,
oracle `fixtures/v3-oracle.json`, `check_parity.py`, `check_v3.py`), sehingga memperbaiki satu aturan pun gagal di CI. Kini aturan
boleh berubah; yang dijamin adalah (1) JS dan PHP memberi jawaban identik, (2) setiap perubahan jawaban terlihat sebagai selisih
`fixtures/regression.json` yang harus direkam ulang dengan sengaja, dan (3) tiap aturan memenuhi kontraknya di `fixtures/vectors/<kelas>.json`.
Masukan oracle lama dipertahankan sebagai korpus beku (input yang aneh-aneh: entitas, `\xNN`, spasi dan huruf Unicode, CRLF,
nama parameter ganjil) karena nilainya sebagai korpus lintas-mesin tetap ada; jawabannya kini jawaban paket, bukan jawaban v3.

## 2. Di mana tiap gerbang berjalan

| Gerbang | CI | Butuh Python |
|---|---|---|
| `npm test` (Node 20 dan 22), `composer test` (PHP 8.2) | ya | tidak (tes tabel Python di-skip bila tidak ada) |
| `node tools/integrity.mjs --check` | ya | tidak |
| `node tools/record-regression.mjs --check` | ya | tidak |
| `check_rules.py --per-rule 1000` | ya | ya |
| `check_dialect.py`, `check_pytables.py`, `gen_pydata.py` (diff) | ya | ya |
| `check_layout.py`, `check_schema.py`, `check_perf.py --self-test` | ya | ya |
| `check_perf.py`, `check_perf.py --large` | tidak (butuh waktu) | ya |
| `shadow/eval-rules.mjs` (recall/FPR CSIC) | tidak (data tidak di repo paket) | tidak |

## 3. Yang dijaga dan bagaimana ketahuan

| Kerusakan | Gerbang yang gagal |
|---|---|
| bobot, view, atau teks pola satu aturan bergeser tanpa direkam ulang | `regression.test.js`, `regression.php`, `record-regression.mjs --check` (selisih jawaban); aturan berhenti menyala pada sampelnya: `rule-vectors.test.js`, `vectors.php` |
| hash runtime tidak diperbarui setelah mengubah berkas | kedua mesin menolak memuat; `integrity.mjs --check` |
| hash korpus uji tidak diperbarui | `integrity.mjs --check` (manifest uji), bukan loader runtime |
| aturan ditambah tanpa sampel | `rule-vectors.test.js`, `vectors.php` (tiap aturan wajib punya `fires`), `record-regression.mjs` (menyala < 3 kali) |
| aturan dibuang | `pack-load.test.js` (jumlah aturan tidak boleh turun tanpa keputusan), selisih regresi |
| aturan baru membuat nilai wajar ditandai | `benign` di `fixtures/vectors/<kelas>.json`; FPR di `shadow/eval-rules.mjs` |
| ambang diubah | selisih regresi, `pack-load.test.js` |
| JS dan PHP menjawab beda | `regression.php` (jawaban direkam dari JS), `crossengine.test.js`, `check_rules.py` |
| `_unwrap` berhenti di 3 atau 5 putaran, bukan 4 | `v3-unwrap.test.js`, `engines/php/test/unwrap.php` |
| galat PCRE di PHP dianggap "tidak cocok" | `engines/php/test/pcre.php` (Preg dan Score) |
| cadangan JIT dihapus, atau lupa mengembalikan `pcre.jit` | `engines/php/test/pcre.php` |
| PHP menerima `(?i)`, `\Z`, `{,n}` | `engines/php/test/dialect.php`, `check_dialect.py` |
| paket di-checkout dengan CRLF | kedua mesin menolak dengan pesan "CRLF"; `tools/integrity.mjs` menolak mengunci |

## 4. Yang TIDAK dibuktikan (jujur)

- **Kebenaran deteksi.** Jawaban terekam menjamin konsistensi, bukan bahwa aturan benar. Kebenaran hanya sejauh `fixtures/vectors/<kelas>.json` (sampel yang ditulis tangan) dan pengukuran pada CSIC 2010 (data 2010, satu aplikasi e-commerce; FPR 0% di sana bukan jaminan untuk trafik lain).
- **Kasus "tidak menyala".** Daftar `benign` (85 nilai) dan normal CSIC adalah satu-satunya bukti negatif; nilai wajar yang belum terbayangkan bisa ditandai (contoh yang diketahui: teks dokumentasi yang memuat `../` ditandai `traversal`).
- **Konstruksi regex di luar daftar.** `check_dialect.py` menguji 83 konstruksi. Konstruksi lain dari Python `re` tidak dicek; menambahkannya ke `PATTERNS` adalah cara menutupnya. Yang ditolak penerjemah (flag di dalam pola, `\Z`, `{,n}`, `\B`, `[]...` dengan `]` pertama) gagal saat memuat, bukan salah diam-diam.
- **Keaslian.** Hash di `pack.json` dan `integrity.json` menjamin berkas-berkas runtime cocok satu sama lain, bukan bahwa paket itu yang dirilis: siapa pun yang dapat mengubah repo dapat menjalankan `tools/integrity.mjs`. Untuk keaslian, catat sha256 `integrity.json` (manifest runtime) di luar repo (pipeline rilis, konfigurasi penyebaran) dan cocokkan sebelum memuat. `integrity.test.json` hanya ada di repo.
- **Korpus uji.** Sejak v0.2.0, `integrity.json` hanya mengunci berkas runtime yang ikut dist. Korpus uji (`fixtures/regression.json`, `fixtures/vectors/*`, `fixtures/catalog/*`) dikunci `integrity.test.json` dan diverifikasi `integrity.mjs --check` di CI, bukan saat runtime. Jaminan "oracle tidak berubah diam-diam" tetap ada, tetapi pindah dari loader ke CI.
- **Versi dan platform.** CI: Linux saja; PHP 8.2 saja (lokal juga 8.3); Node 20 dan 22. PHP 8.4, macOS, dan Windows tidak diuji di CI. Windows dan `core.autocrlf` ditangani (`.gitattributes`, pesan galat, `integrity.mjs`), tetapi belum dijalankan di Windows sungguhan.
- **Unicode.** Tabel dibangkitkan dari Python 3.13 / Unicode 15.1. Python dengan Unicode lain membuat `check_pytables.py` keluar dengan status 3 dan tes tabel di-skip; itu berarti belum terbukti, bukan lulus.
- **Surrogat tunggal** (`\ud800` lepas) tidak masuk `check_pytables.py`. JS meneruskannya persis seperti Python (diuji, 0 selisih); PHP hanya menerima UTF-8 sah dan mengganti byte rusak dengan U+FFFD, jadi perilakunya belum terbukti sama.
- **Biaya waktu pipeline.** `check_perf.py` mengukur aturan satu per satu pada bentuk yang dibangkitkan, bukan seluruh pipeline dan bukan semua teks. Aturan baru (sejak 4.4) dicek `check_rules.py` tetapi belum dijalankan `check_perf.py --large`.

## 5. Batas ukuran yang terukur

Diukur dengan `check_perf.py` dan skrip skala di luar paket (Node 22, PHP 8.3 dengan PCRE 10.42; angka berubah menurut mesin):

| Hal | Hasil |
|---|---|
| Waktu per aturan sampai 32.000 karakter (standar, 16.258 bentuk) | tidak ada temuan yang khas mesin. Tiga aturan v3 yang kuadratik pada teks berakhiran karakter yang hampir melengkapi cocokan (`sqli.union`, `cmdi.ps_enc`, `traversal.rfi_script_url`) ditulis ulang linear di 0.1.0 (lihat "Biaya terburuk"); keluarga bentuk `potongan*n + penutup` tetap menjaga agar tidak kembali |
| Waktu per aturan sampai 1.048.576 karakter (`--large`) | hanya 4 bentuk per aturan (bukan keluarga di atas): JS terlama puluhan milidetik tanpa galat; PHP lihat baris berikut. Bentuk kuadratik tidak dicoba di sini karena akan melewati batas keras 2 detik |
| PHP, tumpukan JIT (maks 192 KB) | `fuzz.fmtstr` kehabisannya (`cmdi.ps_enc` dulu juga; setelah ditulis ulang, potongan berulang 1 MB dijawab dalam ±280 ms tanpa galat) pada ±64-100 KB potongan berulang; `Preg::matches` mengulang sekali dengan interpreter sehingga dijawab sampai ±262 KB; di atasnya `pcre.recursion_limit` (100.000) melempar `RuntimeException` (batas yang diketahui). Python dan V8 menjawab bentuk yang sama sampai 1 MB tanpa galat (`--large`) |
| PHP, memori satu nilai ke pipeline penuh | dengan `memory_limit` 128M (bawaan CLI) praktis ±6-8 MB; `%XX` berulang memakai memori ±26x ukuran teks. Batasi ukuran badan permintaan di hulu |
| PHP, `pcre.backtrack_limit` | teks sekitar 1.000.000 karakter atau lebih, apa pun isinya (`1`, newline, spasi), mencapai batas pada `sqli.order_by` yang di Python linear (36 ms pada 1 MB); 500.000 aman (PCRE 10.42); galatnya `RuntimeException`, bukan "tidak cocok". Sengaja tidak dinaikkan (lihat di bawah) |
| Biaya terburuk, pipeline penuh, teks yang dulu menyalakan aturan kuadratik | lihat tabel di bawah |

Biaya terburuk sesudah penulisan ulang (milidetik, pipeline penuh `inspect`, teks terburuk per aturan; Node 22, PHP 8.3, Apple M1). Teks: `union select ` berulang + `'é`, `-powershell ` berulang + `?é`, `http://` berulang + `.é`:

| Teks | Mesin | 8 KB | 32 KB | 128 KB |
|---|---|---|---|---|
| `sqli.union` | JS / PHP | 29* / 2 | 24 / 9 | 96 / 35 |
| `cmdi.ps_enc` | JS / PHP | 5 / 2 | 20 / 8 | 81 / 33 |
| `traversal.rfi_script_url` | JS / PHP | 7 / 3 | 27 / 10 | 108 / 40 |

\* pengukuran pertama, termasuk pemanasan JIT V8. Linear: tiap penggandaan ukuran kira-kira dua kali lipat. Penulisan ulangnya: token tidak boleh melewati titik awal berikutnya (`(?:(?!awal)kelas)+`), ditambah satu cabang untuk kasus ketika titik awal berikutnya sendiri gagal (`http://x/http://.php`, `union select a union select from t`), sehingga jawabannya sama persis dengan pola lama (0 selisih pada 1 juta string per aturan; 0 selisih terhadap Python `re` di `check_rules.py`; korpus regresi tidak berubah).

Sebelum penulisan ulang (pola v3, dicatat untuk perbandingan):

| Teks | Mesin | 4 KB | 8 KB | 16 KB | 32 KB | 128 KB |
|---|---|---|---|---|---|---|
| `sqli.union`, non-ASCII | JS | 142 | 378 | 1.446 | 5.495 | ±95.000 |
| `sqli.union`, non-ASCII | PHP | 11 | 43 | 166 | 707 | ±11.000 |
| `sqli.union`, ASCII | JS / PHP | 6 / 1 | 3 / 6 | 10 / 24 | 37 / 95 | 594 / 1.641 |
| `cmdi.ps_enc` | JS / PHP | 2 / 2 | 6 / 9 | 24 / 36 | 93 / 143 | ±1.500 / ±15.000 |
| `traversal.rfi_script_url` (akhiran `.`) | JS / PHP | 1 / 2 | 6 / 8 | 20 / 33 | 75 / 129 | ±1.200 / ±2.000 |

Python v3 pada teks yang sama: `sqli.union` 0,49 s (ASCII) dan 0,83 s (non-ASCII) pada 32 KB. Kuadratik: tiap penggandaan ukuran kira-kira empat kali lipat. Batas ukuran per nilai di hulu (≤ 8 KB) dulu wajib karena ini; sekarang tetap disarankan karena biaya linear tetap sebanding dengan ukuran. JS memakai terjemahan penuh yang lebih lambat bila teks mengandung karakter non-ASCII (komentar di `engines/js/src/py/dialect.js`).

Batas PCRE di PHP sengaja tidak dinaikkan: `pcre.backtrack_limit` dan `pcre.recursion_limit` bukan batas CPU. Pada prototipe yang menaikkan keduanya, jawabannya benar sampai 8 MB (memori 19 MB), tetapi teks kuadratik `cmdi.ps_enc` 512 KB, yang di 4.2 ditolak dalam 26 ms, berjalan lebih dari 200 detik. Cadangan JIT di `Preg::matches` (4.2) dipertahankan dengan harga yang sama kecilnya: `cmdi.ps_enc` pada 64, 128, dan 256 KB di 4.1 ditolak dalam 1-5 ms, di 4.2 dijawab dalam 4,1, 14,9, dan 60 detik.

Semua galat PCRE di PHP berakhir sebagai `RuntimeException`, tidak pernah sebagai "tidak cocok". Pemanggil yang menangkapnya dan melanjutkan seolah
tidak ada temuan membuka celah: tolak atau karantina permintaan itu.

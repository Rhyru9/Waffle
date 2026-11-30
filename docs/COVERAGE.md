# Apa yang dibuktikan, di mana, dan apa yang tidak

Dokumen ini menjawab satu pertanyaan: kalau sesuatu di paket bergeser, gerbang mana yang berbunyi, dan di mana gerbang itu berjalan.
Peta modul ada di [`ARCHITECTURE.md`](ARCHITECTURE.md); di sini hanya rantai bukti dan batasnya.

## 1. Rantai bukti

```
deteksi_luas_v3.py (+ contoh.py)            sumber kebenaran; TIDAK diubah oleh paket ini
        │  check_parity.py <folder_v3>  (lokal)   salinan terkunci == v3 yang hidup (tidak bisa basi diam-diam)
        ▼
fixtures/v3-rules.json                      salinan 159 aturan: id, family, bobot, view, flag, teks pola, urutan, TAU, REDIRECT_KEY
        │  check_parity.py --manifest   (CI)      pack.json + classes/*.json == salinan (teks sama, atau padanan terdaftar)
        ▼
pack.json + classes/*.json                  yang dimuat kedua mesin
        │  check_rules.py --manifest    (CI)      tiap aturan sendirian: mesin JS dan PHP == Python re pada ±180.000 string (--per-rule 1000)
        │  check_dialect.py             (CI)      konstruksi regex di luar pola v3: sama dengan Python, atau ditolak
        │  check_pytables.py            (CI)      \w \d \s . $ \b, lower(), html.unescape(), norm() untuk semua titik kode
        ▼
engines/js, engines/php                     pipeline penuh: norm -> view -> aturan -> skor -> kelas
        │  fixtures/v3-oracle.json      (CI)      4.275 kasus dengan jawaban v3 (kelas, skor tiap kelas, aturan yang menyala)
        │  check_v3.py                  (lokal)   puluhan ribu kasus lawan v3 yang hidup
```

Karena salinan terkunci direkam dari v3 asli dan `check_parity.py <folder_v3>` memastikan salinan itu masih sama dengan v3, CI tanpa v3
tetap membandingkan paket dengan v3: mengubah bobot, view, atau pola satu aturan tanpa mengubah v3 DAN merekam ulang salinannya gagal di CI.
Sebelumnya (revisi 4.1) hanya oracle 4.000 kasus yang tersisa tanpa v3, dan oracle itu hanya menyalakan 102 dari 159 aturan.

## 2. Apa yang berjalan di mana

| Gerbang | CI (tanpa v3) | Lokal dengan v3 |
|---|---|---|
| `npm test` (Node 20 dan 22), `composer test` (PHP 8.2) | ya | ya (tes parity v3 tidak di-skip) |
| `check_parity.py --manifest` | ya | ya |
| `check_parity.py <folder_v3>`, `--record` | tidak | ya |
| `check_rules.py --manifest --per-rule 1000` | ya | ya |
| `check_rules.py <folder_v3>` (default 700 per aturan) | tidak | ya (sama hasilnya) |
| `check_dialect.py`, `check_pytables.py`, `check_rewrites.py`, `check_layout.py`, `check_schema.py` | ya | ya |
| `check_v3.py` (korpus penuh lawan v3) | tidak (oracle terekam menggantikannya) | ya |
| `check_perf.py --self-test` | ya | ya |
| `check_perf.py`, `check_perf.py --large` | tidak (butuh waktu; tidak ada v3) | ya (`--manifest` juga bisa tanpa v3) |

## 3. Yang dijaga dan bagaimana ketahuan

Setiap baris di bawah dikonfirmasi dengan menyuntikkan kerusakan itu ke salinan paket (mutation test, `tools/` tidak memuat skrip mutannya)
dan melihat gerbang mana yang gagal, tanpa v3 di sebelahnya:

| Kerusakan | Gerbang yang gagal tanpa v3 |
|---|---|
| bobot, view, atau teks pola satu aturan bergeser (lalu `integrity.py` dijalankan ulang) | `check_parity.py --manifest`; teks pola juga `check_rules.py --manifest` |
| aturan dibuang atau ditambah | `check_parity.py --manifest`, tes JS dan PHP (jumlah aturan) |
| ambang TAU diubah | `check_parity.py --manifest`, tes oracle |
| `_unwrap` berhenti di 3 atau 5 putaran, bukan 4 | `v3-unwrap.test.js`, `engines/php/test/unwrap.php` |
| galat PCRE di PHP dianggap "tidak cocok" | `engines/php/test/pcre.php` (Preg dan Score) |
| cadangan JIT dihapus, atau lupa mengembalikan `pcre.jit` | `engines/php/test/pcre.php` |
| PHP menerima `(?i)`, `\Z`, `{,n}` | `engines/php/test/dialect.php`, `check_dialect.py` |
| paket di-checkout dengan CRLF | kedua mesin menolak dengan pesan "CRLF"; `tools/integrity.py` menolak mengunci |
| fixture oracle direkam ulang dengan korpus kecil sehingga ada aturan tak tersentuh | tes oracle JS dan PHP (tiap aturan >= 3 kasus menyala) |

## 4. Yang TIDAK dibuktikan (jujur)

- **Konstruksi regex di luar daftar.** `check_dialect.py` menguji 83 konstruksi. Konstruksi lain dari Python `re` yang belum ada di daftar tidak dicek; menambahkannya ke `PATTERNS` adalah cara menutupnya. Yang ditolak penerjemah (flag di dalam pola, `\Z`, `{,n}`, `\B`, `[]...` dengan `]` pertama) gagal saat memuat, bukan salah diam-diam.
- **`norm()`, `_unwrap()`, pembentukan view, dan penjumlahan skor tidak punya salinan terkunci**, hanya perilaku: oracle (4.275 kasus), `check_pytables.py`, dan `check_v3.py` lokal. Regex `_unwrap` v3 dan konstanta di kode JS/PHP dijaga lewat kasus kedalaman 1 sampai 6, bukan lewat perbandingan teks.
- **Keaslian.** Hash di `pack.json` dan `integrity.json` menjamin berkas-berkas cocok satu sama lain, bukan bahwa paket itu yang dirilis: siapa pun yang dapat mengubah repo dapat menjalankan `tools/integrity.py`, dan salinan v3 ikut terkunci dengan cara yang sama. Untuk keaslian, catat sha256 `integrity.json` di luar repo (pipeline rilis, konfigurasi penyebaran) dan cocokkan sebelum memuat.
- **Versi dan platform.** CI: Linux saja; PHP 8.2 saja (lokal juga 8.3); Node 20 dan 22. PHP 8.4, macOS, dan Windows tidak diuji. Windows dan `core.autocrlf` ditangani (`.gitattributes`, pesan galat, `integrity.py`), tetapi belum dijalankan di Windows sungguhan.
- **Unicode.** Tabel dibangkitkan dari Python 3.13 / Unicode 15.1. Python v3 Anda dengan Unicode lain membuat `check_pytables.py` keluar dengan status 3 dan tes tabel di-skip; itu berarti belum terbukti, bukan lulus.
- **Surrogat tunggal** (`\ud800` lepas, mis. dari `json.loads`) tidak masuk `check_pytables.py`. JS meneruskannya persis seperti Python (diuji, 0 selisih); PHP hanya menerima UTF-8 sah dan mengganti byte rusak dengan U+FFFD, jadi perilakunya belum terbukti sama.
- **Biaya waktu pipeline.** `check_perf.py` mengukur aturan satu per satu pada bentuk yang dibangkitkan (16.258), bukan seluruh pipeline dan bukan semua teks: aturan kuadratik yang pemicunya belum terbayangkan tetap bisa lolos. Angka di bagian 5 diukur sekali pada satu mesin, bukan gerbang.
- **Kualitas deteksi.** Paket meniru v3, tidak lebih baik darinya. Kelemahan v3 (pola yang bisa dilewati, aturan yang tidak pernah menang, bobot) adalah pekerjaan audit v3.1, bukan bug mesin; paket akan menirunya sampai v3 berubah dan salinannya direkam ulang.
- **Kasus "tidak menyala".** Oracle menjamin tiap aturan menyala >= 3 kali, tetapi kasus yang SEHARUSNYA tidak menyala hanya datang dari korpus acak dan varian terarah.

## 5. Batas ukuran yang terukur

Diukur dengan `check_perf.py` dan skrip skala di luar paket (Node 22, PHP 8.3 dengan PCRE 10.42; angka berubah menurut mesin):

| Hal | Hasil |
|---|---|
| Waktu per aturan sampai 32.000 karakter (standar, 16.258 bentuk) | tidak ada temuan yang khas mesin; tiga aturan v3 kuadratik pada teks berakhiran karakter yang hampir melengkapi cocokan (`sqli.union`, `cmdi.ps_enc`, `traversal.rfi_script_url`), dicatat sebagai warisan. Sebelum 4.3 hanya satu yang terlihat dan klaim "tidak ada yang lebih lambat dari linear" di sini salah |
| Waktu per aturan sampai 1.048.576 karakter (`--large`) | hanya 4 bentuk per aturan (bukan keluarga di atas): JS terlama puluhan milidetik tanpa galat; PHP lihat baris berikut. Bentuk kuadratik tidak dicoba di sini karena akan melewati batas keras 2 detik |
| PHP, tumpukan JIT (maks 192 KB) | `cmdi.ps_enc` dan `fuzz.fmtstr` kehabisannya pada ±64-100 KB potongan berulang; `Preg::matches` mengulang sekali dengan interpreter sehingga dijawab sampai ±262 KB; di atasnya `pcre.recursion_limit` (100.000) melempar `RuntimeException` (batas yang diketahui). Python dan V8 menjawab bentuk yang sama sampai 1 MB tanpa galat (`--large`) |
| PHP, memori satu nilai ke pipeline penuh | dengan `memory_limit` 128M (bawaan CLI) praktis ±6-8 MB; `%XX` berulang memakai memori ±26x ukuran teks. Batasi ukuran badan permintaan di hulu |
| PHP, `pcre.backtrack_limit` | teks sekitar 1.000.000 karakter atau lebih, apa pun isinya (`1`, newline, spasi), mencapai batas pada `sqli.order_by` yang di Python linear (36 ms pada 1 MB); 500.000 aman (PCRE 10.42); galatnya `RuntimeException`, bukan "tidak cocok". Sengaja tidak dinaikkan (lihat di bawah) |
| Biaya terburuk, pipeline penuh, teks yang menyalakan aturan kuadratik | lihat tabel di bawah |

Biaya terburuk (milidetik, pipeline penuh, teks terburuk yang ditemukan per aturan; Node 22, PHP 8.3):

| Teks | Mesin | 4 KB | 8 KB | 16 KB | 32 KB | 128 KB |
|---|---|---|---|---|---|---|
| `sqli.union`, non-ASCII | JS | 142 | 378 | 1.446 | 5.495 | ±95.000 |
| `sqli.union`, non-ASCII | PHP | 11 | 43 | 166 | 707 | ±11.000 |
| `sqli.union`, ASCII | JS / PHP | 6 / 1 | 3 / 6 | 10 / 24 | 37 / 95 | 594 / 1.641 |
| `cmdi.ps_enc` | JS / PHP | 2 / 2 | 6 / 9 | 24 / 36 | 93 / 143 | ±1.500 / ±15.000 |
| `traversal.rfi_script_url` (akhiran `.`) | JS / PHP | 1 / 2 | 6 / 8 | 20 / 33 | 75 / 129 | ±1.200 / ±2.000 |

Python v3 pada teks yang sama: `sqli.union` 0,49 s (ASCII) dan 0,83 s (non-ASCII) pada 32 KB. Kuadratik: tiap penggandaan ukuran kira-kira empat kali lipat. Karena itu batas ukuran per nilai di hulu wajib; ≤ 8 KB per nilai menjaga terburuk di bawah ±0,4 detik di kedua mesin. JS memakai terjemahan penuh yang lebih lambat bila teks mengandung karakter non-ASCII (komentar di `engines/js/src/py/dialect.js`).

Batas PCRE di PHP sengaja tidak dinaikkan: `pcre.backtrack_limit` dan `pcre.recursion_limit` bukan batas CPU. Pada prototipe yang menaikkan keduanya, jawabannya benar sampai 8 MB (memori 19 MB), tetapi teks kuadratik `cmdi.ps_enc` 512 KB, yang di 4.2 ditolak dalam 26 ms, berjalan lebih dari 200 detik. Cadangan JIT di `Preg::matches` (4.2) dipertahankan dengan harga yang sama kecilnya: `cmdi.ps_enc` pada 64, 128, dan 256 KB di 4.1 ditolak dalam 1-5 ms, di 4.2 dijawab dalam 4,1, 14,9, dan 60 detik.

Semua galat PCRE di PHP berakhir sebagai `RuntimeException`, tidak pernah sebagai "tidak cocok". Pemanggil yang menangkapnya dan melanjutkan seolah
tidak ada temuan membuka celah: tolak atau karantina permintaan itu.

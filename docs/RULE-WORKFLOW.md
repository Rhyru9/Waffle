# Alur perubahan aturan

Satu perubahan = satu commit atomik. Hash di `pack.json`, `integrity.json` (runtime), dan `integrity.test.json`
(korpus uji) mengunci kelas, vektor, dan rekaman regresi sekaligus, jadi commit yang setengah jadi tidak akan lulus
`integrity --check`. Alur ini dipakai sepanjang Fase 2 dan
menangkap tiga cacat yang lolos dari tes biasa (lihat "Pelajaran" di bawah).

## Urutan kerja

1. **Tulis bukti dulu.** Di `fixtures/vectors/<kelas>.json`:
   - `fires`: sampel yang wajib menyalakan aturan itu (cukup dua; `record-regression` menambah mutasinya),
   - `benign`: teks wajar yang tidak boleh terdeteksi sama sekali (bukan "di bawah ambang"; kalau sudah ditandai aturan
     lain, pindahkan ke `fixtures/inspect.json` dengan `expect` kelas yang sebenarnya).
   Contoh diambil dari split **dev** (`corpus/harvest.mjs`), tidak pernah dari test.
2. **Ubah aturan** di `classes/<kelas>.json`. Jangan menyunting `pack.json`, `integrity.json`, `integrity.test.json`, atau `regression.json` dengan tangan.
3. **Bangkitkan berkas turunan**, berurutan:
   `node tools/integrity.mjs` -> `node tools/record-regression.mjs` -> `node tools/integrity.mjs`
4. **Baca diff regresi sebelum menerimanya.** `record-regression` mencetak jawaban lama dan baru. Kelompokkan:
   skor naik, pemenang bergeser, baru terdeteksi, **skor turun atau deteksi hilang**, lainnya. Deteksi hilang harus
   dijelaskan satu per satu di pesan commit atau perubahan dibatalkan.
5. **Ukur FP dan recall pada korpus** (dari akar proyek):
   ```
   node corpus/eval.mjs --split dev --per-rule --baseline corpus/results/perrule-dev.json
   ```
   Exit 1 bila FP total, FP@4, atau FP satu aturan naik. Setelah perubahan diterima, simpan baseline baru dengan
   `--out corpus/results/perrule-dev.json`. Split **test** hanya untuk angka akhir.
6. **Jalankan semua pemeriksaan** dengan Python >= 3.9 yang tabel Unicode-nya cocok (bawaan proyek: 3.13), supaya
   `pytables` tidak di-skip:
   ```
   node tools/integrity.mjs --check && node tools/record-regression.mjs --check
   npm test && composer test
   python3 -I tools/check_dialect.py && python3 -I tools/check_rules.py
   python3 -I tools/check_layout.py && python3 -I tools/check_schema.py
   python3 -I tools/check_perf.py       # jalankan sendirian: pengukuran waktu tidak boleh berbagi CPU
   ```
   Aturan baru atau yang diubah juga lewat `(cd shadow && node eval-rules.mjs --split dev)`.
7. **Commit.** Format `jenis(ruang): ringkasan`, jenis = `feat` (aturan atau kelas baru), `fix` (kurangi FP atau salah
   label), `test`, `docs`, `chore`. Badan pesan memuat: alasan, bukti (angka eval dev sebelum -> sesudah, FP per aturan),
   ekspektasi `inspect.json` yang diubah beserta alasannya, jawaban regresi yang hilang atau turun, dan celah yang diketahui.
   Jangan commit angka yang belum diukur pada keadaan akhir.

## Syarat setiap aturan

- Hasil sama di Python, JS, dan PHP (`check_rules`, `check_dialect`).
- Linear pada masukan jahat sampai 1 MB (`check_perf`). Rentang dengan batas tetap (`{0,300}`) masih bisa lambat bila
  tiap titik awal memindai ulang wilayah yang sama: larang rentang melewati titik awal berikutnya.
- Ada contoh yang wajib menyala dan contoh wajar yang tidak boleh terdeteksi.
- Bobot >= 3 sendirian sudah mendeteksi; hanya bobot 4 yang memblokir sendirian pada ambang bawaan. Beri bobot 4 hanya
  pada pola yang spesifik dan sudah diuji terhadap korpus near-miss.
- Tidak menambah FP di korpus wajar, near-miss, maupun CSIC.

## Pelajaran dari Fase 2 (jangan diulang)

- **Satu sigil bukan sinyal.** `%{` + `[#(@]` membuat placeholder i18n (`%{#total}`, `Hello %{@name}!`) naik ke skor
  blokir; `(&` tanpa kurung membuat `fn(&buf=1)` terbaca LDAP. Wajibkan struktur lengkap (operator **dan** operand),
  seperti `libinjection` yang menolak `or 1=1` tanpa kutip karena terlalu umum.
- **Korpus yang tidak memuat token pemicu tidak membuktikan apa pun.** Korpus wajar dev tidak punya satu pun `%{`, jadi
  `codei.ognl` tampak bersih. Tambahkan near-miss (`corpus/nearmiss.mjs`) sebelum menerima aturan berbobot >= 3.
- **Nilai null di `inspect.json` bisa menyembunyikan tujuan tes.** Bila perubahan membuat kasus `null` menjadi terdeteksi,
  periksa tujuan aslinya dan tambahkan pasangan yang membedakan (mis. komentar versi tertutup vs tidak tertutup).
- **Temuan yang hanya ditandai tidak boleh menambah reputasi penuh** (`reputation.flag_points`): beberapa request wajar
  yang kebetulan skor 3 cukup untuk mem-ban pengguna asli.

## Korpus (di luar repo ini, `corpus/`)

| Berkas | Isi |
|---|---|
| `attacks.jsonl`, `benign.jsonl` | `build.mjs`: PayloadsAllTheThings, SecLists, CSIC 2010 |
| `fuzzdata.jsonl` | daftar fuzzing yang bukan trafik wajar (null byte, angka 256+ digit); tidak dihitung |
| `nearmiss.jsonl` | `nearmiss.mjs`: nilai wajar yang memuat token pemicu; `nearmiss/ambiguous` = nilai yang jujur mirip serangan |
| `results/perrule-dev.json` | baseline FP per aturan untuk `--baseline` |

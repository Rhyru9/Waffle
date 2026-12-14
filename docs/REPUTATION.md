<sub>[Waffle](../README.en.md) › [Documentation](README.md) › Kalibrasi reputasi</sub>

# Kalibrasi reputasi & ban

Dokumen ini menjelaskan model reputasi yang **benar-benar berjalan** di adapter Laravel, angka
ambangnya, dan cara mengalibrasi bila field bersintaks (kode, log, markdown) memicu poin.

<p align="center">
<img src="screenshots/bans-id.webp" alt="Halaman Ban IP" width="820"><br>
<sub>Halaman Ban IP: ban otomatis dari reputasi berdampingan dengan ban manual.</sub>
</p>

## Model (dari kode, bukan asumsi)

- Poin per request (`adapters/laravel/src/Firewall.php`, blok `$points`):
  - skor ≥ `block_threshold` → poin = **skor** (4, 5, 6, …)
  - upload berbahaya atau redirect ke host lain yang memblokir (`redirect.action` = `block`) → poin = **4** (atau skor
    request bila lebih tinggi), berapa pun `block_threshold`
  - 0 < skor < `block_threshold` (yaitu skor 3) → poin = **`flag_points`** (bawaan 1)
  - hanya rate-limit → poin = `rate_limit.points` (bawaan 1)
  - bukan temuan tanda tangan (oversize/galat) yang **memblokir** (`limits.oversize_action` / `on_error` = `block`) → 1;
    bila tidak memblokir (`flag`, `skip`, `allow`) dan batas `max_params`/`max_depth` → 0. Pilihan "cukup dicatat"
    tidak boleh berujung ban: dulu 15 simpanan artikel besar beruntun dengan `oversize_action=flag` mem-ban penulisnya.
- Peluruhan eksponensial (`State/RedisState.php` skrip `REP_ADD`, `State/CacheState.php`):

  `R = R · 0.5^(Δt / half_life) + poin`

  Bawaan `half_life` = 600 detik. `CacheState` menghitung nilai yang sama tanpa baca-ubah-tulis: setiap poin ditambah
  sekali dengan bobot `2^((t_i - s)/half_life)` lewat `increment()` cache, dan R(t) = jumlah · `2^(-(t - s)/half_life)`
  (s = awal jendela 8 half-life). Request paralel dari satu IP tidak lagi saling menimpa (`test/state.php`).
- Ban bila `R ≥ ban_threshold` (bawaan **15**). Durasi naik bertahap:
  `ban_durations` = 600, 3600, 86400, 604800 detik; `offense_memory` 30 hari.
  - Tingkat = jumlah ban otomatis subjek itu dalam `offense_memory` + 1. Ban yang **dicabut** admin (panel atau
    `waffle:unban`) tidak dihitung: pencabutan dianggap koreksi false positive. Ban yang berakhir sendiri tetap dihitung.
  - Satu ledakan request paralel menghasilkan **satu** ban. Request lain yang melewati ambang pada saat yang sama
    diblokir (`action` = `block`) tanpa menulis ban kedua (kunci atomik `ClaimStore`, umur 30 detik;
    `test/burst.php`). Dulu 8 request paralel menulis 4 ban sekaligus, sehingga pelanggaran pertama langsung 7 hari.
  - `ban_durations` kosong memakai bawaan di atas.
- **Ban hanya terjadi pada mode `enforce`.** Di `shadow`, verdict tetap `flag`; `would` = `ban` dicatat di event
  tetapi tidak ada ban. Shadow meniru enforce: setelah `would` = `ban`, reputasi di-reset dan subjek dianggap di-ban
  selama durasi yang akan dipakai enforce, jadi temuannya selama itu dicatat `would` = `block` tanpa menambah poin.
  Jumlah `would` = `ban` di shadow sama dengan jumlah ban yang akan dijatuhkan enforce. Selama ban simulasi, temuan
  subjek itu juga tidak ditulis ke `waffle_events` (seperti subjek yang di-ban pada enforce), supaya pemindaian di
  shadow tidak membanjiri database.

## Tabel ambang (half_life 600, ban_threshold 15)

Simulasi rekurensi di atas, request berulang dengan jeda tetap:

| Jeda antar-request | `flag_points`=1 (skor 3) | `flag_points`=2 | skor 4 (`p`=4) |
|---|---|---|---|
| 1 s | ban ke-16 (~0,3 mnt) | ke-8 (~0,1 mnt) | ke-4 (~0,1 mnt) |
| 5 s | ke-16 (~1,3 mnt) | ke-8 (~0,7 mnt) | ke-4 (~0,3 mnt) |
| 10 s | ke-17 (~2,8 mnt) | ke-8 (~1,3 mnt) | ke-4 (~0,7 mnt) |
| 30 s | ke-21 (~10,5 mnt) | ke-9 (~4,5 mnt) | ke-4 (~2,0 mnt) |
| 60 s | **tidak pernah** (asimtot 14,9) | ke-11 (~11 mnt) | ke-5 (~5 mnt) |
| 120 s | tidak pernah (7,7) | ke-26 (~52 mnt) | ke-5 (~10 mnt) |
| 300 s | tidak pernah (3,4) | tidak pernah (6,8) | tidak pernah (13,7) |

Kunci: dengan `flag_points=1`, nilai berskor 3 **hanya mem-ban bila dikirim lebih cepat dari
~1 request/menit**. Pada jeda 60 detik, asimtotnya 14,9 — di bawah ambang 15, jadi tidak pernah
ban. Satu request yang **diblokir** (skor ≥4) jauh lebih menentukan: 4–5 kali sudah ban.

## Apa artinya untuk false positive

- `corpus/benign-real.jsonl`: 28 dari 566 nilai realistis mencapai skor ≥3, hampir semuanya
  `legit_syntax_field` (SQL di field kode, `/var/log/...`, `../` di markdown, `ldap://` config).
- Bila field itu **dikecualikan** lewat `except.params`, nilainya tidak diperiksa sama sekali →
  tidak ada poin (lihat `docs/EXCEPT-PARAMS.md`).
- Bila tidak dikecualikan, pengguna sah baru berisiko ban kalau field tersebut dikirim ulang
  **lebih cepat dari ~1/menit** (mis. autosave/retry agresif, SPA yang mengirim ulang tiap
  perubahan). Pada laju wajar (satu simpan per menit atau lebih lambat), skor 3 tidak mem-ban.
- Filter API bergaya MongoDB (`filters[status][$ne]=draft`, `where[age][$gte]=18`, dipakai frontend
  Strapi/Feathers/`qs`) tidak ditandai: operator yang bersarang di bawah field lain berskor 2
  (`nosqli.nosql_op_nested`), jadi tidak menambah poin. Operator di nama tingkat atas (`id[$ne]`) tetap
  skor 3; di field login/kata sandi/token (`password[$ne]`, `user[password][$ne]`) dan operator eksekusi
  (`$where`, `$function`) tetap memblokir di kedalaman mana pun. **Jangan** memasukkan `$ne`, `$gt`, dst. ke
  `except.params`: pengecualian itu berlaku per kunci, sehingga `password[$ne]` ikut tidak diperiksa.

## Rekomendasi

1. **Pertahankan bawaan** (`flag_points`=1, `ban_threshold`=15, `half_life`=600) untuk aplikasi
   biasa. Ini menahan probing lambat tanpa mem-ban pemakaian normal.
2. **Field bersintaks** (editor kode, markdown, log, filter LDAP, DSN): gunakan `except.params`
   lebih dulu. Itu menghapus poin sekaligus FP deteksi.
3. Bila field itu **harus** diperiksa dan sering dikirim otomatis (<60 s), set
   `reputation.flag_points` = 0. Konsekuensi: skor 3 tidak pernah menyumbang ban; hanya request
   yang diblokir (skor ≥4) yang menaikkan reputasi.
4. **Jangan** menaikkan `ban_threshold` sebagai jalan pertama: itu juga melemahkan pertahanan
   terhadap probing beruntun yang sesungguhnya.
5. **`shadow` dulu**: jalankan produksi dalam `shadow`, lalu periksa event dengan
   `action=flag` dan `would=ban`. Kalibrasi berdasarkan data itu, bukan perkiraan.
6. **CGNAT / IP bersama**: reputasi per IP bisa mengenai banyak pengguna. IPv6 sudah dihitung
   per `/64`; untuk IPv4 bersama, pertimbangkan `except.paths` pada endpoint ber-volume tinggi
   atau `ban_threshold` lebih tinggi.

## Catatan desain

- Allowlist per-kelas untuk poin skor-3 (mis. hanya kelas yang kuat) **belum** diimplementasikan.
  Itu perubahan perilaku adapter yang perlu tes adapter tersendiri; untuk sekarang, konteks field
  ditangani `except.params` dan `flag_points`.
- Angka di atas berasal dari simulasi rekurensi yang sama dengan `RedisState::REP_ADD` /
  `CacheState::reputationAdd`; bukan pengukuran trafik nyata. Ukur ulang di shadow sebelum
  mengubah ambang.

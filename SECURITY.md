# Security Policy

Waffle adalah lapisan deteksi dan pemblokiran parameter untuk aplikasi web. Ia **bukan pengganti** validasi input, query terparameter, autentikasi, atau kontrol akses. Temuan keamanan pada kode, aturan, integritas paket, atau adapter Laravel tetap kami tangani.

## Versi yang didukung

Waffle masih pra-1.0. Perbaikan keamanan disediakan untuk:

- tag rilis **0.1.x terbaru**, dan
- branch **`main`**.

Rilis lama dan branch pengembangan lain tidak dijamin menerima backport.

## Melaporkan kerentanan

**Jangan membuka issue publik yang memuat detail eksploit.** Gunakan GitHub Security Advisories:

<https://github.com/Rhyru9/Waffle/security/advisories/new>

Jika private vulnerability reporting belum aktif di repositori, hubungi maintainer melalui profil GitHub dan minta kanal privat. Jangan mengirim detail eksploit di issue publik.

Sertakan, sejauh relevan:

- versi/tag atau commit yang terpengaruh;
- versi PHP/Node/Laravel dan cara Waffle dipasang (Composer, npm, submodule);
- langkah reproduksi minimal (request/HTTP, potongan konfigurasi, atau perintah);
- perilaku yang diharapkan vs yang terjadi, dan dampaknya;
- apakah eksploit sudah diketahui publik;
- log/stack trace yang relevan, dengan kredensial, token, `APP_KEY`, dan data pribadi disunting.

## Yang bisa diharapkan

Ini target usaha, bukan SLA:

- konfirmasi penerimaan dalam **3 hari kerja**;
- triase/validasi awal dalam **10 hari kerja**;
- perbaikan dan koordinasi pengungkapan dalam **90 hari**, atau waktu lain yang disepakati sesuai tingkat keparahan dan kompleksitas.

Tidak ada janji hadiah finansial kecuali diumumkan terpisah.

## Ruang lingkup

Termasuk:

- mesin PHP (`engines/php`) dan JS (`engines/js`);
- paket aturan, `pack.json`, `integrity.json`, dan jalur pemuatan paket;
- adapter Laravel: middleware, ban/reputasi, rate limit, panel `/waf`, Basic auth panel, dan penanganan cache/session yang dilakukan Waffle;
- autentikasi/otorisasi panel, XSS/CSRF pada panel, kebocoran informasi, path traversal, deserialization/object injection yang berasal dari kode Waffle;
- bypass integritas paket, supply chain, dan kompleksitas algoritmik (ReDoS/DoS) yang dapat dipicu oleh input normal;
- bypass sistematis yang dapat direproduksi terhadap jaminan yang didokumentasikan.

Bukan ruang lingkup:

- kerentanan di aplikasi host, framework, PHP/Node, atau dependensi pihak ketiga (laporkan ke upstream);
- salah konfigurasi deployment: `APP_KEY` bocor, cache/session store terbuka, `WAFFLE_TRUSTED_PROXIES` salah, panel diakses lewat HTTP, atau `bootstrap/cache` dapat ditulis. Ini tetap penting, tetapi batasnya ada di host; laporkan jika Waffle memperparah dampaknya;
- false negative untuk satu pola yang memang tidak diklaim dideteksi (kecuali menunjukkan bypass sistematis atas kontrak deteksi);
- social engineering, physical access, dan DDoS volumetrik;
- versi PHP/Node yang sudah end-of-life.

## False positives in malware scanners

Waffle adalah pustaka deteksi. `classes/` dan `fixtures/` sengaja memuat tanda tangan serangan dan payload uji
(PowerShell `-enc`, reverse shell, endpoint metadata cloud, penanda objek terserialisasi, dan seterusnya). Itu data
inert: paket tidak mengeksekusinya dan tidak punya lifecycle script saat instalasi.

Sejak v0.2.0, dist Composer hanya membawa `fixtures/inspect.json` dari `fixtures/`. Korpus uji lainnya
(`regression.json`, `vectors/`, `catalog/`, `bad-packs.json`) tetap ada di repositori, dikunci `integrity.test.json`,
dan diverifikasi `node tools/integrity.mjs --check` di CI — bukan saat runtime. `integrity.json` hanya mengunci berkas
runtime yang benar-benar ikut dist.

## Safe harbor

Kami tidak akan menempuh tindakan hukum terhadap riset keamanan yang dilakukan dengan iktikad baik, selama:

- hanya menguji sistem yang Anda miliki atau yang Anda punya izin tertulis untuk menguji;
- tidak merusak, mengubah, atau menghapus data;
- tidak mengakses data pengguna lain, melakukan persistensi, atau menyebarkan akses;
- tidak melakukan serangan terhadap infrastruktur pihak ketiga;
- mematuhi hukum yang berlaku.

Jika ragu, gunakan lingkungan lab sendiri dan kirimkan reproducer, bukan melakukan uji pada sistem produksi orang lain.

## Pengungkapan

Kami menganut coordinated disclosure. Mohon beri waktu perbaikan sebelum publikasi. Kredit akan diberikan jika Anda menginginkan; sebutkan nama/tautan yang ingin dicantumkan. Jika kerentanan sedang dieksploitasi aktif, beri tahu kami agar prioritas dapat dinaikkan.

## Konfigurasi keamanan yang disarankan

- Panel: `WAFFLE_AUTH=true`, password kuat/hash, HTTPS wajib. Lihat [`AUTH.md`](AUTH.md).
- `WAFFLE_TRUSTED_PROXIES` harus sesuai topologi; proxy harus menyanitasi `X-Forwarded-For`/header penerusan klien.
- Lindungi `APP_KEY`, `.env`, dan `bootstrap/cache` (file PHP yang di-`require`).
- Pertahankan hardening Laravel: `cache.serializable_classes=false`, session JSON, cookie `Secure`/`HttpOnly`.
- Gunakan `WAFFLE_STORE=redis` untuk state bersama; jangan memakai cache yang dapat ditulis pihak tak tepercaya.

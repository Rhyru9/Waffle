<?php

// Halaman blokir Waffle, ditulis untuk pengunjung awam. Timpa per aplikasi di lang/vendor/waffle/id/blocked.php.
// Jangan sebut alasan teknis (kelas serangan, aturan, skor): halaman ini juga dibaca penyerang.
return [
    'block' => [
        'title' => 'Maaf, permintaan Anda dihentikan',
        'lead' => 'Sistem keamanan situs ini menghentikan permintaan Anda untuk menjaga situs tetap aman.',
        'chip' => 'Diblokir',
        'state' => 'Dihentikan',
        'why' => 'Situs ini dilindungi dari serangan secara otomatis. Ada sesuatu dalam permintaan Anda, misalnya isian formulir atau alamat halaman yang tidak biasa, yang terlihat seperti serangan. Kadang ini juga terjadi pada aktivitas yang wajar.',
        'fix' => 'Kembali ke halaman sebelumnya, lalu coba lagi. Jika masih terjadi, hubungi pengelola situs.',
    ],
    'ban' => [
        'title' => 'Akses Anda dijeda sementara',
        'lead' => 'Kami melihat aktivitas tidak biasa yang berulang dari jaringan Anda, jadi akses dijeda untuk sementara.',
        'chip' => 'Akses dijeda',
        'state' => 'Dijeda',
        'why' => 'Untuk melindungi situs, jaringan yang berulang kali mengirim permintaan mencurigakan dijeda secara otomatis. Ini bisa terjadi di jaringan yang dipakai bersama, misalnya Wi‑Fi umum atau VPN.',
        'fix' => 'Tunggu beberapa saat, lalu coba lagi. Akses akan pulih dengan sendirinya. Jika menurut Anda ini keliru, hubungi pengelola situs.',
    ],
    'rate' => [
        'title' => 'Mohon tunggu sebentar',
        'lead' => 'Anda membuka halaman terlalu sering dalam waktu singkat. Tunggu sebentar, lalu coba lagi.',
        'chip' => 'Terlalu cepat',
        'state' => 'Menunggu',
        'why' => 'Agar situs tetap lancar untuk semua orang, setiap pengunjung hanya bisa melakukan sejumlah aksi dalam waktu singkat.',
        'fix' => 'Tunggu sampai hitungan selesai, lalu coba lagi. Tidak ada hal lain yang perlu Anda lakukan.',
    ],
    'what' => 'Apa yang terjadi?',
    'todo' => 'Apa yang bisa saya lakukan?',
    'you' => 'Anda',
    'you_state' => 'Tersambung',
    'site' => 'Situs',
    'site_state' => 'Aman',
    'incident' => 'Kode referensi',
    'time' => 'Waktu',
    'status' => 'Status',
    'ip' => 'Alamat IP Anda',
    'retry' => 'Coba lagi',
    'back' => 'Kembali',
    'home' => 'Ke beranda',
    'copy' => 'Salin detail',
    'copied' => 'Disalin',
    'wait' => 'Coba lagi dalam :seconds detik',
    'ready' => 'Silakan coba lagi sekarang.',
    'help_incident' => 'Sertakan kode ini saat menghubungi pengelola situs.',
    'protected' => 'Dilindungi oleh :brand',
];

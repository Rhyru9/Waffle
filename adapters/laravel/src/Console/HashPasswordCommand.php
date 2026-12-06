<?php

namespace Waffle\Laravel\Console;

use Illuminate\Console\Command;

/**
 * Membuat hash untuk WAFFLE_PASSWORD_HASH.
 *
 * Interaktif (disarankan): php artisan waffle:hash-password
 * Non-interaktif: php artisan waffle:hash-password --password="..."  (terlihat di histori shell)
 */
final class HashPasswordCommand extends Command
{
    protected $signature = 'waffle:hash-password
                            {--password= : Password langsung; hindari di shell bersama karena tersimpan di histori}';

    protected $description = 'Buat hash password untuk WAFFLE_PASSWORD_HASH (panel Waffle)';

    public function handle(): int
    {
        $password = (string) ($this->option('password') ?? '');
        $interactive = $password === '';

        if ($interactive) {
            $password = (string) $this->secret('Password panel (minimal 16 karakter)');
            $confirm = (string) $this->secret('Ulangi password');

            if (! hash_equals($password, $confirm)) {
                $this->error('Password tidak sama. Tidak ada hash yang dibuat.');

                return self::FAILURE;
            }
        }

        if (mb_strlen($password) < 16) {
            $this->error('Password minimal 16 karakter. Gunakan frasa panjang atau generator password.');

            return self::FAILURE;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (! is_string($hash) || $hash === '' || ! password_verify($password, $hash)) {
            $this->error('Gagal membuat atau memverifikasi hash password.');

            return self::FAILURE;
        }

        if (password_get_info($hash)['algoName'] === 'bcrypt' && strlen($password) > 72) {
            $this->warn('Password lebih dari 72 byte; bcrypt akan mengabaikan sisanya. Pertimbangkan frasa yang lebih pendek atau Argon2.');
        }

        $this->newLine();
        $this->line($hash);
        $this->newLine();
        $this->comment('Simpan di .env dengan tanda kutip tunggal, mis.:');
        $this->line("WAFFLE_PASSWORD_HASH='{$hash}'");
        $this->comment('Lalu jalankan: php artisan config:cache (atau config:clear di local).');

        return self::SUCCESS;
    }
}

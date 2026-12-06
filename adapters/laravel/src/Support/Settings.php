<?php

namespace Waffle\Laravel\Support;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;

/**
 * Pengaturan efektif = config/waffle.php ditimpa baris di tabel waffle_settings (diubah dari panel).
 * Hasil gabungan di-cache supaya request biasa tidak menyentuh database.
 */
final class Settings
{
    /** Kunci yang boleh diubah dari panel, beserta tipe dan batasnya. */
    public const EDITABLE = [
        'mode' => ['type' => 'enum', 'values' => ['off', 'shadow', 'enforce']],
        'detect_threshold' => ['type' => 'int', 'min' => 1, 'max' => 40],
        'block_threshold' => ['type' => 'int', 'min' => 1, 'max' => 40],
        'reputation.enabled' => ['type' => 'bool'],
        'reputation.ban_threshold' => ['type' => 'int', 'min' => 1, 'max' => 1000],
        'reputation.half_life' => ['type' => 'int', 'min' => 10, 'max' => 604800],
        'limits.oversize_action' => ['type' => 'enum', 'values' => ['skip', 'flag', 'block']],
        'on_error' => ['type' => 'enum', 'values' => ['block', 'allow']],
        'except.ips' => ['type' => 'list'],
        'client_ip.trusted_proxies' => ['type' => 'list'],
        'rate_limit.enabled' => ['type' => 'bool'],
        'rate_limit.max' => ['type' => 'int', 'min' => 1, 'max' => 1000000],
        'rate_limit.per' => ['type' => 'int', 'min' => 1, 'max' => 86400],
        'except.paths' => ['type' => 'list'],
    ];

    private const CACHE_KEY = 'waffle:settings';

    private ?array $resolved = null;

    /** @param \Closure(): array $config dibaca ulang tiap flush, sehingga config() yang berubah saat jalan (tes, Octane) ikut terbaca */
    public function __construct(private \Closure $config, private Cache $cache, private ConnectionInterface $db)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->all(), $key, $default);
    }

    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }
        $overrides = $this->cache->remember(self::CACHE_KEY, 300, fn () => $this->loadOverrides());
        $merged = ($this->config)();
        foreach ($overrides as $key => $value) {
            data_set($merged, $key, $value);
        }

        return $this->resolved = $merged;
    }

    /** @return array<string,mixed> nilai yang ditimpa dari panel */
    public function overrides(): array
    {
        return $this->loadOverrides();
    }

    /** Validasi dan simpan. Melempar \InvalidArgumentException bila nilai tidak sah. */
    public function set(string $key, mixed $value): void
    {
        $value = self::cast($key, $value);
        $this->db->table('waffle_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_at' => now()],
        );
        $this->flush();
    }

    public function reset(string $key): void
    {
        $this->db->table('waffle_settings')->where('key', $key)->delete();
        $this->flush();
    }

    public function flush(): void
    {
        $this->cache->forget(self::CACHE_KEY);
        $this->resolved = null;
    }

    public static function cast(string $key, mixed $value): mixed
    {
        $spec = self::EDITABLE[$key] ?? throw new \InvalidArgumentException("pengaturan tidak dikenal: {$key}");

        switch ($spec['type']) {
            case 'enum':
                if (! in_array($value, $spec['values'], true)) {
                    throw new \InvalidArgumentException("{$key} harus salah satu dari: ".implode(', ', $spec['values']));
                }

                return $value;
            case 'int':
                if (filter_var($value, FILTER_VALIDATE_INT) === false || $value < $spec['min'] || $value > $spec['max']) {
                    throw new \InvalidArgumentException("{$key} harus bilangan bulat {$spec['min']}-{$spec['max']}");
                }

                return (int) $value;
            case 'bool':
                return filter_var($value, FILTER_VALIDATE_BOOL);
            case 'list':
                $items = is_array($value) ? $value : preg_split('/[\s,]+/', (string) $value);
                if (! is_array($items)) {
                    throw new \InvalidArgumentException("{$key} tidak bisa dipisah");
                }

                return array_values(array_unique(array_filter(array_map('trim', $items), 'strlen')));
        }

        throw new \LogicException("tipe tidak dikenal untuk {$key}");
    }

    private function loadOverrides(): array
    {
        try {
            $rows = $this->db->table('waffle_settings')->pluck('value', 'key');
        } catch (\Throwable) {
            return []; // tabel belum dimigrasi: pakai config saja
        }
        $out = [];
        foreach ($rows as $key => $json) {
            if (isset(self::EDITABLE[$key])) {
                $out[$key] = json_decode($json, true);
            }
        }

        return $out;
    }
}

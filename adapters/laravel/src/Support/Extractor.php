<?php

namespace Waffle\Laravel\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Mengubah request menjadi daftar (lokasi, nama, nilai) yang diperiksa satu per satu.
 * Struktur bersarang (q[a][b], JSON) diratakan menjadi nama bertitik: user.address.city, items.0.id.
 * Kunci JSON ikut diperiksa karena nama parameter masuk view mesin (mis. "__proto__", "$where").
 */
final class Extractor
{
    public bool $truncated = false;

    /** @var list<array{location:string,name:string,value:string}> */
    private array $items = [];

    /** @param array<string,mixed> $settings */
    public function __construct(private array $settings)
    {
    }

    /** @return list<array{location:string,name:string,value:string}> */
    public function extract(Request $request): array
    {
        $this->items = [];
        $this->truncated = false;
        $inspect = $this->settings['inspect'] ?? [];
        $skipParams = array_map('strtolower', $this->settings['except']['params'] ?? []);

        if ($inspect['path'] ?? true) {
            // Path utuh dengan nama parameter "path": aturan dengan key ^path$ (probing /.git/config, /.env, ...) butuh
            // seluruh path, bukan per segmen. Di-decode sekali; mesin men-decode sisanya (encoding ganda tetap terlihat).
            $path = rawurldecode($request->getPathInfo());
            if ($path !== '' && $path !== '/') {
                $this->push('path', 'path', $path);
            }
        }
        if ($inspect['query'] ?? true) {
            $this->walk('query', '', $request->query->all(), $skipParams, 0);
        }
        if ($inspect['body'] ?? true) {
            $body = $request->isJson() ? $this->json($request) : $request->request->all();
            $this->walk('body', '', $body, $skipParams, 0);
            $this->walk('file', '', $request->files->all(), $skipParams, 0);
        }
        if ($inspect['cookies'] ?? true) {
            $skipCookies = $this->settings['except']['cookies'] ?? [];
            foreach ($request->cookies->all() as $name => $value) {
                if (! Str::is($skipCookies, (string) $name)) {
                    $this->walk('cookie', (string) $name, $value, [], 0);
                }
            }
        }
        foreach ($inspect['headers'] ?? [] as $header) {
            $value = $request->headers->get($header);
            if ($value !== null && $value !== '') {
                $this->push('header', strtolower($header), $value);
            }
        }

        return $this->items;
    }

    /** @return array<string,mixed> */
    private function json(Request $request): array
    {
        $content = $request->getContent();
        if ($content === '') {
            return [];
        }
        $data = json_decode($content, true, 512);
        if (! is_array($data)) {
            // JSON rusak atau skalar: periksa teks mentah agar tidak menjadi jalan pintas melewati inspeksi.
            return ['_raw' => $content];
        }

        return $data;
    }

    /** @param array<int,string> $skip */
    private function walk(string $location, string $prefix, mixed $value, array $skip, int $depth): void
    {
        if (is_array($value)) {
            if ($depth >= (int) ($this->settings['limits']['max_depth'] ?? 8)) {
                $this->truncated = true;

                return;
            }
            foreach ($value as $key => $child) {
                $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;
                if (in_array(strtolower((string) $key), $skip, true)) {
                    continue;
                }
                $this->walk($location, $name, $child, $skip, $depth + 1);
            }

            return;
        }
        if ($value instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            $this->push($location, $prefix, (string) $value->getClientOriginalName()); // nama file, bukan isinya

            return;
        }
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        if ($value === null) {
            $value = '';
        }
        if (is_scalar($value)) {
            $this->push($location, $prefix, (string) $value);
        }
    }

    private function push(string $location, string $name, string $value): void
    {
        if (count($this->items) >= (int) ($this->settings['limits']['max_params'] ?? 200)) {
            $this->truncated = true;

            return;
        }
        $this->items[] = ['location' => $location, 'name' => $name, 'value' => $value];
    }
}

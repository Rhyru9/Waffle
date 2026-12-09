# Waffle

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo-light.png">
    <img src="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo.png" alt="Waffle" width="360">
  </picture>
</p>

**Parameter-level WAF for PHP and JavaScript.** Waffle inspects every request parameter (query, form, JSON, cookies, selected headers, path segments) and returns an attack class, a score, and the rule families that fired. The PHP and JS engines run the same rules.

[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2-777BB4.svg)](#installation)
[![Node](https://img.shields.io/badge/Node-%E2%89%A520-339933.svg)](#standalone-use)
[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle.svg)](https://packagist.org/packages/rhyru9/waffle)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)

[Installation](#installation) · [Standalone use](#standalone-use) · [Panel](#panel) · [Limitations](#known-limitations) · [Documentation](#documentation)

[Bahasa Indonesia](README.md) · **English** · [中文](README.zh.md) · [Русский](README.ru.md)

---

## What is this

A detection and blocking layer **inside the application**, not a network appliance. It runs in Laravel (middleware, IP reputation, bans, `/waf` panel) or as a library called from PHP and Node. No external service, Python, or CDN is required.

Detected classes: SQLi, XSS, command/code injection, path traversal, SSRF, XXE, deserialization, NoSQL/LDAP/XPath injection, SSTI, CRLF, JNDI, open redirect, prototype pollution, CSV injection, recon, malicious uploads, GraphQL, and fuzzing (format string, overflow). The full list is in `classes/`.

- **Two engines, one answer.** Both are tested against the same regression corpus. A changed answer shows up as a diff that must be re-recorded deliberately.
- **Hash-locked rules.** `pack.json` and `integrity.json` lock the rules; a file that has changed is rejected at load time.
- **Fail-closed.** An engine error on a malicious value is never treated as "no match"; the Laravel adapter blocks it.

> Waffle is not a replacement for input validation, parameterized queries, authentication, or access control.

## Installation

Prerequisites: PHP 8.2+ with `mbstring`, Laravel 11/12/13, Composer.

```sh
composer require rhyru9/waffle
php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache   # verify hashes + compile rules
```

`.env`:

```
WAFFLE_MODE=shadow                    # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1
```

The initial mode is `shadow`: everything is recorded, nothing is blocked. Open `/waf`, and once you have enough data switch to `enforce` (from the panel or `.env`) and run `php artisan config:cache`.

The service provider registers automatically and the firewall applies to every request. For selected routes only, set `WAFFLE_GLOBAL=false` and use `Route::middleware('waffle')`.

Pin a version with `composer require rhyru9/waffle:^0.5`. After an update and on every deploy, run `php artisan waffle:cache`; without it the first request loads and compiles the rules (~160 ms).

<!-- temporary: remove once the malware flag is cleared -->
> Composer 2.10+ refuses versions flagged by malware scanners. Waffle ships attack signatures as detection data. See [SECURITY.md](SECURITY.md) if installation is refused.

### Behind a proxy

Forwarding headers are only trusted when the direct connection comes from `WAFFLE_TRUSTED_PROXIES`. A wrong value means bans hit the proxy IP, or the client IP can be spoofed.

| Deployment                       | Value                                                       |
| -------------------------------- | ----------------------------------------------------------- |
| PHP-FPM directly, no proxy       | empty                                                       |
| nginx/Caddy on the same machine  | `127.0.0.1,::1`                                             |
| Docker / Kubernetes / private LB | `private`                                                   |
| Behind Cloudflare                | `cloudflare` (+ `,private` if a local proxy sits behind it) |

For several application servers use Redis (`WAFFLE_STORE=redis`). Details are in [adapters/laravel/README.md](adapters/laravel/README.md).

## Standalone use

PHP:

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Waffle\Inspector;

$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null, or ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

`load()` verifies integrity and compiles all patterns. Call it once per process. Requires PCRE2 ≥ 10.23. Also available: `classify($value)` (no parameter name) and `scoreClasses($param, $value)` (score per class).

Node ≥ 20 (ESM). The JS engine is not published to npm; use it from a checkout:

```js
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null, or { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

## Panel

The panel lives at `/waf` (change it via `panel.path`): summary, events with per-parameter findings, manual bans, and mode/threshold settings. By default it is only open in the `local` environment. For production, enable Basic auth:

```
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Create the hash with `php artisan waffle:hash-password`. The panel requires HTTPS outside `local`/`testing` and throttles failed logins. After changing `.env`, run `php artisan config:cache`. Production checklist: [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md).

## Artisan commands

| Command         | Purpose                                                                |
| --------------- | ---------------------------------------------------------------------- |
| `waffle:cache`  | Verify and compile the rules (`--clear` removes the cache).            |
| `waffle:status` | Mode, thresholds, active bans, state driver, proxies.                  |
| `waffle:doctor` | PHP/PCRE/JIT checks and compile all rules, for support reports.       |

Other commands (`waffle:ban`, `waffle:unban`, `waffle:prune`, `waffle:hash-password`) and the full configuration are in [adapters/laravel/README.md](adapters/laravel/README.md).

## Known limitations

- **Signature-based.** Parameter tampering without an injection pattern (e.g. `price=100` → `price=1`) is not detected. On CSIC 2010 (test split, 9,713 parameterized attacks): detection recall 28.0%, block recall 27.0%, 0 false positives out of 8,039 normal requests. Through the Laravel adapter (path, cookies and User-Agent also inspected; `password` excluded by default), over all 12,490 attacks including those without parameters: detection 31.7%, block 20.8%, 0 false positives out of 18,021 normal requests.
- **Uploaded files:** the injection rules read only the file name, not the contents. The Laravel adapter's upload guard checks file contents for what a server could execute (PHP code, PHP in images, zip contents), not for injection payloads.
- **Size:** values up to 128 KB are scanned whole (`limits.max_value_bytes`, 512 KB per-request budget in `limits.max_scan_bytes`). Larger values are scanned in chunks but count as not fully scanned and are blocked in enforce mode (`limits.oversize_action`, default `block`).
- **Raw bodies:** a body PHP does not parse is inspected as `_raw` when its content is text (valid UTF-8, no NUL byte), whatever its Content-Type. Binary bodies (images, zip, PDF) are not inspected.
- **Hash ≠ authenticity.** Hashes prove the files match each other, not that the pack is genuine. If authenticity matters, record the sha256 of `integrity.json` (the runtime manifest) in your release pipeline and compare it before loading. `integrity.test.json` exists only in the repository.
- **CRLF.** A Windows checkout with `core.autocrlf=true` changes the bytes and the pack is rejected. `.gitattributes` requests `eol=lf`.
- **PCRE limit.** Values around 1 million characters can hit `pcre.backtrack_limit`; PHP throws `RuntimeException` instead of returning "no match". Catch it and block or quarantine.
- **Windows.** Requires 64-bit PHP and PCRE2 ≥ 10.23. If you see `pola gagal dikompilasi`, run `php artisan waffle:doctor`.

Full limits and performance numbers: [docs/COVERAGE.md](docs/COVERAGE.md).

## Documentation

- [adapters/laravel/README.md](adapters/laravel/README.md): Laravel setup, shadow → enforce, proxies, Redis, bans, configuration
- [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md): panel Basic auth and troubleshooting
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): module map
- [docs/COVERAGE.md](docs/COVERAGE.md): what is tested, limits, performance
- [docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md): changing rules and running tests (the regression, vector, and catalog corpus and `integrity.test.json` live in the repository only, not in the Composer package)

## Security, citation, license

Do not open a public issue containing exploit details; use [GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new). Full policy: [SECURITY.md](SECURITY.md). Citation: [CITATION.cff](CITATION.cff). MIT license: [LICENSE](LICENSE); rule attribution in [NOTICE](NOTICE).

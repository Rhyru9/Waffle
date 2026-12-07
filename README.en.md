# Waffle

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/logo-light.png">
    <img src="assets/logo.png" alt="Waffle" width="360">
  </picture>
</p>

**Parameter-level WAF for PHP and JavaScript.** Waffle inspects every request parameter — query, form, JSON, cookies,
selected headers, and path segments — and returns an attack class, a score, and the rule families that fired. 251
rules across 21 classes, run by two engines (PHP and JS) proven to produce identical decisions.

[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2-777BB4.svg)](#installation)
[![Node](https://img.shields.io/badge/Node-%E2%89%A520-339933.svg)](#php-and-javascript-engines)
[![Version](https://img.shields.io/badge/version-0.2.0-blue.svg)](pack.json)
[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle.svg)](https://packagist.org/packages/rhyru9/waffle)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)

[Installation](#installation) · [Quick start](#quick-start-laravel) · [Laravel integration](#laravel-integration) ·
[Panel](#panel) · [Documentation](#documentation) · [Security](SECURITY.md)

[Bahasa Indonesia](README.md) · **English** · [中文](README.zh.md) · [Русский](README.ru.md)

---

## What is this

Waffle is a detection and blocking layer **inside the application**, not a network appliance. It fits Laravel
(middleware, IP reputation, tiered bans, `/waf` panel) or can be called directly as a library from PHP and Node. The
rules and engines need no external service, Python, or CDN.

What is guaranteed:

- **Two engines, one answer.** The PHP and JS engines translate the Python `re` regex dialect at load time and are
  tested against thousands of identical cases. Any answer that changes shows up as a diff that must be re-recorded
  deliberately.
- **Hash-locked rules.** `pack.json` stores the sha256 of every class file; `integrity.json` locks the runtime files
  that ship in the dist, and `integrity.test.json` locks the test corpus kept in the repository. A checkout that changes
  line endings (CRLF) is rejected instead of being read half-right.
- **Fail-closed.** An engine error on a malicious value is never treated as "no match"; the Laravel adapter blocks it.

> Waffle is **not a replacement** for input validation, parameterized queries, authentication, or access control. It
> catches injection signatures; parameter tampering without an injection signature is not detected (see
> [Known limitations](#known-limitations)).

| Part | Contents |
|---|---|
| `pack.json`, `classes/`, `integrity.json` | rules + runtime hash locks |
| `integrity.test.json`, `fixtures/` | test-corpus locks (repo/CI; not in the Composer dist) |
| `engines/php`, `engines/js` | inspection engines |
| `adapters/laravel` | Laravel firewall: middleware, IP reputation, bans, panel, artisan commands |
| `fixtures/`, `schema/` | rule contracts (vectors, regression, schemas) |
| `tools/` | developer tools (integrity, regression recording, dialect checks) |

<details>
<summary><b>Rule coverage — 251 rules / 21 classes</b></summary>

| Class | Rules | Detects |
|---|---:|---|
| `sqli` | 68 | SQL injection (union, stacked, comments, hex literals, `ORDER BY`) |
| `cmdi` | 37 | Command injection (shell, Windows `cmd`, PHP exec, substitution) |
| `traversal` | 20 | Path traversal, LFI/RFI, sensitive files, null byte, exotic encodings |
| `codei` | 18 | Code injection (PHP, Node, Python, Ruby, Java, SSI) |
| `xss` | 15 | Cross-site scripting (tags, event handlers, `javascript:` scheme, DOM sinks) |
| `recon` | 15 | Recon: `.git`, `.env`, dotfiles, backups, dependency manifests, admin panels |
| `deser` | 13 | Insecure deserialization (Java, PHP, pickle, .NET, YAML, gadgets) |
| `xpathi` | 9 | XPath injection (functions, axes, union, node tests) |
| `ssti` | 8 | Server-side template injection (Jinja, Freemarker, Velocity, ERB) |
| `nosqli` | 8 | NoSQL injection (MongoDB operators, `$where`, Redis) |
| `xxe` | 6 | XML external entity (`DOCTYPE`, entities, XInclude, XSLT) |
| `ssrf` | 5 | SSRF (loopback, private IPs, cloud metadata, schemes) |
| `ldapi` | 5 | LDAP injection (filters, wildcards, break-outs) |
| `crlf` | 5 | CRLF / header injection, email header injection |
| `jndi` | 4 | JNDI injection (Log4Shell, nested lookups) |
| `upload` | 3 | Malicious upload indicators (double extensions, null byte) |
| `fuzz` | 3 | Format strings, overflows, null bytes |
| `redirect` | 3 | Open redirect (`//host`, userinfo, schemes) |
| `graphql` | 2 | GraphQL introspection and suspicious operations |
| `protopol` | 2 | Prototype pollution (`__proto__`, `constructor.prototype`) |
| `csvi` | 2 | CSV injection (formulas, DDE) |

</details>

## Quick start (Laravel)

Prerequisites: PHP 8.2+ with `mbstring`, Laravel 11/12/13, Composer.

```sh
# from the Laravel application root
composer require rhyru9/waffle

php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache    # verify hashes + compile rules
```

Add to `.env`:

```dotenv
WAFFLE_MODE=shadow
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1
```

Start the application and open `/waf`. The initial mode is **shadow**: everything is recorded, nothing is blocked.
Once you have enough data, switch to **enforce** from the panel (Settings) or `WAFFLE_MODE=enforce`, then run
`php artisan config:cache`.

> Installed from Packagist (<https://packagist.org/packages/rhyru9/waffle>). To pin a version:
> `composer require rhyru9/waffle:^0.2`.

## Installation

### Laravel

Installed from Packagist:

```sh
composer require rhyru9/waffle
php artisan migrate
php artisan waffle:cache
```

Package discovery registers `Waffle\Laravel\WaffleServiceProvider` and installs the firewall on every request
(`WAFFLE_GLOBAL=true`, the default). There are no frontend assets or build steps; the panel CSS is inline.

Publish the configuration if you want to edit it in a file:

```sh
php artisan vendor:publish --tag=waffle-config      # config/waffle.php
php artisan vendor:publish --tag=waffle-migrations  # optional: copy migrations
```

The full guide (shadow → enforce, proxies, Redis, bans, storage) is in
**[adapters/laravel/README.md](adapters/laravel/README.md)**.

### Standalone PHP

```sh
composer require rhyru9/waffle
```

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Waffle\Inspector;

// $root = the folder containing pack.json and integrity.json
$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null, or ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

`load()` verifies `integrity.json`, the hash of every class, and then compiles all patterns. Call it once per process
(not per request) and keep the result. Requires PCRE2 ≥ 10.23.

### Node.js

The JS engine and rule pack are still `private: true` and are not published to npm. Use them straight from a checkout:

```js
// run from the repository checkout root
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null, or { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

Node ≥ 20 (ESM). To use it as a dependency of another project, point a `file:`/workspace dependency at the
`engines/js` folder and `@waffle/rules` at the repository root.

## Updating

```sh
composer update rhyru9/waffle
php artisan waffle:cache        # required: recompile after rules change
php artisan waffle:status       # check mode, thresholds, state driver, proxies
```

`waffle:cache` re-verifies the hashes and writes `bootstrap/cache/waffle-pack.php`. Run it on every deploy too: without
this step, the first request pays ~160 ms to load and compile the rules.

To pin a version, use a release constraint such as `"rhyru9/waffle": "^0.2"`.

## Laravel integration

### Global or per-route

Default: every request is inspected. For selected routes only:

```dotenv
WAFFLE_GLOBAL=false
```

```php
// routes/web.php — the 'waffle' alias is already registered by the service provider
Route::middleware('waffle')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/checkout', [CheckoutController::class, 'store']);
});
```

### Minimal environment

```dotenv
WAFFLE_MODE=shadow                  # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=private      # empty, 127.0.0.1,::1, private, or cloudflare
WAFFLE_STORE=auto                   # auto | redis | cache
```

Everything else (thresholds, reputation, size limits, exclusions, inspected headers) lives in `config/waffle.php` and
can be changed from the panel. Panel values override the config file.

### Redis for multiple servers

```sh
composer require predis/predis      # or the phpredis extension
```

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=predis
WAFFLE_STORE=redis
```

With Redis, reputation, bans, rate limiting, and statistics are computed atomically by a Lua script inside Redis, so
several application servers share the same state. The `cache` driver (file/database) still works but is not atomic.

### Behind a proxy

Waffle determines the client IP itself and does not rely on Laravel's `TrustProxies`. Forwarding headers are only read
when the direct connection comes from `WAFFLE_TRUSTED_PROXIES`:

| Deployment | Value |
|---|---|
| PHP-FPM directly, no proxy | empty |
| nginx/Caddy on the same machine | `127.0.0.1,::1` |
| Docker / Kubernetes / private LB | `private` |
| Behind Cloudflare | `cloudflare` (+ `,private` if a local proxy sits behind it) |

A misconfiguration here means bans hit the proxy IP (all visitors) or an attacker can spoof the IP. Header order and
IPv6 normalization details are in
[adapters/laravel/README.md](adapters/laravel/README.md#ip-asli-klien-origin-ip).

## Panel

The analytics panel lives at `/waf` (change it via `panel.path`): 24-hour summary, hourly chart, attack classes, top
IPs, a filterable event list, per-parameter findings, manual ban/lift, and mode/threshold/reputation settings.

| Page | Endpoint |
|---|---|
| Dashboard | `GET /waf` |
| Events | `GET /waf/events`, `GET /waf/events/{id}` |
| Bans | `GET/POST /waf/bans`, `POST /waf/bans/lift` |
| Settings | `GET/POST /waf/settings`, `POST /waf/settings/reset` |

By default the panel is only open in the `local` environment. For production, enable Basic auth from `.env` (no user
table needed):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Create the hash with `php artisan waffle:hash-password` — that command produces the hash; never put a plaintext
password here. `WAFFLE_PASSWORD_HASH` **must** contain a hash (bcrypt/argon), and the single quotes prevent `$` from
being interpreted by the shell. After changing `.env`, run `php artisan config:cache`.

Basic auth has brute-force throttling (`WAFFLE_AUTH_MAX_ATTEMPTS`, 10 attempts per 60 seconds per IP by default) and
requires HTTPS outside `local`/`testing`. If the application already has users/roles, the panel can also be guarded by
the `viewWaffle` Gate. Production checklist and troubleshooting:
**[adapters/laravel/AUTH.md](adapters/laravel/AUTH.md)**.

## Configuration

Only some settings have `.env` variables; the rest live in `config/waffle.php` or the panel.

| Variable | Default | Description |
|---|---|---|
| `WAFFLE_MODE` | `shadow` | `off`, `shadow`, `enforce`. Panel values override. |
| `WAFFLE_GLOBAL` | `true` | `false` = attach the `waffle` middleware yourself per route. |
| `WAFFLE_TRUSTED_PROXIES` | `127.0.0.1,::1` | Trusted proxies; presets `private`, `cloudflare`. |
| `WAFFLE_RATE_LIMIT` | `false` | 300 requests/60 seconds per subject (tune in config). |
| `WAFFLE_STORE` | `auto` | `auto`, `redis`, or `cache`. |
| `WAFFLE_REDIS_CONNECTION` | `default` | Laravel Redis connection name. |
| `WAFFLE_AUTH` | `false` | Enable panel Basic auth. |
| `WAFFLE_USER` | — | Panel username. |
| `WAFFLE_PASSWORD_HASH` | — | Hash from `waffle:hash-password` (recommended). |
| `WAFFLE_PASSWORD` | — | Plaintext password alternative (not recommended). |
| `WAFFLE_AUTH_REALM` | `Waffle panel` | Realm in `WWW-Authenticate`. |
| `WAFFLE_AUTH_MAX_ATTEMPTS` | `10` | Max failed attempts per IP per window. |
| `WAFFLE_AUTH_DECAY_SECONDS` | `60` | Length of the throttling window. |
| `WAFFLE_AUTH_REQUIRE_HTTPS` | non-`local` | Require TLS for the panel. |

Important keys in `config/waffle.php`: `block_threshold` (default 4), `detect_threshold` (pack default: 3),
`reputation.*`, `limits.*` (values > 8 KB are not fully inspected), `except.paths`, `except.params`,
`inspect.headers`, `on_error` (`block` = fail-closed).

## Artisan commands

| Command | Purpose |
|---|---|
| `waffle:cache` / `waffle:cache --clear` | Verify + compile rules into `bootstrap/cache/waffle-pack.php`. |
| `waffle:status` | Mode, thresholds, active bans, state driver, proxies, rate limit. |
| `waffle:ban {ip} --minutes= --reason=` | Manual ban for an IP/CIDR; empty minutes = permanent. |
| `waffle:unban {ip}` | Lift a ban and reset reputation (IPv6: the whole /64). |
| `waffle:prune --days=` | Delete events older than N days; schedule daily. |
| `waffle:hash-password` | Create a hash for `WAFFLE_PASSWORD_HASH`. |
| `waffle:doctor` | PHP/PCRE/bitness/JIT and compile all rules (support report). |

## PHP and JavaScript engines

Both engines take `(param, value)` and return the winning class above the threshold, or `null`:

```php
$engine = \Waffle\Inspector::load($root);
$engine->inspect('file', '../../etc/passwd');   // ?array
$engine->classify('<script>alert(1)</script>'); // no parameter name
$engine->scoreClasses('q', "' OR 1=1 -- ");     // scores for every class
```

```js
const pack = await loadPack(root);
inspect('file', '../../etc/passwd', pack);
classify('<script>alert(1)</script>', pack);
scoreClasses('q', "' OR 1=1 -- ", pack);
```

Rules are written in the **Python `re`** dialect, not PCRE or JS. Each engine translates them at load time so that
`\w`, `\d`, `\s`, `\b`, `.`, `$`, `str.lower()`, `unquote_plus`, and `html.unescape` behave like Python — including
the Unicode 15.1 tables. Constructs that cannot be guaranteed (e.g. `\B`, `[]a]`) are rejected at load time instead
of guessed. The module map is in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

For request data, `engines/js` also provides `loadCatalog`, `matchCatalog`, `matchPath`, `observeHar`,
`observeParamlog`, and `pathParams` (OpenAPI/Swagger catalogs and HAR/paramlog observation).

## Changing rules

`pack.json` + `classes/*.json` are the source of truth; Python is not required.

1. Edit `classes/<class>.json` (Python `re` dialect patterns, must be linear).
2. Add evidence in `fixtures/vectors/<class>.json`: `fires`, `detect`, and `benign` when relevant.
3. Run `node tools/integrity.mjs`, `node tools/record-regression.mjs`, then `node tools/integrity.mjs` again.
4. Run `npm test` and `composer test`.

Do not edit `pack.json`, `integrity.json`, `integrity.test.json`, or `fixtures/regression.json` by hand. Full workflow:
**[docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md)**.

## Testing

```sh
npm test          # JS: regression, rule vectors, cross-engine JS↔PHP, broken packs, request/
composer test     # PHP: 10 stages (fixtures, raw bytes, PCRE, dialect, bad packs, schema, linear, regression, vectors)
```

- `node tools/integrity.mjs --check` — class hashes in `pack.json`, the runtime manifest `integrity.json`, and the test manifest `integrity.test.json` still match.
- `node tools/record-regression.mjs --check` — pack answers still match `fixtures/regression.json`.
- `node ../shadow/eval-rules.mjs --split dev|test` — recall/FPR on CSIC 2010 (in the research repo, not part of the package).
- Optional Python developer tools: `tools/check_rules.py`, `check_dialect.py`, `check_pytables.py`, `check_perf.py`,
  `check_schema.py`, `check_layout.py`.

What is proven and what is not: **[docs/COVERAGE.md](docs/COVERAGE.md)**.

## Known limitations

- **Signature-based.** Parameters are checked against patterns; parameter tampering without an injection signature
  (e.g. changing `price=100` to `price=1`) is not detected. On CSIC 2010, recall is 25% for parameterized attacks with
  0 false positives.
- **Multipart:** only the filename is inspected, not the file contents.
- **Size:** values > 8 KB are not fully inspected (`flag` + 1 reputation point by default). This limit protects
  against the linear regex cost that still scales with size.
- **Hash ≠ authenticity.** Hashes prove the files match each other, not that the pack is genuine. If authenticity
  matters, record the sha256 of `integrity.json` (the runtime manifest) in your release pipeline and compare it before
  loading. `integrity.test.json` exists only in the repository and is not shipped.
- **CRLF.** A Windows checkout with `core.autocrlf=true` changes the bytes and makes the pack unloadable
  (fail-closed). `.gitattributes` requests `eol=lf`.
- **PCRE limits.** Values around 1 million characters can hit `pcre.backtrack_limit` in some rules; PHP throws
  `RuntimeException` instead of returning "no match". Catch it and block/quarantine.
- **Known rule gaps.** `ldapi.ldap_composite` does not fire on operators without an opening parenthesis; the payload
  is still caught by another class with a lower score. `redirect.redir_scheme` runs on view `n`, so `data:` in any
  parameter counts as a redirect.
- **Windows/PCRE.** Requires **64-bit** PHP and PCRE2 >= 10.23. If a pattern fails to compile, run
  `php artisan waffle:doctor`; since 0.1.1 it retries a compact translation automatically, and `pcre.jit=0` is the
  workaround when the PCRE2 build rejects a large pattern.

Full performance numbers and limits: [docs/COVERAGE.md](docs/COVERAGE.md).

## Documentation

| Document | Contents |
|---|---|
| [adapters/laravel/README.md](adapters/laravel/README.md) | Laravel setup, shadow → enforce, panel, proxies, Redis, bans |
| [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md) | Panel Basic auth, production checklist, troubleshooting |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Module map, "if X is wrong, change it here" |
| [docs/COVERAGE.md](docs/COVERAGE.md) | Evidence chain, what is tested, limits and performance |
| [docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md) | How to add or change rules |
| [SECURITY.md](SECURITY.md) | Vulnerability reporting policy |
| [CITATION.cff](CITATION.cff) | Citation metadata |
| [NOTICE](NOTICE) | Rule and Unicode/HTML5 table attribution |
| [LICENSE](LICENSE) | MIT license |

## Security and citation

Do not open a public issue containing exploit details. Use
[GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new) or contact the maintainer for a
private channel. Full policy: [SECURITY.md](SECURITY.md).

If you use Waffle in academic work, cite it using the metadata in [CITATION.cff](CITATION.cff).

## License

MIT — see [LICENSE](LICENSE).

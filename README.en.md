<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo-light.png">
  <img src="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo.png" alt="Waffle" width="320">
</picture>

### Application firewall for Laravel and PHP

Waffle inspects every request parameter inside your application, blocks injection attacks, dangerous uploads and open redirects,<br>
and shows each decision in a built-in dashboard. No proxy, no external service.

[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle?label=packagist&color=0f766e)](https://packagist.org/packages/rhyru9/waffle)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](#quick-start)
[![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-FF2D20?logo=laravel&logoColor=white)](#quick-start)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

[Quick start](#quick-start) · [Features](#features) · [How it works](#how-it-works) · [Dashboard](#dashboard) · [Documentation](#documentation)

**English** · [Bahasa Indonesia](README.md) · [中文](README.zh.md) · [Русский](README.ru.md)

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/dashboard-en-dark.webp">
  <img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/dashboard-en.webp" alt="Waffle dashboard" width="900">
</picture>

</div>

---

## Features

<table>
<tr>
<td width="33%" valign="top">

**381 detection rules**<br>
21 attack classes, from SQL injection and XSS to SSRF, SSTI and Log4Shell. Evasion variants included.

</td>
<td width="33%" valign="top">

**Shadow first, then enforce**<br>
Record what would be blocked, review it in the dashboard, and switch on blocking when you are confident.

</td>
<td width="33%" valign="top">

**Built-in dashboard**<br>
Events with per-parameter findings, bans and settings at `/waf`, in four languages.

</td>
</tr>
<tr>
<td width="33%" valign="top">

**Upload and redirect guards**<br>
Stops executable files, PHP hidden in images, zip slip, base64 files and redirects to other hosts.

</td>
<td width="33%" valign="top">

**IP reputation and bans**<br>
Escalating bans, optional rate limit, and the real client IP behind Cloudflare, load balancers and proxies.

</td>
<td width="33%" valign="top">

**One rule pack, two engines**<br>
Identical answers in PHP and JavaScript. Hash-locked rules, and an engine error never counts as "no match".

</td>
</tr>
</table>

## How it works

```mermaid
flowchart LR
    R([Request]) --> M{{Waffle middleware}}
    M -->|banned or rate-limited| X[403 / 429]
    M --> E[Read every parameter<br>query · body · JSON · cookies · headers · path]
    E --> S[Score each value<br>against 381 rules]
    E --> G[Upload and<br>redirect guards]
    S --> D{Decision}
    G --> D
    D -->|below threshold| A([Your application])
    D -->|attack| B[403 + incident ID]
    D -.->|every finding| P[(Dashboard<br>/waf)]
```

Each value gets a score per attack class. A score at or above `block_threshold` (4 by default) blocks the request in `enforce` mode, and the visitor sees a block page with an incident ID instead of the matched rule. Repeated attacks raise the client's reputation until the IP is banned: 10 minutes, then 1 hour, 1 day and 7 days.

<p align="center">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/blocked-en.webp" alt="What a blocked visitor sees: an incident ID, never the matched rule." width="560"><br>
<sub>What a blocked visitor sees: an incident ID, never the matched rule.</sub>
</p>

> [!TIP]
> Waffle adds a layer of defense in depth. Keep validating input, using parameterized queries and checking authorization in your application.

## Quick start

Requires PHP 8.2+ (64-bit, `mbstring`) and Laravel 11, 12 or 13.

**1. Install**

```sh
composer require rhyru9/waffle:^0.6
php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache   # verify and compile the rules; run on every deploy
```

**2. Start in shadow mode**

```dotenv
WAFFLE_MODE=shadow                     # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1   # see "Behind a proxy or CDN"
```

The firewall now runs on every request. It records everything and blocks nothing.

**3. Review, then enforce**

Open `/waf`, review the **Would block** events for a week or two, then switch to `enforce` from the dashboard or `.env` and run `php artisan config:cache`.

<details>
<summary><b>Behind a proxy or CDN</b></summary>
<br>

Forwarding headers are trusted only when the direct connection comes from `WAFFLE_TRUSTED_PROXIES`. A wrong value means bans hit the proxy instead of the client.

| Deployment | `WAFFLE_TRUSTED_PROXIES` |
|---|---|
| PHP-FPM directly, no proxy | empty |
| nginx or Caddy on the same machine | `127.0.0.1,::1` |
| Docker, Kubernetes, private load balancer | `private` |
| Behind Cloudflare | `cloudflare` (add `,private` if a local proxy sits behind it) |

With several application servers, use Redis (`WAFFLE_STORE=redis`).

</details>

<details>
<summary><b>Protect selected routes only</b></summary>
<br>

Set `WAFFLE_GLOBAL=false` and add the middleware where you need it:

```php
Route::middleware('waffle')->group(function () {
    // ...
});
```

</details>

<details>
<summary><b>Composer refuses the installation</b></summary>
<br>

Waffle ships attack signatures as detection data, which some malware scanners flag. See [SECURITY.md](SECURITY.md#flagged-by-malware-scanners) for how to inspect and allow the package.

</details>

## Dashboard

The dashboard at `/waf` shows activity over time, attack classes and top sources, every event with the parameter that triggered it, manual bans, and the settings you can change without a deploy. It is available in English, Indonesian, Chinese and Russian.

<table>
<tr>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/events-en.webp" alt="Events"><br>
<sub><b>Events</b> · filter by status, class and time</sub>
</td>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/event-en.webp" alt="Event detail"><br>
<sub><b>Event detail</b> · matched value, rules and client IP</sub>
</td>
</tr>
<tr>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/bans-en.webp" alt="IP bans"><br>
<sub><b>IP bans</b> · automatic and manual bans</sub>
</td>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/settings-en.webp" alt="Settings"><br>
<sub><b>Settings</b> · mode, thresholds and exclusions without a deploy</sub>
</td>
</tr>
</table>

Outside the `local` environment it stays closed until you enable Basic auth:

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'   # php artisan waffle:hash-password
```

The dashboard then requires HTTPS and throttles failed logins. Production checklist: [AUTH.md](adapters/laravel/AUTH.en.md).

## What it detects

| Group | Classes |
|---|---|
| **Injection** | SQL · NoSQL · LDAP · XPath · OS command · code · server-side template (SSTI) · CRLF and header |
| **Server-side** | SSRF · XXE · path traversal and file inclusion · Log4Shell (JNDI) · insecure deserialization |
| **Client-side** | XSS · open redirect · prototype pollution · CSV and formula injection |
| **Abuse and probing** | malicious uploads · GraphQL batching · reconnaissance probes · fuzzing |

The rules live in [`classes/`](classes), one file per class.

## Use without Laravel

<details>
<summary><b>PHP</b></summary>
<br>

```php
use Waffle\Inspector;

$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');   // once per process

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null, or ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

Also available: `classify($value)` without a parameter name, and `scoreClasses($param, $value)` for the score of every class.

</details>

<details>
<summary><b>JavaScript (Node 20+)</b></summary>
<br>

The JS engine is not on npm yet; use it from a checkout:

```js
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null, or { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

</details>

## Artisan commands

| Command | What it does |
|---|---|
| `waffle:cache` | Verify and compile the rules (`--clear` removes the cache) |
| `waffle:status` | Mode, thresholds, active bans, storage and proxies |
| `waffle:doctor` | Check PHP, PCRE, every rule, and the client IP source (proxies that do not write `X-Forwarded-For`), for support reports |
| `waffle:ban` · `waffle:unban` | Ban or unban an IP, IPv6 network or CIDR range |
| `waffle:prune` | Delete old events |
| `waffle:hash-password` | Create the dashboard password hash |

## Documentation

| | |
|---|---|
| **[Laravel guide](adapters/laravel/README.en.md)** | Rollout, configuration, real client IP, Redis, bans, uploads and redirects |
| **[Dashboard authentication](adapters/laravel/AUTH.en.md)** | Basic auth, production checklist, troubleshooting |
| **[All documentation](docs/README.md)** | Architecture, test coverage and accuracy, reputation tuning, rule workflow |

## Security

Please report vulnerabilities privately through [GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new), not in a public issue. See [SECURITY.md](SECURITY.md) for the full policy.

## License

MIT, see [LICENSE](LICENSE). Rule attribution is in [NOTICE](NOTICE). To cite Waffle, use [CITATION.cff](CITATION.cff).

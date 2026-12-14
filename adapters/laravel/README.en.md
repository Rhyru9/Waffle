<sub>[Waffle](../../README.en.md) › Laravel guide</sub>

# Waffle for Laravel

[Bahasa Indonesia](README.md) · **English** · [中文](README.zh.md) · [Русский](README.ru.md)

**On this page:** [Install](#install) · [Rollout](#recommended-rollout) · [Panel](#panel) · [Decisions](#how-decisions-are-made) · [Configuration](#configuration) · [Client IP](#real-client-ip-origin-ip) · [Redis](#redis) · [Bans](#bans) · [Commands](#commands) · [Notes](#behavior-notes)

Web Application Firewall inside the Laravel application: it inspects every request parameter (query, form, JSON,
cookies, selected headers, path segments) against 381 rules (21 classes), blocks attacks, bans IPs in escalating
steps, and ships an analytics panel at `/waf`.

No Python, Node, or external service required. Laravel 11, 12, 13; PHP 8.2+ 64-bit with `mbstring`.

## Install

```sh
composer require rhyru9/waffle
php artisan migrate
php artisan waffle:cache        # verify + compile the rules; also run this on every deploy
```

Pin the version with `composer require rhyru9/waffle:^0.6`.

> [!NOTE]
> If Composer refuses the installation because of a malware-scanner flag, see [SECURITY.md](../../SECURITY.md#flagged-by-malware-scanners).

Package discovery registers the service provider and installs the firewall on every request. The starting mode is
**shadow**: everything is recorded, nothing is blocked.

## Recommended rollout

1. Run in shadow for 1–2 weeks. Open `/waf`, review events. The "→ block/ban" column shows what would happen under
   enforce.
2. Mark false positives: exclude paths (`except.paths`) or raise `block_threshold`.
3. Switch to enforce from the panel (Settings) or with `WAFFLE_MODE=enforce`.

## Panel

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="../../docs/screenshots/dashboard-en-dark.webp">
  <img src="../../docs/screenshots/dashboard-en.webp" alt="Waffle dashboard" width="100%">
</picture>

`/waf` (change via `panel.path`). By default it only opens in the `local` environment. For production, pick one:

**Basic auth from `.env`** (no user table):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Create the hash with `php artisan waffle:hash-password`, then `php artisan config:cache`. The full guide, production
checklist, and troubleshooting are in **[AUTH.md](AUTH.md)** ([English](AUTH.en.md) · [中文](AUTH.zh.md) ·
[Русский](AUTH.ru.md)).

**Laravel Gate** (when the app already has users/roles):

```php
// app/Providers/AppServiceProvider.php, boot() method
Gate::define('viewWaffle', fn ($user) => $user->is_admin);
```

Both can be used together: Basic auth must pass, then the host Gate must also allow.

Contents: 24-hour summary (requests, flagged, blocked, active bans, hourly chart, attack classes, top IPs), event list
with filters, per-parameter finding details, manual ban/lift, and settings (mode, thresholds, reputation, failure
policy, exclusions). Panel settings override `config/waffle.php`.

<table>
<tr>
<td width="50%" valign="top">
<img src="../../docs/screenshots/events-en.webp" alt="Events"><br>
<sub><b>Events</b> · filter by status, class and time</sub>
</td>
<td width="50%" valign="top">
<img src="../../docs/screenshots/event-en.webp" alt="Event detail"><br>
<sub><b>Event detail</b> · matched value, rules and client IP</sub>
</td>
</tr>
<tr>
<td width="50%" valign="top">
<img src="../../docs/screenshots/bans-en.webp" alt="IP bans"><br>
<sub><b>IP bans</b> · automatic and manual bans</sub>
</td>
<td width="50%" valign="top">
<img src="../../docs/screenshots/settings-en.webp" alt="Settings"><br>
<sub><b>Settings</b> · mode, thresholds and exclusions without a deploy</sub>
</td>
</tr>
</table>

The panel time zone follows `WAFFLE_TIMEZONE`, then `APP_TIMEZONE`, then `app.timezone`. Recent Laravel skeletons
set `'timezone' => 'UTC'` in `config/app.php`, so the app ignores `APP_TIMEZONE`; the panel still uses it. Data is
still stored in `app.timezone`. The zone in use is shown in the panel footer.

The panel is available in Indonesian, English, Chinese and Russian. Pick a language in the panel footer; the choice is
stored in a cookie for that browser. Without a choice, the language follows `WAFFLE_PANEL_LOCALE` (default `auto`: the
browser language, then `app.locale`, then English).

### Block page

Blocked visitors see a page with the incident ID, time, IP and HTTP status; the reason and attack class are never
sent. There are three variants: blocked (403), banned IP (403) and rate limited (429, with a countdown from
`Retry-After`). JSON clients still receive `{message, incident}`; unless `response.message` is changed, `message` is
in the same language as the page (Accept-Language or `response.locale`).

<p align="center">
<img src="../../docs/screenshots/blocked-en.webp" alt="What a blocked visitor sees: an incident ID, never the matched rule." width="560"><br>
<sub>What a blocked visitor sees: an incident ID, never the matched rule.</sub>
</p>

The page is available in Indonesian, English, Chinese and Russian. The language is picked from the visitor's
`Accept-Language`, then `app.locale`, then English. To pin one language, set `WAFFLE_BLOCK_LOCALE=id|en|zh|ru`. To
change the wording, run `php artisan vendor:publish --tag=waffle-lang` and edit `lang/vendor/waffle/{locale}/blocked.php`.

## How decisions are made

| Step | Shadow | Enforce |
|---|---|---|
| IP currently banned | recorded | 403, not written to events (a flood does not fill the DB) |
| Parameter score ≥ `detect_threshold` (3) | recorded | recorded |
| Score ≥ `block_threshold` (4) | recorded, "→ block" | 403 + incident number |
| IP reputation ≥ `reputation.ban_threshold` (15) | recorded, "→ ban" | ban 10 min → 1 h → 1 day → 7 days |
| Engine fails on a malicious value | recorded | 403 (fail-closed, `on_error`) |
| Redis/cache unavailable | detection and bans from the database keep working; rate limit, reputation and statistics pause (reported once) | same |
| Value > 128 KB or past the budget | scanned in chunks, recorded as `oversize` | follows `limits.oversize_action` (default 403) |
| Upload of a file the server can execute | recorded as `upload`, "→ block" | 403, whatever `block_threshold` is |
| Redirect parameter pointing to another host | recorded as `redirect`, "→ block" | 403 (`redirect.action`: `block` by default, `flag`, `off`) |

Reputation = the sum of finding scores, halving every 10 minutes (`reputation.half_life`). One small finding means
nothing; a fast burst of attacks accumulates. A 403 response does not reveal the matching rule, only an incident number.

## Configuration

```sh
php artisan vendor:publish --tag=waffle-config
```

The most frequently changed: `mode`, `block_threshold`, `client_ip.trusted_proxies`, `except.paths`, `except.params`
(defaults: `password`, `_token`, ...), `except.ips` (CIDR and presets supported; empty by default), `inspect.headers`.

Uploads are checked separately from the score (`upload`): executable extensions (`shell.php`, also `shell.php.jpg`,
`shell.asp;.jpg`, `shell.php::$DATA`, `shell.php.`), `.htaccess`/`.user.ini`/`web.config`, files containing PHP code,
images carrying PHP code or a Phar stub, zip archive contents, also when other data precedes the archive (zip slip, symlinks, executable files;
archives with more than `upload.archive_max_entries` entries, 20,000 by default, are blocked whole; `upload.inspect_archives`), files sent as `data:` URIs or base64, file-name fields from chunked uploaders
(`resumableFilename`, `qqfilename`, ...) and, when the request carries a file, `name`, `path`, `key`, `ext`, ... fields
used to name it. Change the list with `upload.block_extensions`, restrict to an allowlist with
`upload.allow_extensions`, exempt routes with `upload.except_paths`, or turn it off with `WAFFLE_UPLOAD_GUARD=false`.
Validating file types in the application is still required.

Redirect parameters (`next`, `redirect_to`, `return_url`, `continue`, ...) that point to another host are checked
separately, reading the URL the way a browser does (`//evil`, `/\evil`, `/%09/evil`, `https://app@evil`,
`http:evil`). The request's host and the `APP_URL` host are always allowed; add others in `redirect.allowed_hosts`
(`*.example.com` = subdomains). `url`, `callback` and `redirect_uri` (OAuth) are deliberately not checked; change the
list in `redirect.params`. Set `WAFFLE_REDIRECT_GUARD=flag` to record only, or `off`.

## Real client IP (origin IP)

Waffle resolves the IP itself and does not depend on Laravel's `TrustProxies`. Forwarding headers are only read when
the direct connection (`REMOTE_ADDR`) comes from `client_ip.trusted_proxies`:

| Deployment | `WAFFLE_TRUSTED_PROXIES` |
|---|---|
| PHP-FPM directly, no proxy | empty |
| nginx/Caddy on the same machine (default) | `127.0.0.1,::1` |
| Docker, Kubernetes, private load balancer | `private` |
| Behind Cloudflare | `cloudflare` (add `,private` if there is a local proxy behind it) |

- Header order: `CF-Connecting-IP`, `True-Client-IP`, `X-Forwarded-For`, `Forwarded` (RFC 7239).
- `CF-Connecting-IP` and `True-Client-IP` are trusted only when the hop that delivered them is a public trusted proxy
  (e.g. the `cloudflare` preset). Behind a local nginx alone they are ignored: nginx passes on whatever the client sent.
- `X-Real-IP` is not read by default: nginx with `proxy_pass` and no `proxy_set_header` passes on the client's value,
  and a spoofed address from `except.ips` skips the firewall. Send `X-Forwarded-For`; add `x-real-ip` to
  `client_ip.headers` only if the proxy overwrites it.
- `X-Forwarded-For` is read from the right: the rightmost entry that is not a trusted proxy is the client. Entries to
  the left are written by the client itself and are ignored. A malformed entry stops the read (no guessing further
  left).
- Forwarding headers from an untrusted client are ignored and the event is marked `spoof` in the panel. An attacker
  cannot choose someone else's IP to be banned, and cannot escape a ban with a fake per-request IP.
- `php artisan waffle:doctor` checks the last 7 days of events: events from a trusted proxy without `X-Forwarded-For`,
  or whose IP came from `Forwarded`, mean the proxy does not write `X-Forwarded-For` and the client IP can be forged.
  `trusted_proxies` entries that are not an IP, CIDR or preset are reported too.
- IPv6 is normalized (`::ffff:1.2.3.4` becomes `1.2.3.4`, port and zone are dropped). Reputation and bans for IPv6
  apply to the whole `/64` network (`client_ip.ipv6_prefix`), since one subscriber holds one /64.

Events store the real IP, the direct connection IP (proxy), and the header it came from.

## Redis

```sh
composer require predis/predis      # or the phpredis extension
```

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=predis
WAFFLE_STORE=redis                   # default "auto": redis when CACHE_STORE=redis
```

With Redis, reputation is computed by a single Lua script inside Redis (read, decay, add, write in one atomic step)
using the Redis clock, so several application servers behind a load balancer share the same reputation, bans, rate
limits, and statistics. Because the addition happens inside one script, parallel requests from the same subject do not
overwrite each other, and every key gets its TTL in the same step so no state is left behind. The `cache` driver
(database/file/memcached) is atomic too: reputation is kept as a weighted sum that only needs the cache's `increment()`
(wrapped in a lock on the file store), so parallel requests do not overwrite each other. The differences: decay uses
each application server's clock, and a database cache on SQLite has a single writer. For many parallel requests use
Redis, or set `'transaction_mode' => 'IMMEDIATE'` (PHP >= 8.4) on the SQLite connection.

| Redis key | Contents | TTL |
|---|---|---|
| `waffle:rep:{subject}` | hash `p` (points), `t` (time) | 10 × half-life |
| `waffle:ban:{subject}` | ban status (JSON) or `0` = not banned | until the ban ends (max. 1 day) / 60 s |
| `waffle:ban-ranges` | list of active CIDR bans | 60 s |
| `waffle:rate:{subject}:{window}` | rate-limit counter | window length |
| `waffle:stats:{YmdH}:{counter}` | hourly counter | 8 days |

## Bans

- Automatic from reputation: 10 minutes → 1 hour → 1 day → 7 days for repeat offenders (`reputation.ban_durations`).
- Manual: single IP, IPv6 network, or CIDR range (`waffle:ban 198.51.100.0/24`, or from the panel).
- Rate limit (`WAFFLE_RATE_LIMIT=true`, default 300 requests/60 seconds per subject): exceeding the limit returns 429
  with `Retry-After` and reputation points per request, so a sustained flooder is eventually banned. Only the first
  request that exceeds the limit is written to events.

To install only on specific routes: `WAFFLE_GLOBAL=false`, then use the `waffle` middleware.

## Commands

| Command | Purpose |
|---|---|
| `waffle:cache` / `waffle:cache --clear` | compile the rules into `bootstrap/cache/waffle-pack.php`, or `storage/framework` when that folder is read-only (~160 ms → a few ms per request); fails when neither is writable |
| `waffle:status` | mode, thresholds, active bans, state driver, trusted proxies, rate limit |
| `waffle:ban {ip/cidr} --minutes= --reason=` | manual ban (empty = permanent) |
| `waffle:unban {ip/cidr}` | lift a ban + reset reputation (IPv6: the whole /64) |
| `waffle:prune --days=` | delete old events; scheduled daily automatically via `schedule:run` (disable: `WAFFLE_AUTO_PRUNE=false`) |
| `waffle:hash-password` | create a hash for `WAFFLE_PASSWORD_HASH` (panel auth) |
| `waffle:doctor` | print PHP/PCRE/bitness/JIT and test compiling every rule |

## Storage

- `waffle_events`: only requests that produce a finding (value snippets ≤ 512 bytes, not the full value).
- `waffle_bans`, `waffle_settings`.
- Fast state (reputation, ban status, rate limit, counters): Redis or the Laravel cache, see the Redis section.

## Behavior notes

- **Multipart bodies.** The injection rules read only the file name; the upload guard checks contents for executable
  code and archives (`upload` under [Configuration](#configuration)). Binary bodies (`application/octet-stream`,
  `image/*`, ...) are not inspected; text bodies (XML, `text/plain`, JSON under any Content-Type) are inspected as `_raw`.
- **Exceptions.** `except.params` skips scalar values with exactly the same name, case included: `password[$ne]=1`
  and `PASSWORD=...` are still inspected. `except.cookies` skips
  only cookies whose content is Laravel-encrypted; other cookies with a matching name are still inspected.
- **Sensitive fields.** Values of parameters named like a password, token or card data (`new_password`, `user[pass]`,
  `api_key`, `otp`, `cvv`, ...) are still inspected, but stored in events as `[redacted]`.
- **Request counter.** With the `database` or `file` cache, the dashboard's request counter is sampled (one request in
  ten writes) and is an estimate; flagged and blocked counts stay exact. Redis counts every request.
- **Rate limit.** The built-in rate limit is per IP; per-account or per-endpoint limits belong in the application.

Measured accuracy and size limits: [docs/COVERAGE.md](../../docs/COVERAGE.md).

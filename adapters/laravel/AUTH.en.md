<sub>[Waffle](../../README.en.md) › [Laravel guide](README.en.md) › Dashboard authentication</sub>

# Waffle panel auth

[Bahasa Indonesia](AUTH.md) · **English** · [中文](AUTH.zh.md) · [Русский](AUTH.ru.md)

The `/waf` panel is an operational tool: it shows payloads, IPs, and settings that can turn the firewall off. Never leave it open in production.

Waffle provides two ways to lock the panel:

| Method | Fits | Controlled by |
|---|---|---|
| **Basic auth from `.env`** | One admin, no user table, quick to set up | `WAFFLE_AUTH`, `WAFFLE_USER`, `WAFFLE_PASSWORD`/`WAFFLE_PASSWORD_HASH` |
| **Laravel Gate `viewWaffle`** | Apps that already have users/roles, SSO, or multiple admins | `Gate::define('viewWaffle', …)` in the host app |

Both can be used together. When `WAFFLE_AUTH=true`, Basic auth must pass **and** the Gate (if the host defines one) must allow. If the Gate is not defined, Waffle uses a default Gate that allows requests that already passed Basic auth.

> **Host Gate and Basic auth:** Waffle's Basic auth **does not** create a Laravel user. If the host defines a Gate like `fn ($user) => $user->isAdmin()`, `$user` will be `null` and the panel can 403 even with correct credentials. When using Basic auth alone, define a Gate that allows guests/null, or do not define a Gate at all.

> **`@can('viewWaffle')` outside the panel:** with `WAFFLE_AUTH=true`, the default Gate is only `true` on panel requests that already passed auth. Links on host pages that use `@can('viewWaffle')` will disappear. Show the panel link explicitly, or define your own host Gate.

> **Important:** `WAFFLE_AUTH=false` does not mean the panel is public. The panel falls back to the `viewWaffle` Gate; by default the Gate only allows `APP_ENV=local`. If the host defines a Gate that is always `true`, the panel becomes public — that is the host's responsibility.

---

## Quick start

### 1. Fill in `.env`

Safest option (hash):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Or a plain password (easier, less safe because the real value is stored in the environment):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD='long-unique-hard-to-guess-phrase'
```

If both are set, **`WAFFLE_PASSWORD_HASH` is used**.

### 2. Create a password hash

```sh
php artisan waffle:hash-password
# enter the password twice when prompted (not shown on screen)
```

The command rejects passwords under 16 characters. Paste the result into `.env` with single quotes (the hash contains `$`).

Alternative without artisan:

```sh
php -r "echo password_hash('your-long-password', PASSWORD_DEFAULT), PHP_EOL;"
```

### 3. Reload the configuration

```sh
php artisan config:clear     # local
# or, in production:
php artisan config:cache
```

If you use Octane/queue workers, restart the processes so the new environment is read.

### 4. Open the panel

```
https://your-app.example/waf
```

The browser will ask for username/password. There is no login page and no extra session: credentials are sent on every panel request.

---

## `.env` variables

| Variable | Default | Meaning |
|---|---|---|
| `WAFFLE_AUTH` | `false` | `true` = require Basic auth for all panel routes. |
| `WAFFLE_USER` | — | Panel username. Required when auth is enabled. Do not use a colon (`:`); if present, the panel rejects with 503 because `:` is the Basic auth separator. |
| `WAFFLE_PASSWORD` | — | Plain password. Used when the hash is empty. |
| `WAFFLE_PASSWORD_HASH` | — | `password_hash()` hash; takes precedence over the plain password. |
| `WAFFLE_AUTH_REALM` | `Waffle panel` | Realm text in the browser prompt. Only letters, digits, spaces, `. _ -`. |
| `WAFFLE_AUTH_MAX_ATTEMPTS` | `10` | Maximum failed attempts per IP subject (IPv6 per prefix) in one window. |
| `WAFFLE_AUTH_DECAY_SECONDS` | `60` | Rate-limit window length (seconds). |
| `WAFFLE_AUTH_REQUIRE_HTTPS` | `true` except `APP_ENV=local`/`testing` | Reject non-HTTPS access with 403. |

All values are read through `config/waffle.php`, so they are safe for `php artisan config:cache`.

---

## Security behavior

### Credential comparison

- Username is compared with `hash_equals()` (constant-time).
- Password hash is verified with `password_verify()`; plain password with `hash_equals()`.
- Both parts are always evaluated so response time does not reveal which part is wrong.
- There is no "username not found" vs "wrong password" message; everything is `401 Authentication required.`

### Rate limit

- Key: `waffle-panel-auth:{subject}`. The subject uses the real IP according to Waffle's `client_ip` config; IPv6 is grouped per prefix (`client_ip.ipv6_prefix`, default `/64`) so an attacker cannot rotate addresses within one network.
- After `WAFFLE_AUTH_MAX_ATTEMPTS` failures within `WAFFLE_AUTH_DECAY_SECONDS`, the next request gets **429** + `Retry-After`.
- The initial challenge without credentials (browser handshake) does **not** count; only requests carrying credentials increase the counter.
- A successful login clears the counter.
- The IP follows `WAFFLE_TRUSTED_PROXIES` (same `ClientIp` logic as the firewall). Behind a proxy/CDN, configure `WAFFLE_TRUSTED_PROXIES` correctly; otherwise all visitors may look like one proxy IP and affect each other's rate limit. Laravel's `TrustProxies` is still required for the HTTPS check.
- The rate limit uses the Laravel cache. Use a **persistent** store (`redis`, `database`, or `file`), not `array`; with `array` the counter is lost every request and brute-force protection does not work. For more than one server, use a shared cache (Redis/database); `file` is per server.

### Fail-closed

When `WAFFLE_AUTH=true` but `WAFFLE_USER` is empty/contains `:`, there is no password/hash, or `WAFFLE_PASSWORD_HASH` is not a recognized hash:

- The panel responds **503** and logs one report.
- The panel does **not** open. This is intentional: a misconfiguration must not let anyone turn the firewall off.

### HTTPS required

When `WAFFLE_AUTH_REQUIRE_HTTPS=true` and the request is not HTTPS:

- The panel responds **403** before checking credentials.
- Basic auth sends credentials (base64) on every request. Without TLS, credentials can be read on the network.

Behind a TLS reverse proxy, `$request->isSecure()` depends on Laravel's `TrustProxies`. If the panel refuses access even though the URL is HTTPS:

1. Fix `TrustProxies` (preferred), or
2. Set `WAFFLE_AUTH_REQUIRE_HTTPS=false` consciously, or
3. Terminate TLS in the application.

### Response headers

Panel responses that pass auth are given:

```
Cache-Control: no-store, private
X-Robots-Tag: noindex, nofollow
```

Panel pages also use `<meta name="robots" content="noindex, nofollow">`.

---

## Access matrix

| `WAFFLE_AUTH` | `viewWaffle` Gate | Result |
|---|---|---|
| `false` | not defined (default) | Only `APP_ENV=local`. |
| `false` | defined by host | Follows the host Gate. |
| `true` | not defined (default) | Correct Basic auth → allowed; wrong → 401; too many → 429. |
| `true` | defined by host | Basic auth **and** the host Gate must pass. |

Note: Waffle's default Gate reads the `waffle.panel.authenticated` flag set by the middleware after Basic auth succeeds. If the auth middleware is removed from the route (e.g., the host overrides `panel.middleware`), the default Gate goes back to allowing only `local`.

`except.ips` and `except.paths` only affect WAF inspection, **not** panel Basic auth. The panel path itself is automatically excluded from the WAF (including the ban check) so an admin is not locked out when they need to lift a ban, but it remains behind Basic auth.

---

## Production checklist

- [ ] **HTTPS enabled** and `WAFFLE_AUTH_REQUIRE_HTTPS=true` (the default is `true` in staging/production).
- [ ] Unique password, at least 16 characters (better a random 24+ character phrase), not used on other services. For bcrypt, use a phrase ≤ 72 bytes so it is not truncated.
- [ ] Use `WAFFLE_PASSWORD_HASH`, not a plain password.
- [ ] `.env` is not in git; strict file permissions (e.g. `chmod 600 .env`). `bootstrap/cache/config.php` also contains the hash/password; protect its permissions.
- [ ] Limit CLI/server access; Basic auth only protects HTTP.
- [ ] `WAFFLE_AUTH=true` and `WAFFLE_USER` filled; test login in staging.
- [ ] `php artisan config:cache` after changing `.env`; restart Octane/workers.
- [ ] `WAFFLE_TRUSTED_PROXIES` (rate-limit/WAF subject) and Laravel `TrustProxies` (HTTPS check) are correct behind a CDN/LB.
- [ ] `CACHE_STORE` is persistent (redis/database/file), not `array`, so the rate limit works.
- [ ] Laravel session cookies `Secure` + `HttpOnly` (`SESSION_SECURE_COOKIE=true` in production) because the panel uses the `web` middleware.
- [ ] The panel is not indexed by search engines (`noindex` is already set).
- [ ] Credential rotation: change `.env` → `config:cache` → restart; tell other admins.
- [ ] Watch logs for `503 Panel authentication is not configured` (misconfiguration) and spikes of 429.
- [ ] Restrict network access if possible (VPN, IP allowlist at the firewall/reverse proxy) as an extra layer.
- [ ] Do not share the panel URL; the panel shows payloads and settings.

---

## Basic auth limitations

- No explicit logout; the browser keeps credentials until closed (or the credential cache is cleared).
- No 2FA, per-user audit, or roles. For those, use a Gate + the host's user/SSO system.
- Credentials are sent on every request; TLS is required.
- Basic auth does not protect CLI/server access: anyone who can run `php artisan`, read `.env`, or read `bootstrap/cache/config.php` can change credentials or ban IPs. Protect the server and file permissions.
- After changing the password, the browser may keep sending old cached credentials; close all windows or clear the Basic auth credential cache.
- One username for all admins. If you need multiple admins with different rights, use a Gate.
- Rate limit is per IP subject (IPv6 per prefix), not per username; an attacker with many IPs/prefixes can still try, so the password must be strong.

If your needs include any of these, use a **Laravel Gate** (and keep Basic auth enabled as a second layer if desired).

---

## Troubleshooting

| Symptom | Common cause | Fix |
|---|---|---|
| Repeated login prompt | Wrong password; hash misquoted; `config:cache` not run | Check `.env`, regenerate the hash, `config:cache`, restart. |
| 503 | `WAFFLE_AUTH=true` but user/password empty | Fill `WAFFLE_USER` and `WAFFLE_PASSWORD(_HASH)`. |
| 403 even though the URL is HTTPS | `require_https` enabled and `TrustProxies` not correct | Fix `TrustProxies` or set `WAFFLE_AUTH_REQUIRE_HTTPS=false`. |
| No prompt, continuous 401 | Apache/FastCGI strips the `Authorization` header | Enable `CGIPassAuth On` (Apache 2.4.13+) or forward the `Authorization` header to PHP-FPM; test with `curl -u`. |
| Continuous 429 | Too many failed attempts from that IP/subject | Wait for `Retry-After`, then try again; during testing, clear state with `php artisan cache:clear`. |
| Panel stays open without login | `WAFFLE_AUTH` not read (config cache) or host overrides route/middleware | `config:cache`, check `php artisan route:list --path=waf -v`, make sure `waffle.panel.auth` is present. |
| Panel link missing on host pages | `@can('viewWaffle')` evaluated outside the panel request when auth is active | Show the link explicitly or define a host Gate. |
| Host Gate rejects after login | Host Gate does not allow user/null | Adjust the Gate; Basic auth is not a replacement for host authorization. |

---

## For package developers

Files involved:

| File | Role |
|---|---|
| `config/waffle.php` | `panel.auth` block (env + defaults). |
| `src/Http/Middleware/WafflePanelAuth.php` | Basic auth, rate limit, HTTPS, fail-closed. |
| `src/WaffleServiceProvider.php` | `waffle.panel.auth` alias, middleware wiring, default Gate. |
| `src/Console/HashPasswordCommand.php` | `php artisan waffle:hash-password`. |
| `routes/panel.php` | 12 panel routes (dashboard, assets, events, bans, settings). |

Panel middleware order: `waffle.panel.auth` → host middleware (`panel.middleware`, default `web`) → `can:viewWaffle`. Auth is deliberately first so requests without credentials do not start a session/CSRF and the rate limit applies to every method; host middleware and the Gate only run after auth passes. If the host needs middleware that must run before auth (e.g. IP allowlist), put it in global middleware or the reverse proxy, not in `panel.middleware`. The auth middleware reads config at request time (not at boot), so it is safe to test and safe when config is cached.

Adding another auth method (e.g. TOTP) should be a separate middleware that also marks `waffle.panel.authenticated`, then place it before `can:viewWaffle`.

Do not add custom panel routes under the `panel.path` prefix without the same middleware group (`waffle.panel.auth` + `can:viewWaffle`). Such routes are unprotected. The Basic auth realm should be unique (`WAFFLE_AUTH_REALM`) so the browser does not reuse credentials for another area on the same origin.

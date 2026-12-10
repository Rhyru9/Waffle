# Security Policy

Waffle is a parameter-level detection layer for web applications. It is **not a replacement** for input validation, parameterized queries, authentication, or access control.

## Supported versions

Waffle is pre-1.0. Security fixes are provided only for the **latest 0.6.x release** and the **`develop`** branch (the default branch). Older releases do not get backports.

## Reporting a vulnerability

**Do not open a public issue containing exploit details.** Report through GitHub Security Advisories:

<https://github.com/Rhyru9/Waffle/security/advisories/new>

If that link does not work, contact the maintainer through their GitHub profile ([@Rhyru9](https://github.com/Rhyru9)) and ask for a private channel. Reports may be written in English or Indonesian.

Please include:

- the affected version or commit, plus your PHP/Node/Laravel versions;
- minimal reproduction steps (request, configuration, or command);
- expected vs. actual behavior, and the impact;
- relevant logs or stack traces, with credentials, tokens, `APP_KEY`, and personal data redacted.

## Response and disclosure

These are targets, not an SLA: acknowledgement within **3 business days**, initial triage within **10 business days**, and a fix with coordinated disclosure within **90 days** (or as agreed, depending on severity). Please allow time for a fix before publishing. Credit is given if you want it; tell us the name or link to use. Let us know if the vulnerability is being actively exploited. There is no bounty program.

## Scope

**In scope**, when the issue comes from Waffle's own code:

- the PHP and JS engines, the rule pack, `pack.json`, `integrity.json`, and the loading path;
- the Laravel adapter: middleware, bans/reputation, rate limiting, the `/waf` panel, and panel Basic auth;
- integrity or supply-chain bypasses, information disclosure, XSS/CSRF/authorization flaws in the panel, path traversal, and object injection;
- ReDoS/DoS triggerable by ordinary input;
- **systematic** bypasses of documented guarantees, for example one technique that defeats an entire rule class or circumvents fail-closed.

**Out of scope**:

- vulnerabilities in the host application, framework, PHP/Node, or third-party dependencies (report them upstream);
- deployment misconfiguration (leaked `APP_KEY`, exposed stores, wrong `WAFFLE_TRUSTED_PROXIES`, panel served over HTTP, writable `bootstrap/cache`), unless Waffle makes the impact worse;
- social engineering, physical access, volumetric DDoS, and end-of-life PHP/Node versions.

Bypassing a single rule with a single payload is a rule gap, not a vulnerability: Waffle is signature-based (see [Known limitations](docs/COVERAGE.md#7-known-limitations)). You may report it through the same channel; it is handled as a rule fix with a test vector.

## Flagged by malware scanners

Waffle is a detection library, so `classes/` deliberately contains attack signatures as data (for example PowerShell `-enc`, `/dev/tcp`, cloud metadata endpoints, serialized-object markers). The package never executes them, has no install-time lifecycle scripts, and makes no outbound connections of its own; the only network I/O is the host application's Redis connection when it is enabled.

Since v0.2.0, the Composer dist includes only `fixtures/inspect.json` from `fixtures/`. The test corpus (`regression.json`, `vectors/`, `catalog/`, `bad-packs.json`) exists only in the repository, is locked by `integrity.test.json`, and is verified by `node tools/integrity.mjs --check` in CI. `integrity.json` locks only the files that ship in the dist.

<!-- temporary: remove this paragraph once the malware flag is cleared -->
If Composer 2.10+ refuses installation because of a malware flag, inspect the package first (the release zip on GitHub). If you are satisfied, exempt this package in your project's `composer.json`:

```json
{
    "config": {
        "policy": {
            "malware": { "ignore": ["rhyru9/waffle"] }
        }
    }
}
```

Do not disable the whole policy (`"block": false`).

## Safe harbor

We will not pursue legal action over good-faith security research, as long as you:

- only test systems you own or have written permission to test (your own lab is better than someone else's production);
- do not damage, modify, or delete data, access other users' data, or maintain access;
- do not attack third-party infrastructure, and comply with applicable law.

## Recommended configuration

- Panel: `WAFFLE_AUTH=true`, a strong password (hash), and HTTPS. See [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md).
- Set `WAFFLE_TRUSTED_PROXIES` to match your topology, and make sure the proxy sanitizes forwarding headers sent by clients.
- Protect `APP_KEY`, `.env`, and `bootstrap/cache` (it holds a PHP file that is `require`d).
- Use `WAFFLE_STORE=redis` for shared state, and never a store writable by untrusted parties.

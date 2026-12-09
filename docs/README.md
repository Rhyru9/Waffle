<sub>[Waffle](../README.en.md) › Documentation</sub>

# Documentation

Start with the [project README](../README.en.md) for installation. The pages below go deeper, grouped by what you need.

## Guides

Step-by-step instructions for running Waffle in an application.

| Page | Read it when |
|---|---|
| [Laravel guide](../adapters/laravel/README.en.md) | You are rolling Waffle out: configuration, real client IP, Redis, bans, uploads, redirects |
| [Dashboard authentication](../adapters/laravel/AUTH.en.md) | You are opening `/waf` in production |
| [Fields that contain code](EXCEPT-PARAMS.md) <sup>ID</sup> | A field legitimately holds code, markdown, logs or filters and gets flagged |
| [Reputation and ban tuning](REPUTATION.md) <sup>ID</sup> | Bans trigger too early or too late for your traffic |

## Reference

| Page | Contents |
|---|---|
| [Coverage, accuracy and known limitations](COVERAGE.md) | What each test gate proves, measured detection per class, size limits |
| [Security policy](../SECURITY.md) | Supported versions, reporting, scope, malware-scanner flags, recommended configuration |

## Contributing

| Page | Contents |
|---|---|
| [Architecture](ARCHITECTURE.md) | Module map: where each behavior lives and which test proves it |
| [Rule change workflow](RULE-WORKFLOW.md) | How to add or change a rule without breaking the hash locks |

<sup>ID</sup> Written in Indonesian. The Laravel guide and dashboard authentication pages are available in
[Bahasa Indonesia](../adapters/laravel/README.md), [English](../adapters/laravel/README.en.md),
[中文](../adapters/laravel/README.zh.md) and [Русский](../adapters/laravel/README.ru.md).

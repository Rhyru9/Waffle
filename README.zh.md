# Waffle

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo-light.png">
    <img src="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo.png" alt="Waffle" width="360">
  </picture>
</p>

**面向 PHP 与 JavaScript 的参数级 WAF。** Waffle 检查每一个请求参数（查询字符串、表单、JSON、Cookie、指定请求头、路径段），并返回攻击类别、分数和命中的规则族。PHP 与 JS 引擎运行相同的规则。

[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2-777BB4.svg)](#安装)
[![Node](https://img.shields.io/badge/Node-%E2%89%A520-339933.svg)](#独立使用)
[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle.svg)](https://packagist.org/packages/rhyru9/waffle)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)

[安装](#安装) · [独立使用](#独立使用) · [面板](#面板) · [限制](#已知限制) · [文档](#文档)

[Bahasa Indonesia](README.md) · [English](README.en.md) · **中文** · [Русский](README.ru.md)

---

## 这是什么

**运行在应用内部**的检测与拦截层，而不是网络设备。它可安装在 Laravel 中（中间件、IP 信誉、封禁、`/waf` 面板），也可作为库被 PHP 和 Node 调用。不需要外部服务、Python 或 CDN。

检测类别：SQLi、XSS、命令/代码注入、路径遍历、SSRF、XXE、反序列化、NoSQL/LDAP/XPath 注入、SSTI、CRLF、JNDI、开放重定向、原型污染、CSV 注入、侦察、危险上传、GraphQL 以及模糊测试（格式化字符串、溢出）。完整列表见 `classes/` 目录。

- **两套引擎，同一答案。** 两者都在同一回归语料上测试。答案变化会以差异形式出现，必须有意地重新录制。
- **规则由哈希锁定。** `pack.json` 和 `integrity.json` 锁定规则；文件发生变化时会在加载阶段被拒绝。
- **失败关闭（fail-closed）。** 引擎在恶意值上出错时绝不会被当作“不匹配”；Laravel 适配器会直接拦截。

> Waffle 不能替代输入校验、参数化查询、身份认证或访问控制。

## 安装

前提：PHP 8.2+（含 `mbstring`）、Laravel 11/12/13、Composer。

```sh
composer require rhyru9/waffle
php artisan migrate        # waffle_events、waffle_bans、waffle_settings
php artisan waffle:cache   # 校验哈希并编译规则
```

`.env`：

```
WAFFLE_MODE=shadow                    # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1
```

初始模式为 `shadow`：记录一切，不拦截任何请求。打开 `/waf`，数据足够后切换到 `enforce`（通过面板或 `.env`），然后运行 `php artisan config:cache`。

Service provider 会自动注册，防火墙对所有请求生效。若只想用于部分路由，设置 `WAFFLE_GLOBAL=false` 并使用 `Route::middleware('waffle')`。

锁定版本：`composer require rhyru9/waffle:^0.5`。更新后以及每次部署时都要运行 `php artisan waffle:cache`；否则第一个请求会加载并编译规则（约 160 ms）。

<!-- 临时：malware 标记撤销后删除 -->
> Composer 2.10+ 会拒绝被 malware 扫描器标记的版本。Waffle 将攻击特征作为检测数据随包发布。若安装被拒绝，请参阅 [SECURITY.md](SECURITY.md)。

### 位于代理之后

只有当直接连接来自 `WAFFLE_TRUSTED_PROXIES` 时，转发头才会被信任。配置错误会导致封禁命中代理 IP，或客户端 IP 可被伪造。

| 部署方式 | 值 |
| --- | --- |
| PHP-FPM 直接运行，无代理 | 空 |
| 同机 nginx/Caddy | `127.0.0.1,::1` |
| Docker / Kubernetes / 私有 LB | `private` |
| Cloudflare 之后 | `cloudflare`（若前面还有本地代理，则加 `,private`） |

多台应用服务器请使用 Redis（`WAFFLE_STORE=redis`）。详见 [adapters/laravel/README.md](adapters/laravel/README.md)。

## 独立使用

PHP：

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Waffle\Inspector;

$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null，或 ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

`load()` 会校验完整性并编译所有模式。每个进程调用一次。需要 PCRE2 ≥ 10.23。另有 `classify($value)`（不带参数名）和 `scoreClasses($param, $value)`（按类别评分）。

Node ≥ 20（ESM）。JS 引擎尚未发布到 npm；请从 checkout 使用：

```js
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null，或 { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

## 面板

面板位于 `/waf`（可通过 `panel.path` 修改）：概览、带参数级发现的事件、手动封禁、模式和阈值设置。默认仅在 `local` 环境开放。生产环境请启用 Basic 认证：

```
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

用 `php artisan waffle:hash-password` 生成哈希。面板在 `local`/`testing` 之外强制 HTTPS，并限制失败登录次数。修改 `.env` 后运行 `php artisan config:cache`。生产检查清单：[adapters/laravel/AUTH.md](adapters/laravel/AUTH.md)。

## Artisan 命令

| 命令 | 作用 |
| --- | --- |
| `waffle:cache` | 校验并编译规则（`--clear` 删除缓存）。 |
| `waffle:status` | 模式、阈值、活动封禁、状态驱动、代理。 |
| `waffle:doctor` | 检查 PHP/PCRE/JIT 并编译所有规则，用于支持报告。 |

其他命令（`waffle:ban`、`waffle:unban`、`waffle:prune`、`waffle:hash-password`）和完整配置见 [adapters/laravel/README.md](adapters/laravel/README.md)。

## 已知限制

- **基于特征。** 没有注入特征的参数篡改（例如把 `price=100` 改成 `price=1`）不会被检测到。在 CSIC 2010（test split，9,713 个带参数攻击）上：检测召回率 28.0%，拦截召回率 27.0%，8,039 个正常请求 0 误报。通过 Laravel 适配器（同时检查路径、cookie 和 User-Agent；默认排除 `password`），在全部 12,490 个攻击（包括无参数攻击）上：检测 31.7%，拦截 20.8%，18,021 个正常请求 0 误报。
- **上传文件：** 注入规则只读取文件名，不读取内容。Laravel 适配器的上传防护会检查文件内容中服务器可能执行的部分（PHP 代码、图片中的 PHP、zip 内容），但不检查注入载荷。
- **大小：** 不超过 128 KB 的值整体扫描（`limits.max_value_bytes`，每个请求预算 512 KB，见 `limits.max_scan_bytes`）。更大的值按块扫描，但视为未完整扫描，在 enforce 模式下被拦截（`limits.oversize_action`，默认 `block`）。
- **原始 body：** PHP 未解析的 body，只要内容是文本（合法 UTF-8 且无 NUL 字节），无论 Content-Type 如何都作为 `_raw` 检查。二进制 body（图片、zip、PDF）不检查。
- **哈希 ≠ 真实性。** 哈希只保证文件之间相互匹配，不保证规则包是正版。若真实性重要，请在发布流水线中记录 `integrity.json`（运行时清单）的 sha256，并在加载前比对。`integrity.test.json` 只存在于仓库中。
- **CRLF。** Windows 上 `core.autocrlf=true` 的检出会改变字节，规则包会被拒绝。`.gitattributes` 要求 `eol=lf`。
- **PCRE 限制。** 约 100 万字符的值可能触发 `pcre.backtrack_limit`；PHP 会抛出 `RuntimeException`，而不是返回“不匹配”。请捕获并拦截或隔离。
- **Windows。** 需要 64 位 PHP 和 PCRE2 ≥ 10.23。若出现 `pola gagal dikompilasi`，请运行 `php artisan waffle:doctor`。

完整限制和性能数据：[docs/COVERAGE.md](docs/COVERAGE.md)。

## 文档

- [adapters/laravel/README.md](adapters/laravel/README.md)：Laravel 安装、shadow → enforce、代理、Redis、封禁、配置
- [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md)：面板 Basic 认证与故障排查
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)：模块地图
- [docs/COVERAGE.md](docs/COVERAGE.md)：测试范围、限制、性能
- [docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md)：修改规则并运行测试（回归、向量、目录语料和 `integrity.test.json` 只存在于仓库，不随 Composer 包发布）

## 安全、引用、许可证

请勿在公开 issue 中披露漏洞细节；请使用 [GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new)。完整政策：[SECURITY.md](SECURITY.md)。引用：[CITATION.cff](CITATION.cff)。MIT 许可证：[LICENSE](LICENSE)；规则归属见 [NOTICE](NOTICE)。

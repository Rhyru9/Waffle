# Waffle

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/logo-light.png">
    <img src="assets/logo.png" alt="Waffle" width="360">
  </picture>
</p>

**面向 PHP 与 JavaScript 的参数级 WAF。** Waffle 检查每一个请求参数——查询字符串、表单、JSON、Cookie、指定请求头和
路径段——并给出攻击类别、分数以及命中的规则族。21 个类别共 251 条规则，由两套引擎（PHP 与 JS）执行，并经过测试
保证两者的判定完全一致。

[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2-777BB4.svg)](#安装)
[![Node](https://img.shields.io/badge/Node-%E2%89%A520-339933.svg)](#php-与-javascript-引擎)
[![Version](https://img.shields.io/badge/version-0.2.0-blue.svg)](pack.json)
[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle.svg)](https://packagist.org/packages/rhyru9/waffle)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)

[安装](#安装) · [快速开始](#laravel-快速开始) · [Laravel 集成](#laravel-集成) ·
[面板](#面板) · [文档](#文档) · [安全](SECURITY.md)

[Bahasa Indonesia](README.md) · [English](README.en.md) · **中文** · [Русский](README.ru.md)

---

## 这是什么

Waffle 是**运行在应用内部**的检测与拦截层，而不是网络设备。它适合装在 Laravel 中（中间件、IP 信誉、分级封禁、
`/waf` 面板），也可以作为库被 PHP 和 Node 直接调用。规则与引擎不依赖外部服务、Python 或 CDN。

保证如下：

- **两套引擎，同一答案。** PHP 与 JS 引擎在加载时翻译 Python `re` 正则方言，并在数千个相同用例上测试。任何答案
  变化都会以差异的形式出现，必须被有意地重新录制。
- **规则由哈希锁定。** `pack.json` 保存每个类别文件的 sha256；`integrity.json` 锁定随 dist 发布的运行时文件，
  `integrity.test.json` 锁定仓库中的测试语料。改变行尾（CRLF）的检出会被拒绝，而不是被半对半错地读取。
- **失败关闭（fail-closed）。** 引擎在恶意值上出错时绝不会被当作“不匹配”；Laravel 适配器会直接拦截。

> Waffle **不能替代**输入校验、参数化查询、身份认证或访问控制。它捕获的是注入特征；没有注入特征的参数篡改不会被
> 检测到（见[已知限制](#已知限制)）。

| 部分 | 内容 |
|---|---|
| `pack.json`、`classes/`、`integrity.json` | 规则 + 运行时哈希锁 |
| `integrity.test.json`、`fixtures/` | 测试语料哈希锁（仓库/CI；不进入 Composer dist） |
| `engines/php`、`engines/js` | 检测引擎 |
| `adapters/laravel` | Laravel 防火墙：中间件、IP 信誉、封禁、面板、Artisan 命令 |
| `fixtures/`、`schema/` | 规则契约（向量、回归、schema） |
| `tools/` | 开发者工具（完整性、回归录制、方言检查） |

<details>
<summary><b>规则覆盖——251 条规则 / 21 个类别</b></summary>

| 类别 | 规则数 | 检测内容 |
|---|---:|---|
| `sqli` | 68 | SQL 注入（union、堆叠、注释、十六进制字面量、`ORDER BY`） |
| `cmdi` | 37 | 命令注入（shell、Windows `cmd`、PHP exec、命令替换） |
| `traversal` | 20 | 路径遍历、LFI/RFI、敏感文件、空字节、特殊编码 |
| `codei` | 18 | 代码注入（PHP、Node、Python、Ruby、Java、SSI） |
| `xss` | 15 | 跨站脚本（标签、事件处理器、`javascript:` 协议、DOM 汇聚点） |
| `recon` | 15 | 侦察：`.git`、`.env`、点文件、备份、依赖清单、管理面板 |
| `deser` | 13 | 不安全的反序列化（Java、PHP、pickle、.NET、YAML、gadget） |
| `xpathi` | 9 | XPath 注入（函数、轴、union、节点测试） |
| `ssti` | 8 | 服务端模板注入（Jinja、Freemarker、Velocity、ERB） |
| `nosqli` | 8 | NoSQL 注入（MongoDB 操作符、`$where`、Redis） |
| `xxe` | 6 | XML 外部实体（`DOCTYPE`、实体、XInclude、XSLT） |
| `ssrf` | 5 | SSRF（回环地址、私网 IP、云元数据、协议） |
| `ldapi` | 5 | LDAP 注入（过滤器、通配符、逃逸） |
| `crlf` | 5 | CRLF / 请求头注入、邮件头注入 |
| `jndi` | 4 | JNDI 注入（Log4Shell、嵌套 lookup） |
| `upload` | 3 | 恶意上传特征（双扩展名、空字节） |
| `fuzz` | 3 | 格式化字符串、溢出、空字节 |
| `redirect` | 3 | 开放重定向（`//host`、userinfo、协议） |
| `graphql` | 2 | GraphQL introspection 与可疑操作 |
| `protopol` | 2 | 原型污染（`__proto__`、`constructor.prototype`） |
| `csvi` | 2 | CSV 注入（公式、DDE） |

</details>

## Laravel 快速开始

前置要求：PHP 8.2+（含 `mbstring`）、Laravel 11/12/13、Composer。

```sh
# 在 Laravel 应用根目录执行
composer require rhyru9/waffle

php artisan migrate        # waffle_events、waffle_bans、waffle_settings
php artisan waffle:cache    # 校验哈希 + 编译规则
```

在 `.env` 中加入：

```dotenv
WAFFLE_MODE=shadow
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1
```

启动应用并打开 `/waf`。初始模式是 **shadow（观察）**：全部记录，不拦截。数据足够后，在面板（设置）切换到
**enforce（拦截）**，或设置 `WAFFLE_MODE=enforce`，然后运行 `php artisan config:cache`。

> 通过 Packagist 安装（<https://packagist.org/packages/rhyru9/waffle>）。如需锁定版本：
> `composer require rhyru9/waffle:^0.2`。

## 安装

### Laravel

通过 Packagist 安装：

```sh
composer require rhyru9/waffle
php artisan migrate
php artisan waffle:cache
```

Package discovery 会注册 `Waffle\Laravel\WaffleServiceProvider`，并把防火墙挂到所有请求上
（`WAFFLE_GLOBAL=true`，默认值）。没有前端资源或构建步骤；面板 CSS 全部内联。

如果想在文件中修改配置，可以发布配置文件：

```sh
php artisan vendor:publish --tag=waffle-config      # config/waffle.php
php artisan vendor:publish --tag=waffle-migrations  # 可选：复制迁移文件
```

完整指南（shadow → enforce、代理、Redis、封禁、存储）见
**[adapters/laravel/README.md](adapters/laravel/README.md)**。

### 独立 PHP

```sh
composer require rhyru9/waffle
```

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Waffle\Inspector;

// $root = 包含 pack.json 与 integrity.json 的目录
$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null，或 ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

`load()` 会校验 `integrity.json`、每个类别文件的哈希，然后编译全部模式。每个进程调用一次（而不是每个请求），并
保存结果。需要 PCRE2 ≥ 10.23。

### Node.js

JS 引擎与规则包仍为 `private: true`，尚未发布到 npm。可直接从代码检出中使用：

```js
// 在仓库检出根目录运行
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null，或 { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

Node ≥ 20（ESM）。若要在其他项目中作为依赖使用，可通过 `file:`/workspace 指向 `engines/js` 目录，并把
`@waffle/rules` 指向仓库根目录。

## 更新

```sh
composer update rhyru9/waffle
php artisan waffle:cache        # 必需：规则变化后重新编译
php artisan waffle:status       # 查看模式、阈值、状态驱动、代理
```

`waffle:cache` 会重新校验哈希并写入 `bootstrap/cache/waffle-pack.php`。每次部署也要运行：没有这一步，第一个请求
需要花费约 160 ms 加载并编译规则。

如需锁定版本，请使用发布约束，例如 `"rhyru9/waffle": "^0.2"`。

## Laravel 集成

### 全局或按路由

默认：检查所有请求。若只想检查指定路由：

```dotenv
WAFFLE_GLOBAL=false
```

```php
// routes/web.php —— 服务提供者已注册 'waffle' 别名
Route::middleware('waffle')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/checkout', [CheckoutController::class, 'store']);
});
```

### 最小环境变量

```dotenv
WAFFLE_MODE=shadow                  # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=private      # 空、127.0.0.1,::1、private 或 cloudflare
WAFFLE_STORE=auto                   # auto | redis | cache
```

其余配置（阈值、信誉、大小限制、排除项、检查的请求头）位于 `config/waffle.php`，也可从面板修改。面板中的值会覆盖
配置文件。

### 多服务器 Redis

```sh
composer require predis/predis      # 或 phpredis 扩展
```

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=predis
WAFFLE_STORE=redis
```

使用 Redis 时，信誉、封禁、速率限制和统计由 Redis 内的 Lua 脚本原子计算，因此多台应用服务器共享同一份状态。
`cache` 驱动（文件/数据库）仍可使用，但不是原子操作。

### 位于代理之后

Waffle 自行判断客户端 IP，不依赖 Laravel 的 `TrustProxies`。只有当直接连接来自 `WAFFLE_TRUSTED_PROXIES` 时才会
读取转发请求头：

| 部署方式 | 取值 |
|---|---|
| PHP-FPM 直连，无代理 | 空 |
| 同一台机器上的 nginx/Caddy | `127.0.0.1,::1` |
| Docker / Kubernetes / 私有负载均衡 | `private` |
| Cloudflare 之后 | `cloudflare`（若后面还有本地代理，追加 `,private`） |

这里的配置错误意味着封禁会落到代理 IP（所有访客）上，或者攻击者可以伪造 IP。请求头顺序与 IPv6 规范化细节见
[adapters/laravel/README.md](adapters/laravel/README.md#ip-asli-klien-origin-ip)。

## 面板

分析面板位于 `/waf`（可通过 `panel.path` 修改）：24 小时概览、按小时图表、攻击类别、Top IP、可筛选的事件列表、
每个参数的命中详情、手动封禁/解封，以及模式/阈值/信誉设置。

| 页面 | 端点 |
|---|---|
| 概览 | `GET /waf` |
| 事件 | `GET /waf/events`、`GET /waf/events/{id}` |
| 封禁 | `GET/POST /waf/bans`、`POST /waf/bans/lift` |
| 设置 | `GET/POST /waf/settings`、`POST /waf/settings/reset` |

默认情况下，面板只在 `local` 环境开放。生产环境请从 `.env` 启用 Basic 认证（无需用户表）：

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

用 `php artisan waffle:hash-password` 生成哈希——该命令负责生成哈希，不要在这里写明文密码。`WAFFLE_PASSWORD_HASH`
**必须**是哈希（bcrypt/argon），单引号可防止 `$` 被 shell 解释。修改 `.env` 后运行 `php artisan config:cache`。

Basic 认证带有暴力破解限制（`WAFFLE_AUTH_MAX_ATTEMPTS`，默认每个 IP 每 60 秒 10 次），并在 `local`/`testing`
之外强制 HTTPS。若应用已有用户/角色，面板也可以由 `viewWaffle` Gate 保护。生产检查清单与故障排查：
**[adapters/laravel/AUTH.md](adapters/laravel/AUTH.md)**。

## 配置

只有部分设置有 `.env` 变量；其余位于 `config/waffle.php` 或面板中。

| 变量 | 默认值 | 说明 |
|---|---|---|
| `WAFFLE_MODE` | `shadow` | `off`、`shadow`、`enforce`。面板值会覆盖。 |
| `WAFFLE_GLOBAL` | `true` | `false` = 自行按路由挂载 `waffle` 中间件。 |
| `WAFFLE_TRUSTED_PROXIES` | `127.0.0.1,::1` | 可信代理；预设 `private`、`cloudflare`。 |
| `WAFFLE_RATE_LIMIT` | `false` | 每个主体 300 请求/60 秒（在配置中调整）。 |
| `WAFFLE_STORE` | `auto` | `auto`、`redis` 或 `cache`。 |
| `WAFFLE_REDIS_CONNECTION` | `default` | Laravel Redis 连接名。 |
| `WAFFLE_AUTH` | `false` | 启用面板 Basic 认证。 |
| `WAFFLE_USER` | — | 面板用户名。 |
| `WAFFLE_PASSWORD_HASH` | — | 由 `waffle:hash-password` 生成的哈希（推荐）。 |
| `WAFFLE_PASSWORD` | — | 明文密码替代方案（不推荐）。 |
| `WAFFLE_AUTH_REALM` | `Waffle panel` | `WWW-Authenticate` 的 realm。 |
| `WAFFLE_AUTH_MAX_ATTEMPTS` | `10` | 每个 IP 在每个窗口内的最大失败次数。 |
| `WAFFLE_AUTH_DECAY_SECONDS` | `60` | 限流窗口长度。 |
| `WAFFLE_AUTH_REQUIRE_HTTPS` | 非 `local` | 面板强制 TLS。 |

`config/waffle.php` 中的重要键：`block_threshold`（默认 4）、`detect_threshold`（规则包默认 3）、
`reputation.*`、`limits.*`（大于 8 KB 的值不会被完整检查）、`except.paths`、`except.params`、`inspect.headers`、
`on_error`（`block` = 失败关闭）。

## Artisan 命令

| 命令 | 作用 |
|---|---|
| `waffle:cache` / `waffle:cache --clear` | 校验 + 把规则编译到 `bootstrap/cache/waffle-pack.php`。 |
| `waffle:status` | 模式、阈值、生效封禁、状态驱动、代理、速率限制。 |
| `waffle:ban {ip} --minutes= --reason=` | 手动封禁 IP/CIDR；minutes 为空表示永久。 |
| `waffle:unban {ip}` | 解除封禁并清零信誉（IPv6：整个 /64）。 |
| `waffle:prune --days=` | 删除超过 N 天的事件；建议每日调度。 |
| `waffle:hash-password` | 为 `WAFFLE_PASSWORD_HASH` 生成哈希。 |
| `waffle:doctor` | 检查 PHP/PCRE/位数/JIT 并编译全部规则（供支持诊断）。 |

## PHP 与 JavaScript 引擎

两套引擎都接收 `(param, value)`，返回达到阈值的获胜类别，或 `null`：

```php
$engine = \Waffle\Inspector::load($root);
$engine->inspect('file', '../../etc/passwd');   // ?array
$engine->classify('<script>alert(1)</script>'); // 不带参数名
$engine->scoreClasses('q', "' OR 1=1 -- ");     // 所有类别的分数
```

```js
const pack = await loadPack(root);
inspect('file', '../../etc/passwd', pack);
classify('<script>alert(1)</script>', pack);
scoreClasses('q', "' OR 1=1 -- ", pack);
```

规则使用 **Python `re`** 方言编写，而不是 PCRE 或 JS。每套引擎在加载时翻译，使 `\w`、`\d`、`\s`、`\b`、`.`、`$`、
`str.lower()`、`unquote_plus` 和 `html.unescape` 的行为与 Python 一致——包括 Unicode 15.1 表。无法保证一致的构造
（例如 `\B`、`[]a]`）会在加载时被拒绝，而不是靠猜测。模块地图见 [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)。

对于请求数据，`engines/js` 还提供 `loadCatalog`、`matchCatalog`、`matchPath`、`observeHar`、`observeParamlog`
和 `pathParams`（OpenAPI/Swagger 目录与 HAR/paramlog 观察）。

## 修改规则

`pack.json` + `classes/*.json` 是唯一的事实来源；不需要 Python。

1. 修改 `classes/<class>.json`（Python `re` 方言模式，必须是线性）。
2. 在 `fixtures/vectors/<class>.json` 中补充证据：`fires`、`detect`，必要时加 `benign`。
3. 依次运行 `node tools/integrity.mjs`、`node tools/record-regression.mjs`，再运行一次 `node tools/integrity.mjs`。
4. 运行 `npm test` 和 `composer test`。

不要手工编辑 `pack.json`、`integrity.json`、`integrity.test.json` 或 `fixtures/regression.json`。完整流程：
**[docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md)**。

## 测试

```sh
npm test          # JS：回归、规则向量、JS↔PHP 跨引擎、损坏的规则包、request/
composer test     # PHP：10 个阶段（fixture、原始字节、PCRE、方言、坏包、schema、线性、回归、向量）
```

- `node tools/integrity.mjs --check` —— `pack.json`、运行时清单 `integrity.json` 和测试清单 `integrity.test.json` 中的类别哈希仍然匹配。
- `node tools/record-regression.mjs --check` —— 规则包答案仍与 `fixtures/regression.json` 一致。
- `node ../shadow/eval-rules.mjs --split dev|test` —— CSIC 2010 上的召回率/误报率（在研究仓库中，不属于本包）。
- 可选的 Python 开发者工具：`tools/check_rules.py`、`check_dialect.py`、`check_pytables.py`、`check_perf.py`、
  `check_schema.py`、`check_layout.py`。

哪些被证明、哪些没有：**[docs/COVERAGE.md](docs/COVERAGE.md)**。

## 已知限制

- **基于特征。** 参数按模式检查；没有注入特征的参数篡改（例如把 `price=100` 改成 `price=1`）不会被检测到。在
  CSIC 2010 上，对带参数的攻击召回率为 25%，误报为 0。
- **Multipart：** 只检查文件名，不检查文件内容。
- **大小：** 大于 8 KB 的值不会被完整检查（默认 `flag` + 1 点信誉）。该限制用于控制仍随大小线性增长的 regex 开销。
- **哈希 ≠ 真实性。** 哈希只保证文件之间相互匹配，不保证规则包是正版。若真实性重要，请在发布流水线中记录
  运行时清单 `integrity.json` 的 sha256，并在加载前比对。`integrity.test.json` 只存在于仓库中，不会随包发布。
- **CRLF。** Windows 上 `core.autocrlf=true` 的检出会改变字节，使规则包无法加载（失败关闭）。`.gitattributes`
  已要求 `eol=lf`。
- **PCRE 限制。** 约 100 万字符的值可能在某些规则上触发 `pcre.backtrack_limit`；PHP 会抛出 `RuntimeException`，
  而不是返回“不匹配”。请捕获并拦截/隔离。
- **已知规则缺口。** `ldapi.ldap_composite` 对没有左括号的操作符不会触发；该 payload 仍会被其他类别以较低分数
  捕获。`redirect.redir_scheme` 在视图 `n` 上运行，因此任何参数中的 `data:` 都会被计为开放重定向。
- **Windows/PCRE。** 需要 **64 位** PHP 和 PCRE2 >= 10.23。若模式编译失败，请运行 `php artisan waffle:doctor`；
  自 0.1.1 起会自动尝试紧凑翻译，若 PCRE2 构建拒绝大型模式，可临时设置 `pcre.jit=0`。

完整性能数据与限制：[docs/COVERAGE.md](docs/COVERAGE.md)。

## 文档

| 文档 | 内容 |
|---|---|
| [adapters/laravel/README.md](adapters/laravel/README.md) | Laravel 安装、shadow → enforce、面板、代理、Redis、封禁 |
| [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md) | 面板 Basic 认证、生产检查清单、故障排查 |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | 模块地图、“如果 X 错了，在这里改” |
| [docs/COVERAGE.md](docs/COVERAGE.md) | 证据链、测试范围、限制与性能 |
| [docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md) | 添加或修改规则的流程 |
| [SECURITY.md](SECURITY.md) | 漏洞报告政策 |
| [CITATION.cff](CITATION.cff) | 引用元数据 |
| [NOTICE](NOTICE) | 规则与 Unicode/HTML5 表的归属 |
| [LICENSE](LICENSE) | MIT 许可证 |

## 安全与引用

请勿在公开 issue 中披露漏洞细节。请使用
[GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new)，或通过维护者获取私密渠道。
完整政策：[SECURITY.md](SECURITY.md)。

若在学术工作中使用 Waffle，请使用 [CITATION.cff](CITATION.cff) 中的元数据引用。

## 许可证

MIT —— 见 [LICENSE](LICENSE)。

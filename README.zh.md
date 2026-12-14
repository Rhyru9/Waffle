<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo-light.png">
  <img src="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo.png" alt="Waffle" width="320">
</picture>

### 面向 Laravel 与 PHP 的应用防火墙

Waffle 在应用内部检查每一个请求参数，拦截注入攻击、危险上传和开放重定向，<br>
并在内置仪表盘中展示每一次判定。无需代理，无需外部服务。

[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle?label=packagist&color=0f766e)](https://packagist.org/packages/rhyru9/waffle)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](#快速开始)
[![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-FF2D20?logo=laravel&logoColor=white)](#快速开始)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

[快速开始](#快速开始) · [功能](#功能) · [工作原理](#工作原理) · [仪表盘](#仪表盘) · [文档](#文档)

[Bahasa Indonesia](README.md) · [English](README.en.md) · **中文** · [Русский](README.ru.md)

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/dashboard-zh-dark.webp">
  <img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/dashboard-zh.webp" alt="Waffle 仪表盘" width="900">
</picture>

</div>

---

## 功能

<table>
<tr>
<td width="33%" valign="top">

**381 条检测规则**<br>
覆盖 21 类攻击，从 SQL 注入和 XSS 到 SSRF、SSTI 和 Log4Shell，并包含各类绕过变体。

</td>
<td width="33%" valign="top">

**先 shadow，再 enforce**<br>
先记录将被拦截的请求，在仪表盘中审查，确认无误后再开启拦截。

</td>
<td width="33%" valign="top">

**内置仪表盘**<br>
在 `/waf` 查看带参数级发现的事件、封禁和设置，支持四种语言。

</td>
</tr>
<tr>
<td width="33%" valign="top">

**上传与重定向防护**<br>
阻止可执行文件、藏在图片中的 PHP、zip slip、base64 文件以及跳转到其他主机的重定向。

</td>
<td width="33%" valign="top">

**IP 信誉与封禁**<br>
逐级封禁、可选的速率限制，并能在 Cloudflare、负载均衡器和代理之后识别真实客户端 IP。

</td>
<td width="33%" valign="top">

**一套规则，两个引擎**<br>
PHP 与 JavaScript 给出完全相同的结果。规则由哈希锁定，引擎出错绝不会被当作“不匹配”。

</td>
</tr>
</table>

## 工作原理

```mermaid
flowchart LR
    R([请求]) --> M{{Waffle 中间件}}
    M -->|已封禁或超出速率限制| X[403 / 429]
    M --> E[读取每个参数<br>query · body · JSON · cookie · header · path]
    E --> S[用 381 条规则<br>为每个值评分]
    E --> G[上传与<br>重定向防护]
    S --> D{判定}
    G --> D
    D -->|低于阈值| A([你的应用])
    D -->|攻击| B[403 + 事件编号]
    D -.->|每条发现| P[(仪表盘<br>/waf)]
```

每个值都会按攻击类别获得一个分数。在 `enforce` 模式下，分数达到 `block_threshold`（默认 4）的请求会被拦截，访客看到的是带事件编号的拦截页面，而不是命中的规则。重复攻击会提高客户端的信誉分，直到其 IP 被封禁：10 分钟，然后 1 小时、1 天和 7 天。

<p align="center">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/blocked-zh.webp" alt="被拦截的访客看到的页面：只有事件编号，不会显示命中的规则。" width="560"><br>
<sub>被拦截的访客看到的页面：只有事件编号，不会显示命中的规则。</sub>
</p>

> [!TIP]
> Waffle 是一层纵深防御。请继续在应用中校验输入、使用参数化查询并检查授权。

## 快速开始

需要 PHP 8.2+（64 位，`mbstring`）以及 Laravel 11、12 或 13。

**1. 安装**

```sh
composer require rhyru9/waffle:^0.6
php artisan migrate        # waffle_events、waffle_bans、waffle_settings
php artisan waffle:cache   # 校验并编译规则；每次部署都要运行
```

**2. 以 shadow 模式启动**

```dotenv
WAFFLE_MODE=shadow                     # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1   # 见“位于代理或 CDN 之后”
```

防火墙现在会处理每个请求：全部记录，不拦截任何请求。

**3. 审查后启用 enforce**

打开 `/waf`，用一到两周时间审查 **Would block** 事件，然后在仪表盘或 `.env` 中切换到 `enforce`，并运行 `php artisan config:cache`。

<details>
<summary><b>位于代理或 CDN 之后</b></summary>
<br>

只有当直接连接来自 `WAFFLE_TRUSTED_PROXIES` 时，才会信任转发请求头。配置错误会导致封禁落在代理而不是客户端上。

| 部署方式 | `WAFFLE_TRUSTED_PROXIES` |
|---|---|
| 直接使用 PHP-FPM，无代理 | 留空 |
| 同一台机器上的 nginx 或 Caddy | `127.0.0.1,::1` |
| Docker、Kubernetes、私有负载均衡器 | `private` |
| 位于 Cloudflare 之后 | `cloudflare`（若其后还有本地代理，再加 `,private`） |

有多台应用服务器时，请使用 Redis（`WAFFLE_STORE=redis`）。

</details>

<details>
<summary><b>只保护部分路由</b></summary>
<br>

设置 `WAFFLE_GLOBAL=false`，然后在需要的地方添加中间件：

```php
Route::middleware('waffle')->group(function () {
    // ...
});
```

</details>

<details>
<summary><b>Composer 拒绝安装</b></summary>
<br>

Waffle 以检测数据的形式包含攻击特征，部分恶意软件扫描器会因此标记它。如何检查并放行此包，请参阅 [SECURITY.md](SECURITY.md#flagged-by-malware-scanners)。

</details>

## 仪表盘

`/waf` 仪表盘展示随时间变化的活动、攻击类别与主要来源、每个事件及触发它的参数、手动封禁，以及无需部署即可修改的设置。支持印度尼西亚语、英语、中文和俄语。

<table>
<tr>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/events-zh.webp" alt="事件"><br>
<sub><b>事件</b> · 按状态、类别和时间筛选</sub>
</td>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/event-zh.webp" alt="事件详情"><br>
<sub><b>事件详情</b> · 命中的值、规则和客户端 IP</sub>
</td>
</tr>
<tr>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/bans-zh.webp" alt="IP 封禁"><br>
<sub><b>IP 封禁</b> · 自动与手动封禁</sub>
</td>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/settings-zh.webp" alt="设置"><br>
<sub><b>设置</b> · 无需部署即可调整模式、阈值和排除项</sub>
</td>
</tr>
</table>

在 `local` 环境之外，仪表盘默认关闭，直到你启用 Basic 认证：

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'   # php artisan waffle:hash-password
```

启用后仪表盘要求 HTTPS，并限制失败的登录尝试。生产环境检查清单：[AUTH.md](adapters/laravel/AUTH.zh.md)。

## 检测范围

| 分组 | 类别 |
|---|---|
| **注入** | SQL · NoSQL · LDAP · XPath · 操作系统命令 · 代码 · 服务端模板（SSTI） · CRLF 与请求头 |
| **服务端** | SSRF · XXE · 路径遍历与文件包含 · Log4Shell（JNDI） · 不安全的反序列化 |
| **客户端** | XSS · 开放重定向 · 原型污染 · CSV 与公式注入 |
| **滥用与探测** | 危险上传 · GraphQL 批量请求 · 侦察探测 · 模糊测试 |

规则位于 [`classes/`](classes)，每个类别一个文件。

## 不使用 Laravel

<details>
<summary><b>PHP</b></summary>
<br>

```php
use Waffle\Inspector;

$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');   // 每个进程调用一次

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null，或 ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

此外还有 `classify($value)`（无需参数名）和 `scoreClasses($param, $value)`（每个类别的分数）。

</details>

<details>
<summary><b>JavaScript（Node 20+）</b></summary>
<br>

JS 引擎尚未发布到 npm，请从源码检出中使用：

```js
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null，或 { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

</details>

## Artisan 命令

| 命令 | 作用 |
|---|---|
| `waffle:cache` | 校验并编译规则（`--clear` 删除缓存） |
| `waffle:status` | 模式、阈值、生效中的封禁、存储和代理 |
| `waffle:doctor` | 检查 PHP、PCRE、每条规则以及客户端 IP 来源（未写入 `X-Forwarded-For` 的代理），用于支持报告 |
| `waffle:ban` · `waffle:unban` | 封禁或解封 IP、IPv6 网段或 CIDR 范围 |
| `waffle:prune` | 删除旧事件 |
| `waffle:hash-password` | 生成仪表盘密码哈希 |

## 文档

| | |
|---|---|
| **[Laravel 指南](adapters/laravel/README.zh.md)** | 上线流程、配置、真实客户端 IP、Redis、封禁、上传与重定向 |
| **[仪表盘认证](adapters/laravel/AUTH.zh.md)** | Basic 认证、生产环境检查清单、故障排查 |
| **[全部文档](docs/README.md)** | 架构、测试覆盖与准确率、信誉调优、规则工作流 |

## 安全

请通过 [GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new) 私下报告漏洞，不要提交公开 issue。完整策略见 [SECURITY.md](SECURITY.md)。

## 许可证

MIT，见 [LICENSE](LICENSE)。规则来源说明见 [NOTICE](NOTICE)。引用 Waffle 请使用 [CITATION.cff](CITATION.cff)。

<sub>[Waffle](../../README.zh.md) › Laravel 指南</sub>

# 适用于 Laravel 的 Waffle

[Bahasa Indonesia](README.md) · [English](README.en.md) · **中文** · [Русский](README.ru.md)

**本页内容：** [安装](#安装) · [上线流程](#推荐的落地流程) · [面板](#面板) · [判定方式](#判定方式) · [配置](#配置) · [Redis](#redis) · [封禁](#封禁) · [命令](#命令) · [行为说明](#行为说明)

运行在 Laravel 应用内部的应用防火墙（WAF）：用 381 条规则（21 个类别）检查每个请求参数（query、表单、JSON、cookie、
选定 header、路径段），拦截攻击，按阶梯封禁 IP，并在 `/waf` 提供分析面板。

无需 Python、Node 或外部服务。支持 Laravel 11、12、13；PHP 8.2+（64 位）并启用 `mbstring`。

## 安装

```sh
composer require rhyru9/waffle
php artisan migrate
php artisan waffle:cache        # verify + compile the rules; also run this on every deploy
```

用 `composer require rhyru9/waffle:^0.6` 锁定版本。

<!-- 临时：malware 标记撑销后删除 -->
> [!NOTE]
> 如果 Composer 因恶意软件扫描器的标记而拒绝安装，请参阅 [SECURITY.md](../../SECURITY.md#flagged-by-malware-scanners)。

Package discovery 会注册 service provider，并把防火墙挂到所有请求上。初始模式是 **shadow**：全部记录，不拦截任何请求。

## 推荐的落地流程

1. 先以 shadow 运行 1–2 周。打开 `/waf` 查看事件。"→ block/ban" 列显示在 enforce 下会发生什么。
2. 标记误报：排除路径（`except.paths`）或提高 `block_threshold`。
3. 从面板（设置）或 `WAFFLE_MODE=enforce` 切换到 enforce。

## 面板

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="../../docs/screenshots/dashboard-zh-dark.webp">
  <img src="../../docs/screenshots/dashboard-zh.webp" alt="Waffle 仪表盘" width="100%">
</picture>

`/waf`（可通过 `panel.path` 修改）。默认只在 `local` 环境开放。生产环境请任选其一：

**通过 `.env` 的 Basic auth**（无需用户表）：

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

用 `php artisan waffle:hash-password` 生成哈希，然后执行 `php artisan config:cache`。完整指南、生产检查清单和故障排查见
**[AUTH.md](AUTH.md)**（[English](AUTH.en.md) · [中文](AUTH.zh.md) · [Русский](AUTH.ru.md)）。

**Laravel Gate**（应用已有用户/角色时）：

```php
// app/Providers/AppServiceProvider.php, boot() method
Gate::define('viewWaffle', fn ($user) => $user->is_admin);
```

两者可以同时使用：必须通过 Basic auth，再通过 host 的 Gate。

内容：24 小时概览（请求数、已标记、已拦截、生效封禁、按小时图表、攻击类别、Top IP）、带筛选的事件列表、
按参数展示的命中详情、手动封禁/解封，以及设置（模式、阈值、信誉、失败策略、例外）。面板中的设置会覆盖
`config/waffle.php`。

<table>
<tr>
<td width="50%" valign="top">
<img src="../../docs/screenshots/events-zh.webp" alt="事件"><br>
<sub><b>事件</b> · 按状态、类别和时间筛选</sub>
</td>
<td width="50%" valign="top">
<img src="../../docs/screenshots/event-zh.webp" alt="事件详情"><br>
<sub><b>事件详情</b> · 命中的值、规则和客户端 IP</sub>
</td>
</tr>
<tr>
<td width="50%" valign="top">
<img src="../../docs/screenshots/bans-zh.webp" alt="IP 封禁"><br>
<sub><b>IP 封禁</b> · 自动与手动封禁</sub>
</td>
<td width="50%" valign="top">
<img src="../../docs/screenshots/settings-zh.webp" alt="设置"><br>
<sub><b>设置</b> · 无需部署即可调整模式、阈值和排除项</sub>
</td>
</tr>
</table>

面板时区依次取 `WAFFLE_TIMEZONE`、`APP_TIMEZONE`、`app.timezone`。较新的 Laravel 骨架在 `config/app.php` 中写死
`'timezone' => 'UTC'`，应用因此忽略 `APP_TIMEZONE`；面板仍会使用它。数据仍按 `app.timezone` 存储。当前使用的时区
显示在面板页脚。

面板支持印尼语、英语、中文和俄语。在面板页脚选择语言；选择保存在 cookie 中，仅对该浏览器生效。未选择时按
`WAFFLE_PANEL_LOCALE`（默认 `auto`：浏览器语言、`app.locale`、英语）。

### 拦截页面

被拦截的访客会看到包含事件编号、时间、IP 和 HTTP 状态的页面；拦截原因和攻击类别绝不会发送给客户端。页面分三种：
已拦截（403）、IP 被封禁（403）和限流（429，按 `Retry-After` 倒计时）。JSON 客户端仍收到 `{message, incident}`；只要未修改 `response.message`，`message` 与页面使用同一语言（Accept-Language 或 `response.locale`）。

<p align="center">
<img src="../../docs/screenshots/blocked-zh.webp" alt="被拦截的访客看到的页面：只有事件编号，不会显示命中的规则。" width="560"><br>
<sub>被拦截的访客看到的页面：只有事件编号，不会显示命中的规则。</sub>
</p>

页面支持印尼语、英语、中文和俄语。语言依次取访客的 `Accept-Language`、`app.locale`、英语。如需固定语言，设置
`WAFFLE_BLOCK_LOCALE=id|en|zh|ru`。如需修改文案，运行 `php artisan vendor:publish --tag=waffle-lang`，然后编辑
`lang/vendor/waffle/{locale}/blocked.php`。

## 判定方式

| 步骤 | Shadow | Enforce |
|---|---|---|
| IP 当前被封禁 | 记录 | 403，不写入事件（洪水攻击不会灌满数据库） |
| 参数分数 ≥ `detect_threshold`（3） | 记录 | 记录 |
| 分数 ≥ `block_threshold`（4） | 记录，"→ block" | 403 + 事件编号 |
| IP 信誉 ≥ `reputation.ban_threshold`（15） | 记录，"→ ban" | 封禁 10 分钟 → 1 小时 → 1 天 → 7 天 |
| 引擎在恶意值上失败 | 记录 | 403（fail-closed，`on_error`） |
| Redis/缓存不可用 | 检测和数据库中的封禁继续生效；速率限制、信誉和统计暂停（只报告一次） | 同左 |
| 值 > 128 KB 或超出预算 | 分块扫描，记录为 `oversize` | 按 `limits.oversize_action` 处理（默认 403） |
| 上传服务器可执行的文件 | 记录为 `upload`，“→ block” | 403，与 `block_threshold` 无关 |
| 重定向参数指向其他主机 | 记录为 `redirect`，“→ block” | 403（`redirect.action`：默认 `block`，可选 `flag`、`off`） |

信誉 = 命中分数之和，每 10 分钟减半（`reputation.half_life`）。一次小的命中意义不大；短时间内连续攻击会快速累积。
403 响应不会透露匹配的规则，只给出事件编号。

## 配置

```sh
php artisan vendor:publish --tag=waffle-config
```

最常修改的项：`mode`、`block_threshold`、`client_ip.trusted_proxies`、`except.paths`、`except.params`
（默认：`password`、`_token` 等）、`except.ips`（支持 CIDR 和预设；默认为空）、`inspect.headers`。

上传独立于评分检查（`upload`）：可执行扩展名（`shell.php`，以及 `shell.php.jpg`、`shell.asp;.jpg`、`shell.php::$DATA`、
`shell.php.`）、`.htaccess`/`.user.ini`/`web.config`、含 PHP 代码的文件、含 PHP 代码或 Phar 存根的图片、zip 压缩包内容（包括前面附加了其他数据的压缩包；zip slip、
符号链接、可执行文件；条目数超过 `upload.archive_max_entries`（默认 20,000）的压缩包整体拦截；`upload.inspect_archives`）、以 `data:` URI 或 base64 发送的文件、分块上传器的文件名字段
（`resumableFilename`、`qqfilename` 等），以及请求携带文件时用于命名的 `name`、`path`、`key`、`ext` 等字段。用 `upload.block_extensions` 修改列表，用 `upload.allow_extensions`
限定白名单，用 `upload.except_paths` 排除路由，或用 `WAFFLE_UPLOAD_GUARD=false` 关闭。应用内的文件类型校验仍然必需。

指向其他主机的重定向参数（`next`、`redirect_to`、`return_url`、`continue` 等）单独检查，URL 按浏览器的方式解析
（`//evil`、`/\evil`、`/%09/evil`、`https://app@evil`、`http:evil`）。请求的主机和 `APP_URL` 的主机始终允许；其他主机
加入 `redirect.allowed_hosts`（`*.example.com` = 子域名）。`url`、`callback` 和 `redirect_uri`（OAuth）有意不检查；
用 `redirect.params` 修改列表。设置 `WAFFLE_REDIRECT_GUARD=flag` 仅记录，或 `off` 关闭。

## 真实客户端 IP（origin IP）

Waffle 自行判定 IP，不依赖 Laravel 的 `TrustProxies`。只有当直接连接（`REMOTE_ADDR`）来自
`client_ip.trusted_proxies` 时，才会读取转发 header：

| 部署方式 | `WAFFLE_TRUSTED_PROXIES` |
|---|---|
| 直接 PHP-FPM，无代理 | 空 |
| 同机的 nginx/Caddy（默认） | `127.0.0.1,::1` |
| Docker、Kubernetes、私有负载均衡 | `private` |
| Cloudflare 之后 | `cloudflare`（若其后还有本地代理，追加 `,private`） |

- Header 顺序：`CF-Connecting-IP`、`True-Client-IP`、`X-Forwarded-For`、`Forwarded`（RFC 7239）。
- 仅当交付它们的一跳是受信任的公网代理（如 `cloudflare` 预设）时，才信任 `CF-Connecting-IP` 和 `True-Client-IP`。只在本地 nginx 之后时会忽略它们：nginx 会原样转发客户端发送的值。
- 默认不读取 `X-Real-IP`：使用 `proxy_pass` 但没有 `proxy_set_header` 的 nginx 会透传客户端的值，伪造 `except.ips` 中的地址即可绕过防火墙。请发送 `X-Forwarded-For`；仅当代理会覆盖它时，才把 `x-real-ip` 加入 `client_ip.headers`。
- `X-Forwarded-For` 从右向左读取：最右侧且不是受信代理的条目就是客户端。左侧条目由客户端自己写入，会被忽略。
  遇到格式错误的条目会停止读取（不继续向左猜测）。
- 来自不受信客户端的转发 header 会被忽略，事件在面板中标记为 `spoof`。攻击者无法指定别人的 IP 被封禁，也无法靠
  每个请求伪造 IP 逃过封禁。
- `php artisan waffle:doctor` 会检查最近 7 天的事件：来自可信代理却没有 `X-Forwarded-For` 的事件，或 IP 取自 `Forwarded`
  的事件，说明代理没有写入 `X-Forwarded-For`，客户端 IP 可被伪造。不是 IP、CIDR 或预设名的 `trusted_proxies` 条目也会被报告。
- IPv6 会被规范化（`::ffff:1.2.3.4` 变为 `1.2.3.4`，丢弃端口和 zone）。IPv6 的信誉和封禁作用于整个 `/64` 网段
  （`client_ip.ipv6_prefix`），因为一个用户通常持有一个 /64。

事件会保存真实 IP、直接连接 IP（代理）以及来源 header。

## Redis

```sh
composer require predis/predis      # or the phpredis extension
```

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=predis
WAFFLE_STORE=redis                   # default "auto": redis when CACHE_STORE=redis
```

使用 Redis 时，信誉由 Redis 内的单个 Lua 脚本计算（读取、衰减、累加、写回在一个原子步骤内完成），并使用 Redis 时钟，
因此负载均衡后的多台应用服务器共享同一份信誉、封禁、限流和统计。由于累加在同一个脚本内完成，同一主体的并行请求不会
互相覆盖，且每个 key 在同一步获得 TTL，不会残留状态。`cache` 驱动（file/database）仍可用，但不是原子的，不适合
多服务器。

| Redis key | 内容 | TTL |
|---|---|---|
| `waffle:rep:{subject}` | hash `p`（分数）、`t`（时间） | 10 × half-life |
| `waffle:ban:{subject}` | 封禁状态（JSON）或 `0` = 未封禁 | 直到封禁结束（最长 1 天）/ 60 秒 |
| `waffle:ban-ranges` | 生效中的 CIDR 封禁列表 | 60 秒 |
| `waffle:rate:{subject}:{window}` | 限流计数器 | 窗口长度 |
| `waffle:stats:{YmdH}:{counter}` | 每小时计数器 | 8 天 |

## 封禁

- 根据信誉自动封禁：重复违规者 10 分钟 → 1 小时 → 1 天 → 7 天（`reputation.ban_durations`）。
- 手动：单个 IP、IPv6 网段或 CIDR 范围（`waffle:ban 198.51.100.0/24`，或从面板操作）。
- 限流（`WAFFLE_RATE_LIMIT=true`，默认每个主体 300 请求/60 秒）：超过限制返回 429 并带 `Retry-After`，同时每个请求
  增加信誉分，持续洪水攻击最终会被封禁。只有第一个超过限制的请求会写入事件。

只在指定路由上启用：`WAFFLE_GLOBAL=false`，然后使用 `waffle` 中间件。

## 命令

| 命令 | 作用 |
|---|---|
| `waffle:cache` / `waffle:cache --clear` | 把规则编译到 `bootstrap/cache/waffle-pack.php`，该目录只读时写入 `storage/framework`（约 160 ms → 每请求几 ms）；两处都不可写时失败 |
| `waffle:status` | 模式、阈值、生效封禁、状态驱动、受信代理、限流 |
| `waffle:ban {ip/cidr} --minutes= --reason=` | 手动封禁（留空 = 永久） |
| `waffle:unban {ip/cidr}` | 解除封禁 + 清零信誉（IPv6：整个 /64） |
| `waffle:prune --days=` | 删除旧事件；已通过 `schedule:run` 自动每日调度（关闭：`WAFFLE_AUTO_PRUNE=false`） |
| `waffle:hash-password` | 为 `WAFFLE_PASSWORD_HASH`（面板认证）生成哈希 |
| `waffle:doctor` | 输出 PHP/PCRE/位宽/JIT 信息并测试编译全部规则 |

## 存储

- `waffle_events`：只保存产生命中的请求（值片段 ≤ 512 字节，不是完整值）。
- `waffle_bans`、`waffle_settings`。
- 快速状态（信誉、封禁状态、限流、计数器）：Redis 或 Laravel cache，见 Redis 一节。

## 行为说明

- **multipart body。** 注入规则只读取文件名；上传防护会检查内容中的可执行代码和压缩包（见[配置](#配置)中的 `upload`）。二进制 body（`application/octet-stream`、`image/*` 等）不检查；文本 body（XML、`text/plain`、任意 Content-Type 下的 JSON）作为 `_raw` 检查。
- **排除项。** `except.params` 只跳过名称完全相同（区分大小写）的标量值：`password[$ne]=1` 和 `PASSWORD=...` 仍会检查。`except.cookies` 只跳过内容经 Laravel 加密的 cookie；名称匹配的其他 cookie 仍会检查。
- **敏感字段。** 名称像密码、令牌或银行卡数据的参数（`new_password`、`user[pass]`、`api_key`、`otp`、`cvv` 等）仍会检查，但在事件中保存为 `[redacted]`。
- **请求计数。** 使用 `database` 或 `file` 缓存时，仪表盘的请求计数采用抽样（每十个请求写一次），数值为估计；标记和拦截计数保持精确。Redis 统计每个请求。
- **限流。** 内置限流按 IP 计算；按账号或端点的限流由应用负责。

实测准确率与大小限制：[docs/COVERAGE.md](../../docs/COVERAGE.md)。

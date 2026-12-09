<sub>[Waffle](../../README.zh.md) › [Laravel 指南](README.zh.md) › 仪表盘认证</sub>

# Waffle 面板认证

[Bahasa Indonesia](AUTH.md) · [English](AUTH.en.md) · **中文** · [Русский](AUTH.ru.md)

`/waf` 面板是运维工具：它会显示 payload、IP 以及可以关闭防火墙的设置。永远不要在未保护的情况下把它暴露在生产环境。

Waffle 提供两种锁定面板的方式：

| 方式 | 适用 | 由什么控制 |
|---|---|---|
| **来自 `.env` 的 Basic 认证** | 单个管理员、没有用户表、快速配置 | `WAFFLE_AUTH`、`WAFFLE_USER`、`WAFFLE_PASSWORD`/`WAFFLE_PASSWORD_HASH` |
| **Laravel Gate `viewWaffle`** | 已有用户/角色、SSO 或多管理员的项目 | 宿主应用中的 `Gate::define('viewWaffle', …)` |

两者可以同时使用。当 `WAFFLE_AUTH=true` 时，Basic 认证必须通过，**并且** Gate（如果宿主定义了）必须允许。如果没有定义 Gate，Waffle 会使用默认 Gate，允许已经通过 Basic 认证的请求。

> **宿主 Gate 与 Basic 认证：** Waffle 的 Basic 认证**不会**创建 Laravel 用户。如果宿主定义了 `fn ($user) => $user->isAdmin()` 这样的 Gate，`$user` 会是 `null`，即使凭据正确，面板也可能返回 403。只使用 Basic 认证时，请定义一个允许 guest/null 的 Gate，或者完全不定义 Gate。

> **面板外的 `@can('viewWaffle')`：** 当 `WAFFLE_AUTH=true` 时，默认 Gate 仅在已通过认证的面板请求中为 `true`。宿主页面中使用 `@can('viewWaffle')` 的链接会消失。请显式显示面板链接，或定义自己的宿主 Gate。

> **重要：** `WAFFLE_AUTH=false` 不代表面板公开。面板会回退到 `viewWaffle` Gate；默认 Gate 只允许 `APP_ENV=local`。如果宿主定义了始终为 `true` 的 Gate，面板就会公开——这是宿主的责任。

---

## 快速开始

### 1. 填写 `.env`

最安全的方式（哈希）：

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

或者使用明文密码（更简单，但不够安全，因为真实值会保存在环境变量中）：

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD='很长、唯一且难以猜测的密码短语'
```

如果两者都填写，**使用 `WAFFLE_PASSWORD_HASH`**。

### 2. 生成密码哈希

```sh
php artisan waffle:hash-password
# 按提示输入两次密码（屏幕上不会显示）
```

该命令拒绝少于 16 个字符的密码。把结果粘贴到 `.env` 时使用单引号（哈希中包含 `$`）。

不使用 artisan 的替代方式：

```sh
php -r "echo password_hash('your-long-password', PASSWORD_DEFAULT), PHP_EOL;"
```

### 3. 重新加载配置

```sh
php artisan config:clear     # 本地
# 或者在生产环境：
php artisan config:cache
```

如果使用 Octane/队列 worker，请重启相关进程，以便读取新的环境变量。

### 4. 打开面板

```
https://your-app.example/waf
```

浏览器会要求输入用户名/密码。没有登录页，也没有额外会话：每个面板请求都会发送凭据。

---

## `.env` 变量

| 变量 | 默认值 | 含义 |
|---|---|---|
| `WAFFLE_AUTH` | `false` | `true` = 所有面板路由都要求 Basic 认证。 |
| `WAFFLE_USER` | — | 面板用户名。启用认证时必填。不要使用冒号（`:`）；如果包含冒号，面板会返回 503，因为 `:` 是 Basic 认证的分隔符。 |
| `WAFFLE_PASSWORD` | — | 明文密码。哈希为空时使用。 |
| `WAFFLE_PASSWORD_HASH` | — | `password_hash()` 生成的哈希；优先于明文密码。 |
| `WAFFLE_AUTH_REALM` | `Waffle panel` | 浏览器提示中的 realm 文本。只允许字母、数字、空格、`. _ -`。 |
| `WAFFLE_AUTH_MAX_ATTEMPTS` | `10` | 一个窗口内每个 IP 主体（IPv6 按前缀）允许的最大失败次数。 |
| `WAFFLE_AUTH_DECAY_SECONDS` | `60` | 速率限制窗口长度（秒）。 |
| `WAFFLE_AUTH_REQUIRE_HTTPS` | 除 `APP_ENV=local`/`testing` 外为 `true` | 拒绝非 HTTPS 访问，返回 403。 |

所有值都通过 `config/waffle.php` 读取，因此可以安全使用 `php artisan config:cache`。

---

## 安全行为

### 凭据比较

- 用户名使用 `hash_equals()` 比较（constant-time）。
- 密码哈希使用 `password_verify()` 验证；明文密码使用 `hash_equals()`。
- 两部分始终都会被求值，避免响应时间泄露是哪一部分错误。
- 没有“用户名不存在”与“密码错误”的区分；统一返回 `401 Authentication required.`。

### 速率限制

- 键：`waffle-panel-auth:{subject}`。主体使用 Waffle `client_ip` 配置中的真实 IP；IPv6 按前缀分组（`client_ip.ipv6_prefix`，默认 `/64`），防止攻击者在同一网络内轮换地址。
- 在 `WAFFLE_AUTH_DECAY_SECONDS` 内失败达到 `WAFFLE_AUTH_MAX_ATTEMPTS` 次后，后续请求返回 **429** + `Retry-After`。
- 没有凭据的初始挑战（浏览器握手）**不会**计数；只有携带凭据的请求才增加计数。
- 成功登录会清除计数。
- IP 遵循 `WAFFLE_TRUSTED_PROXIES`（与防火墙相同的 `ClientIp` 逻辑）。在代理/CDN 后面时，请正确配置 `WAFFLE_TRUSTED_PROXIES`；否则所有访问者可能看起来像同一个代理 IP，互相影响速率限制。HTTPS 检查仍然需要 Laravel 的 `TrustProxies`。
- 速率限制使用 Laravel 缓存。请使用**持久化**存储（`redis`、`database` 或 `file`），不要使用 `array`；使用 `array` 时计数会在每个请求后丢失，暴力破解保护不会生效。多台服务器请使用共享缓存（Redis/database）；`file` 是每台服务器独立的。

### 失败关闭（fail-closed）

当 `WAFFLE_AUTH=true`，但 `WAFFLE_USER` 为空/包含 `:`、没有密码/哈希，或者 `WAFFLE_PASSWORD_HASH` 不是可识别的哈希时：

- 面板返回 **503**，并向日志写入一条报告。
- 面板**不会**打开。这是有意为之：配置错误不应让任何人关闭防火墙。

### 强制 HTTPS

当 `WAFFLE_AUTH_REQUIRE_HTTPS=true` 且请求不是 HTTPS 时：

- 面板在检查凭据之前返回 **403**。
- Basic 认证会在每个请求中发送凭据（base64）。没有 TLS 时，凭据可能被网络中的他人读取。

在 TLS 反向代理后面时，`$request->isSecure()` 取决于 Laravel 的 `TrustProxies`。如果 URL 已经是 HTTPS 但面板仍拒绝访问：

1. 修正 `TrustProxies`（推荐），或
2. 有意识地设置 `WAFFLE_AUTH_REQUIRE_HTTPS=false`，或
3. 在应用层终止 TLS。

### 响应头

通过认证的面板响应会带有：

```
Cache-Control: no-store, private
X-Robots-Tag: noindex, nofollow
```

面板页面也使用了 `<meta name="robots" content="noindex, nofollow">`。

---

## 访问矩阵

| `WAFFLE_AUTH` | `viewWaffle` Gate | 结果 |
|---|---|---|
| `false` | 未定义（默认） | 仅 `APP_ENV=local`。 |
| `false` | 宿主定义 | 遵循宿主 Gate。 |
| `true` | 未定义（默认） | Basic 认证正确 → 允许；错误 → 401；过于频繁 → 429。 |
| `true` | 宿主定义 | Basic 认证**和**宿主 Gate 都必须通过。 |

注意：Waffle 的默认 Gate 读取中间件在 Basic 认证成功后设置的 `waffle.panel.authenticated` 标记。如果从路由中移除了认证中间件（例如宿主覆盖了 `panel.middleware`），默认 Gate 会回到只允许 `local`。

`except.ips` 和 `except.paths` 只影响 WAF 检查，**不影响**面板 Basic 认证。面板路径本身会自动从 WAF 中排除（包括封禁检查），这样管理员在需要解除封禁时不会被锁在外面，但它仍然位于 Basic 认证之后。

---

## 生产检查清单

- [ ] **HTTPS 已启用**，且 `WAFFLE_AUTH_REQUIRE_HTTPS=true`（staging/生产环境默认就是 `true`）。
- [ ] 密码唯一，至少 16 个字符（最好是 24+ 个字符的随机短语），不要用于其他服务。使用 bcrypt 时，短语应 ≤ 72 字节，以免被截断。
- [ ] 使用 `WAFFLE_PASSWORD_HASH`，不要使用明文密码。
- [ ] `.env` 不进入 git；设置严格的文件权限（例如 `chmod 600 .env`）。`bootstrap/cache/config.php` 也包含哈希/密码，请保护其权限。
- [ ] 限制 CLI/服务器访问；Basic 认证只保护 HTTP。
- [ ] `WAFFLE_AUTH=true` 且 `WAFFLE_USER` 已填写；在 staging 测试登录。
- [ ] 修改 `.env` 后运行 `php artisan config:cache`；重启 Octane/worker。
- [ ] 在 CDN/LB 后面时，`WAFFLE_TRUSTED_PROXIES`（速率限制/WAF 主体）和 Laravel `TrustProxies`（HTTPS 检查）配置正确。
- [ ] `CACHE_STORE` 是持久化的（redis/database/file），不是 `array`，这样速率限制才有效。
- [ ] Laravel 会话 Cookie 设置 `Secure` + `HttpOnly`（生产环境 `SESSION_SECURE_COOKIE=true`），因为面板使用 `web` 中间件。
- [ ] 面板不会被搜索引擎索引（已设置 `noindex`）。
- [ ] 凭据轮换：修改 `.env` → `config:cache` → 重启；通知其他管理员。
- [ ] 监控日志中的 `503 Panel authentication is not configured`（配置错误）以及 429 峰值。
- [ ] 尽可能限制网络访问（VPN、防火墙/反向代理上的 IP allowlist）作为额外一层。
- [ ] 不要分享面板 URL；面板会显示 payload 和设置。

---

## Basic 认证的限制

- 没有显式退出；浏览器会保留凭据直到关闭（或清除凭据缓存）。
- 没有 2FA、按用户审计或角色。需要这些功能时，请使用 Gate + 宿主的用户/SSO 系统。
- 每个请求都会发送凭据；必须使用 TLS。
- Basic 认证不保护 CLI/服务器访问：任何能运行 `php artisan`、读取 `.env` 或读取 `bootstrap/cache/config.php` 的人都可以修改凭据或封禁 IP。请保护服务器和文件权限。
- 修改密码后，浏览器可能继续发送旧的缓存凭据；请关闭所有窗口或清除 Basic 认证凭据缓存。
- 所有管理员共用一个用户名。如果需要多个不同权限的管理员，请使用 Gate。
- 速率限制按 IP 主体（IPv6 按前缀），而不是按用户名；拥有大量 IP/前缀的攻击者仍然可以尝试，因此密码必须足够强。

如果你的需求包含以上任何一项，请使用 **Laravel Gate**（如需要，可同时保留 Basic 认证作为第二层）。

---

## 故障排查

| 症状 | 常见原因 | 解决方法 |
|---|---|---|
| 反复弹出登录框 | 密码错误；哈希引号错误；未运行 `config:cache` | 检查 `.env`，重新生成哈希，运行 `config:cache`，重启。 |
| 503 | `WAFFLE_AUTH=true` 但 user/password 为空 | 填写 `WAFFLE_USER` 和 `WAFFLE_PASSWORD(_HASH)`。 |
| URL 是 HTTPS 却返回 403 | `require_https` 启用且 `TrustProxies` 不正确 | 修正 `TrustProxies`，或设置 `WAFFLE_AUTH_REQUIRE_HTTPS=false`。 |
| 不弹窗，持续 401 | Apache/FastCGI 丢弃了 `Authorization` 头 | 启用 `CGIPassAuth On`（Apache 2.4.13+），或把 `Authorization` 头转发给 PHP-FPM；用 `curl -u` 测试。 |
| 持续 429 | 该 IP/主体失败次数过多 | 等待 `Retry-After` 后重试；测试时可运行 `php artisan cache:clear` 清除状态。 |
| 未登录面板仍然打开 | `WAFFLE_AUTH` 未读取（配置缓存）或宿主覆盖了路由/中间件 | 运行 `config:cache`，检查 `php artisan route:list --path=waf -v`，确认存在 `waffle.panel.auth`。 |
| 宿主页面上的面板链接消失 | 认证启用时，`@can('viewWaffle')` 在面板请求之外被求值 | 显式显示链接，或定义宿主 Gate。 |
| 登录后宿主 Gate 拒绝 | 宿主 Gate 不允许 user/null | 调整 Gate；Basic 认证不能替代宿主授权。 |

---

## 面向包开发者

涉及的文件：

| 文件 | 作用 |
|---|---|
| `config/waffle.php` | `panel.auth` 配置块（env + 默认值）。 |
| `src/Http/Middleware/WafflePanelAuth.php` | Basic 认证、速率限制、HTTPS、失败关闭。 |
| `src/WaffleServiceProvider.php` | `waffle.panel.auth` 别名、中间件装配、默认 Gate。 |
| `src/Console/HashPasswordCommand.php` | `php artisan waffle:hash-password`。 |
| `routes/panel.php` | 12 个面板路由（仪表盘、静态资源、事件、封禁、设置）。 |

面板中间件顺序：`waffle.panel.auth` → 宿主中间件（`panel.middleware`，默认 `web`）→ `can:viewWaffle`。认证被刻意放在最前面，这样没有凭据的请求不会启动会话/CSRF，且速率限制对所有方法生效；宿主中间件和 Gate 只在认证通过后运行。如果宿主需要必须在认证之前运行的中间件（例如 IP allowlist），请放在全局中间件或反向代理中，而不是 `panel.middleware`。认证中间件在请求时读取配置（而不是在启动时），因此测试安全，配置缓存时也安全。

添加另一种认证方式（例如 TOTP）应作为单独的中间件，同时设置 `waffle.panel.authenticated`，然后放在 `can:viewWaffle` 之前。

不要在 `panel.path` 前缀下添加缺少相同中间件组（`waffle.panel.auth` + `can:viewWaffle`）的自定义面板路由。这样的路由不受保护。Basic 认证的 realm 应保持唯一（`WAFFLE_AUTH_REALM`），以免浏览器把凭据复用到同一 origin 的其他区域。

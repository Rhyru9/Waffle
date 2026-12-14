<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo-light.png">
  <img src="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo.png" alt="Waffle" width="320">
</picture>

### Файрвол приложений для Laravel и PHP

Waffle проверяет каждый параметр запроса внутри вашего приложения, блокирует инъекции, опасные загрузки и открытые редиректы<br>
и показывает каждое решение во встроенной панели. Без прокси и внешних сервисов.

[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle?label=packagist&color=0f766e)](https://packagist.org/packages/rhyru9/waffle)
[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](#быстрый-старт)
[![Laravel](https://img.shields.io/badge/Laravel-11%20%7C%2012%20%7C%2013-FF2D20?logo=laravel&logoColor=white)](#быстрый-старт)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

[Быстрый старт](#быстрый-старт) · [Возможности](#возможности) · [Как это работает](#как-это-работает) · [Панель](#панель) · [Документация](#документация)

[Bahasa Indonesia](README.md) · [English](README.en.md) · [中文](README.zh.md) · **Русский**

<br>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/dashboard-ru-dark.webp">
  <img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/dashboard-ru.webp" alt="Панель Waffle" width="900">
</picture>

</div>

---

## Возможности

<table>
<tr>
<td width="33%" valign="top">

**381 правило обнаружения**<br>
21 класс атак: от SQL-инъекций и XSS до SSRF, SSTI и Log4Shell, включая варианты обхода.

</td>
<td width="33%" valign="top">

**Сначала shadow, потом enforce**<br>
Записывайте то, что было бы заблокировано, проверяйте в панели и включайте блокировку, когда уверены.

</td>
<td width="33%" valign="top">

**Встроенная панель**<br>
События с находками по каждому параметру, блокировки и настройки на `/waf`, на четырёх языках.

</td>
</tr>
<tr>
<td width="33%" valign="top">

**Защита загрузок и редиректов**<br>
Останавливает исполняемые файлы, PHP внутри изображений, zip slip, файлы в base64 и редиректы на другие хосты.

</td>
<td width="33%" valign="top">

**Репутация IP и блокировки**<br>
Нарастающие блокировки, необязательный rate limit и реальный IP клиента за Cloudflare, балансировщиками и прокси.

</td>
<td width="33%" valign="top">

**Один набор правил, два движка**<br>
Одинаковые ответы в PHP и JavaScript. Правила защищены хешами, а ошибка движка никогда не считается «нет совпадения».

</td>
</tr>
</table>

## Как это работает

```mermaid
flowchart LR
    R([Запрос]) --> M{{Middleware Waffle}}
    M -->|заблокирован или превышен лимит| X[403 / 429]
    M --> E[Читает каждый параметр<br>query · body · JSON · cookie · header · path]
    E --> S[Оценивает каждое значение<br>по 381 правилу]
    E --> G[Защита загрузок<br>и редиректов]
    S --> D{Решение}
    G --> D
    D -->|ниже порога| A([Ваше приложение])
    D -->|атака| B[403 + номер инцидента]
    D -.->|каждая находка| P[(Панель<br>/waf)]
```

Каждое значение получает оценку по каждому классу атак. В режиме `enforce` запрос с оценкой не ниже `block_threshold` (по умолчанию 4) блокируется, и посетитель видит страницу блокировки с номером инцидента, а не сработавшее правило. Повторные атаки повышают репутацию клиента, пока его IP не будет заблокирован: на 10 минут, затем на 1 час, 1 день и 7 дней.

<p align="center">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/blocked-ru.webp" alt="Что видит заблокированный посетитель: номер инцидента, но не сработавшее правило." width="560"><br>
<sub>Что видит заблокированный посетитель: номер инцидента, но не сработавшее правило.</sub>
</p>

> [!TIP]
> Waffle добавляет ещё один уровень защиты. Продолжайте проверять ввод, использовать параметризованные запросы и проверять права доступа в приложении.

## Быстрый старт

Нужны PHP 8.2+ (64-bit, `mbstring`) и Laravel 11, 12 или 13.

**1. Установка**

```sh
composer require rhyru9/waffle:^0.6
php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache   # проверить и скомпилировать правила; запускать при каждом деплое
```

**2. Запуск в режиме shadow**

```dotenv
WAFFLE_MODE=shadow                     # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1   # см. «За прокси или CDN»
```

Теперь файрвол обрабатывает каждый запрос: всё записывается, ничего не блокируется.

**3. Проверка, затем enforce**

Откройте `/waf`, одну-две недели просматривайте события **Would block**, затем переключитесь на `enforce` в панели или в `.env` и выполните `php artisan config:cache`.

<details>
<summary><b>За прокси или CDN</b></summary>
<br>

Заголовкам пересылки доверяют только тогда, когда прямое соединение приходит из `WAFFLE_TRUSTED_PROXIES`. Неверное значение приводит к тому, что блокировка попадает на прокси, а не на клиента.

| Развёртывание | `WAFFLE_TRUSTED_PROXIES` |
|---|---|
| PHP-FPM напрямую, без прокси | пусто |
| nginx или Caddy на той же машине | `127.0.0.1,::1` |
| Docker, Kubernetes, частный балансировщик | `private` |
| За Cloudflare | `cloudflare` (добавьте `,private`, если за ним стоит локальный прокси) |

При нескольких серверах приложения используйте Redis (`WAFFLE_STORE=redis`).

</details>

<details>
<summary><b>Защита только выбранных маршрутов</b></summary>
<br>

Установите `WAFFLE_GLOBAL=false` и добавьте middleware там, где он нужен:

```php
Route::middleware('waffle')->group(function () {
    // ...
});
```

</details>

<details>
<summary><b>Composer отказывается устанавливать пакет</b></summary>
<br>

Waffle содержит сигнатуры атак как данные для обнаружения, и некоторые антивирусные сканеры его помечают. Как проверить и разрешить пакет, описано в [SECURITY.md](SECURITY.md#flagged-by-malware-scanners).

</details>

## Панель

Панель на `/waf` показывает активность во времени, классы атак и основные источники, каждое событие с параметром, который его вызвал, ручные блокировки и настройки, которые можно менять без деплоя. Доступна на индонезийском, английском, китайском и русском.

<table>
<tr>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/events-ru.webp" alt="События"><br>
<sub><b>События</b> · фильтры по статусу, классу и времени</sub>
</td>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/event-ru.webp" alt="Детали события"><br>
<sub><b>Детали события</b> · совпавшее значение, правила и IP клиента</sub>
</td>
</tr>
<tr>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/bans-ru.webp" alt="Баны IP"><br>
<sub><b>Баны IP</b> · автоматические и ручные</sub>
</td>
<td width="50%" valign="top">
<img src="https://github.com/Rhyru9/Waffle/raw/develop/docs/screenshots/settings-ru.webp" alt="Настройки"><br>
<sub><b>Настройки</b> · режим, пороги и исключения без деплоя</sub>
</td>
</tr>
</table>

Вне окружения `local` панель закрыта, пока вы не включите Basic auth:

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'   # php artisan waffle:hash-password
```

После этого панель требует HTTPS и ограничивает неудачные попытки входа. Чек-лист для продакшена: [AUTH.md](adapters/laravel/AUTH.ru.md).

## Что обнаруживает

| Группа | Классы |
|---|---|
| **Инъекции** | SQL · NoSQL · LDAP · XPath · команды ОС · код · серверные шаблоны (SSTI) · CRLF и заголовки |
| **Серверная сторона** | SSRF · XXE · path traversal и включение файлов · Log4Shell (JNDI) · небезопасная десериализация |
| **Клиентская сторона** | XSS · открытый редирект · prototype pollution · CSV- и формульные инъекции |
| **Злоупотребления и разведка** | опасные загрузки · пакетные запросы GraphQL · разведывательные пробы · фаззинг |

Правила лежат в [`classes/`](classes), по одному файлу на класс.

## Без Laravel

<details>
<summary><b>PHP</b></summary>
<br>

```php
use Waffle\Inspector;

$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');   // один раз на процесс

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null или ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

Также доступны `classify($value)` без имени параметра и `scoreClasses($param, $value)` с оценкой по каждому классу.

</details>

<details>
<summary><b>JavaScript (Node 20+)</b></summary>
<br>

JS-движок пока не опубликован в npm; используйте его из клона репозитория:

```js
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null или { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

</details>

## Команды Artisan

| Команда | Назначение |
|---|---|
| `waffle:cache` | Проверить и скомпилировать правила (`--clear` удаляет кеш) |
| `waffle:status` | Режим, пороги, активные блокировки, хранилище и прокси |
| `waffle:doctor` | Проверить PHP, PCRE, каждое правило и источник IP клиента (прокси, не пишущие `X-Forwarded-For`), для отчётов в поддержку |
| `waffle:ban` · `waffle:unban` | Заблокировать или разблокировать IP, сеть IPv6 или диапазон CIDR |
| `waffle:prune` | Удалить старые события |
| `waffle:hash-password` | Создать хеш пароля для панели |

## Документация

| | |
|---|---|
| **[Руководство по Laravel](adapters/laravel/README.ru.md)** | Внедрение, настройка, реальный IP клиента, Redis, блокировки, загрузки и редиректы |
| **[Аутентификация панели](adapters/laravel/AUTH.ru.md)** | Basic auth, чек-лист для продакшена, решение проблем |
| **[Вся документация](docs/README.md)** | Архитектура, покрытие тестами и точность, настройка репутации, работа с правилами |

## Безопасность

Сообщайте об уязвимостях приватно через [GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new), а не в публичном issue. Полная политика — в [SECURITY.md](SECURITY.md).

## Лицензия

MIT, см. [LICENSE](LICENSE). Атрибуция правил — в [NOTICE](NOTICE). Для цитирования Waffle используйте [CITATION.cff](CITATION.cff).

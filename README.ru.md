# Waffle

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/logo-light.png">
    <img src="assets/logo.png" alt="Waffle" width="360">
  </picture>
</p>

**WAF уровня параметров для PHP и JavaScript.** Waffle проверяет каждый параметр запроса — строку запроса, форму,
JSON, cookie, выбранные заголовки и сегменты пути — и возвращает класс атаки, оценку и сработавшие семейства правил.
251 правило в 21 классе, два движка (PHP и JS), протестированные на идентичность решений.

[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2-777BB4.svg)](#установка)
[![Node](https://img.shields.io/badge/Node-%E2%89%A520-339933.svg)](#движки-php-и-javascript)
[![Version](https://img.shields.io/badge/version-0.2.0-blue.svg)](pack.json)
[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle.svg)](https://packagist.org/packages/rhyru9/waffle)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)

[Установка](#установка) · [Быстрый старт](#быстрый-старт-laravel) · [Интеграция с Laravel](#интеграция-с-laravel) ·
[Панель](#панель) · [Документация](#документация) · [Безопасность](SECURITY.md)

[Bahasa Indonesia](README.md) · [English](README.en.md) · [中文](README.zh.md) · **Русский**

---

## Что это

Waffle — слой обнаружения и блокировки **внутри приложения**, а не сетевой шлюз. Он подходит для Laravel
(промежуточное ПО, репутация IP, многоуровневые блокировки, панель `/waf`) или вызывается напрямую как библиотека из
PHP и Node. Правилам и движкам не нужны внешние сервисы, Python или CDN.

Что гарантируется:

- **Два движка, один ответ.** Движки PHP и JS переводят диалект регулярных выражений Python `re` при загрузке и
  проверяются на тысячах одинаковых случаев. Любое изменение ответа видно как расхождение, которое нужно осознанно
  перезаписать.
- **Правила под хеш-замком.** `pack.json` хранит sha256 каждого файла класса; `integrity.json` фиксирует файлы
  рантайма, которые входят в dist, а `integrity.test.json` — тестовый корпус в репозитории. Копия с изменёнными
  окончаниями строк (CRLF) отклоняется, а не читается наполовину верно.
- **Fail-closed.** Ошибка движка на вредоносном значении никогда не считается «нет совпадения»; адаптер Laravel
  блокирует такой запрос.

> Waffle **не заменяет** валидацию ввода, параметризованные запросы, аутентификацию или контроль доступа. Он ловит
> сигнатуры инъекций; подмена параметров без сигнатуры инъекции не обнаруживается (см.
> [Известные ограничения](#известные-ограничения)).

| Часть | Содержимое |
|---|---|
| `pack.json`, `classes/`, `integrity.json` | правила + хеш-замки рантайма |
| `integrity.test.json`, `fixtures/` | замки тестового корпуса (репозиторий/CI; не входят в Composer dist) |
| `engines/php`, `engines/js` | движки проверки |
| `adapters/laravel` | firewall для Laravel: middleware, репутация IP, блокировки, панель, команды artisan |
| `fixtures/`, `schema/` | контракты правил (векторы, регрессия, схемы) |
| `tools/` | инструменты разработчика (целостность, запись регрессии, проверка диалекта) |

<details>
<summary><b>Покрытие правил — 251 правило / 21 класс</b></summary>

| Класс | Правил | Что обнаруживает |
|---|---:|---|
| `sqli` | 68 | SQL-инъекции (union, stacked, комментарии, hex-литералы, `ORDER BY`) |
| `cmdi` | 37 | Инъекции команд (shell, Windows `cmd`, PHP exec, подстановка команд) |
| `traversal` | 20 | Обход каталогов, LFI/RFI, чувствительные файлы, нулевой байт, экзотические кодировки |
| `codei` | 18 | Инъекции кода (PHP, Node, Python, Ruby, Java, SSI) |
| `xss` | 15 | XSS (теги, обработчики событий, схема `javascript:`, DOM-стоки) |
| `recon` | 15 | Разведка: `.git`, `.env`, dot-файлы, резервные копии, манифесты зависимостей, админ-панели |
| `deser` | 13 | Небезопасная десериализация (Java, PHP, pickle, .NET, YAML, gadget) |
| `xpathi` | 9 | XPath-инъекции (функции, оси, union, тесты узлов) |
| `ssti` | 8 | Серверный шаблонный инжиниринг (Jinja, Freemarker, Velocity, ERB) |
| `nosqli` | 8 | NoSQL-инъекции (операторы MongoDB, `$where`, Redis) |
| `xxe` | 6 | XML external entity (`DOCTYPE`, сущности, XInclude, XSLT) |
| `ssrf` | 5 | SSRF (loopback, частные IP, метаданные облака, схемы) |
| `ldapi` | 5 | LDAP-инъекции (фильтры, шаблоны, выход из контекста) |
| `crlf` | 5 | CRLF / инъекции в заголовки, инъекции в заголовки писем |
| `jndi` | 4 | JNDI-инъекции (Log4Shell, вложенные lookup) |
| `upload` | 3 | Признаки вредоносной загрузки (двойные расширения, нулевой байт) |
| `fuzz` | 3 | Строки формата, переполнения, нулевые байты |
| `redirect` | 3 | Открытые перенаправления (`//host`, userinfo, схемы) |
| `graphql` | 2 | GraphQL introspection и подозрительные операции |
| `protopol` | 2 | Загрязнение прототипа (`__proto__`, `constructor.prototype`) |
| `csvi` | 2 | CSV-инъекции (формулы, DDE) |

</details>

## Быстрый старт (Laravel)

Требования: PHP 8.2+ с `mbstring`, Laravel 11/12/13, Composer.

```sh
# из корня приложения Laravel
composer require rhyru9/waffle

php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache    # проверка хешей + компиляция правил
```

Добавьте в `.env`:

```dotenv
WAFFLE_MODE=shadow
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1
```

Запустите приложение и откройте `/waf`. Начальный режим — **shadow**: всё записывается, ничего не блокируется. Когда
накопится достаточно данных, переключитесь в **enforce** через панель (Настройки) или `WAFFLE_MODE=enforce`, затем
выполните `php artisan config:cache`.

> Устанавливается из Packagist (<https://packagist.org/packages/rhyru9/waffle>). Чтобы закрепить версию:
> `composer require rhyru9/waffle:^0.2`.

## Установка

### Laravel

Устанавливается из Packagist:

```sh
composer require rhyru9/waffle
php artisan migrate
php artisan waffle:cache
```

Package discovery регистрирует `Waffle\Laravel\WaffleServiceProvider` и подключает firewall ко всем запросам
(`WAFFLE_GLOBAL=true`, значение по умолчанию). Фронтенд-ресурсов и шагов сборки нет; CSS панели встроен.

Если хотите менять конфигурацию в файле, опубликуйте её:

```sh
php artisan vendor:publish --tag=waffle-config      # config/waffle.php
php artisan vendor:publish --tag=waffle-migrations  # опционально: копировать миграции
```

Полное руководство (shadow → enforce, прокси, Redis, блокировки, хранилище) —
**[adapters/laravel/README.md](adapters/laravel/README.md)**.

### Автономный PHP

```sh
composer require rhyru9/waffle
```

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Waffle\Inspector;

// $root = каталог с pack.json и integrity.json
$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null, или ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

`load()` проверяет `integrity.json`, хеш каждого класса и компилирует все шаблоны. Вызывайте один раз на процесс
(не на запрос) и сохраняйте результат. Требуется PCRE2 ≥ 10.23.

### Node.js

Движок JS и пакет правил пока `private: true` и не опубликованы в npm. Используйте их прямо из клона репозитория:

```js
// запускать из корня клона репозитория
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null, или { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

Node ≥ 20 (ESM). Чтобы использовать как зависимость другого проекта, укажите `file:`/workspace на каталог
`engines/js`, а `@waffle/rules` — на корень репозитория.

## Обновление

```sh
composer update rhyru9/waffle
php artisan waffle:cache        # обязательно: перекомпиляция после изменения правил
php artisan waffle:status       # режим, пороги, драйвер состояния, прокси
```

`waffle:cache` заново проверяет хеши и пишет `bootstrap/cache/waffle-pack.php`. Запускайте и при каждом деплое: без
этого первый запрос тратит ~160 мс на загрузку и компиляцию правил.

Чтобы закрепить версию, используйте ограничение релиза, например `"rhyru9/waffle": "^0.2"`.

## Интеграция с Laravel

### Глобально или для отдельных маршрутов

По умолчанию проверяются все запросы. Только для выбранных маршрутов:

```dotenv
WAFFLE_GLOBAL=false
```

```php
// routes/web.php — псевдоним 'waffle' уже зарегистрирован сервис-провайдером
Route::middleware('waffle')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/checkout', [CheckoutController::class, 'store']);
});
```

### Минимальные переменные окружения

```dotenv
WAFFLE_MODE=shadow                  # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=private      # пусто, 127.0.0.1,::1, private или cloudflare
WAFFLE_STORE=auto                   # auto | redis | cache
```

Остальное (пороги, репутация, ограничения размера, исключения, проверяемые заголовки) находится в
`config/waffle.php` и может меняться из панели. Значения панели переопределяют файл конфигурации.

### Redis для нескольких серверов

```sh
composer require predis/predis      # или расширение phpredis
```

```dotenv
CACHE_STORE=redis
REDIS_CLIENT=predis
WAFFLE_STORE=redis
```

С Redis репутация, блокировки, ограничение частоты и статистика вычисляются атомарно Lua-скриптом внутри Redis,
поэтому несколько серверов приложения делят одно состояние. Драйвер `cache` (файл/БД) тоже работает, но не атомарен.

### За прокси

Waffle сам определяет IP клиента и не полагается на `TrustProxies` Laravel. Заголовки пересылки читаются только когда
прямое соединение приходит из `WAFFLE_TRUSTED_PROXIES`:

| Размещение | Значение |
|---|---|
| PHP-FPM напрямую, без прокси | пусто |
| nginx/Caddy на той же машине | `127.0.0.1,::1` |
| Docker / Kubernetes / приватный LB | `private` |
| За Cloudflare | `cloudflare` (+ `,private`, если за ним есть локальный прокси) |

Ошибка здесь означает, что блокировки попадут на IP прокси (все посетители) или атакующий сможет подделать IP.
Порядок заголовков и нормализация IPv6 описаны в
[adapters/laravel/README.md](adapters/laravel/README.md#ip-asli-klien-origin-ip).

## Панель

Панель аналитики находится на `/waf` (меняется через `panel.path`): сводка за 24 часа, график по часам, классы атак,
топ IP, список событий с фильтрами, находки по каждому параметру, ручная блокировка/разблокировка и настройки
режима/порогов/репутации.

| Страница | Эндпоинт |
|---|---|
| Сводка | `GET /waf` |
| События | `GET /waf/events`, `GET /waf/events/{id}` |
| Блокировки | `GET/POST /waf/bans`, `POST /waf/bans/lift` |
| Настройки | `GET/POST /waf/settings`, `POST /waf/settings/reset` |

По умолчанию панель открыта только в окружении `local`. Для продакшена включите Basic-аутентификацию из `.env` (без
таблицы пользователей):

```dotenv
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Создайте хеш командой `php artisan waffle:hash-password` — именно она создаёт хеш; никогда не записывайте сюда пароль
в открытом виде. `WAFFLE_PASSWORD_HASH` **должен** содержать хеш (bcrypt/argon), а одинарные кавычки не дают shell
интерпретировать `$`. После изменения `.env` выполните `php artisan config:cache`.

У Basic-аутентификации есть защита от перебора (`WAFFLE_AUTH_MAX_ATTEMPTS`, по умолчанию 10 попыток за 60 секунд на
IP) и требование HTTPS вне `local`/`testing`. Если в приложении уже есть пользователи/роли, панель можно
дополнительно закрыть Gate `viewWaffle`. Чек-лист продакшена и диагностика:
**[adapters/laravel/AUTH.md](adapters/laravel/AUTH.md)**.

## Конфигурация

Только у части настроек есть переменные `.env`; остальные живут в `config/waffle.php` или в панели.

| Переменная | По умолчанию | Описание |
|---|---|---|
| `WAFFLE_MODE` | `shadow` | `off`, `shadow`, `enforce`. Значения панели переопределяют. |
| `WAFFLE_GLOBAL` | `true` | `false` = подключать middleware `waffle` самостоятельно на маршрутах. |
| `WAFFLE_TRUSTED_PROXIES` | `127.0.0.1,::1` | Доверенные прокси; пресеты `private`, `cloudflare`. |
| `WAFFLE_RATE_LIMIT` | `false` | 300 запросов/60 секунд на субъект (настраивается в конфиге). |
| `WAFFLE_STORE` | `auto` | `auto`, `redis` или `cache`. |
| `WAFFLE_REDIS_CONNECTION` | `default` | Имя подключения Redis в Laravel. |
| `WAFFLE_AUTH` | `false` | Включить Basic-аутентификацию панели. |
| `WAFFLE_USER` | — | Имя пользователя панели. |
| `WAFFLE_PASSWORD_HASH` | — | Хеш из `waffle:hash-password` (рекомендуется). |
| `WAFFLE_PASSWORD` | — | Альтернатива с паролем в открытом виде (не рекомендуется). |
| `WAFFLE_AUTH_REALM` | `Waffle panel` | Realm в `WWW-Authenticate`. |
| `WAFFLE_AUTH_MAX_ATTEMPTS` | `10` | Максимум неудачных попыток на IP за окно. |
| `WAFFLE_AUTH_DECAY_SECONDS` | `60` | Длина окна ограничения попыток. |
| `WAFFLE_AUTH_REQUIRE_HTTPS` | не `local` | Требовать TLS для панели. |

Важные ключи в `config/waffle.php`: `block_threshold` (по умолчанию 4), `detect_threshold` (по умолчанию пакета: 3),
`reputation.*`, `limits.*` (значения > 8 КБ проверяются не полностью), `except.paths`, `except.params`,
`inspect.headers`, `on_error` (`block` = fail-closed).

## Команды artisan

| Команда | Назначение |
|---|---|
| `waffle:cache` / `waffle:cache --clear` | Проверить + скомпилировать правила в `bootstrap/cache/waffle-pack.php`. |
| `waffle:status` | Режим, пороги, активные блокировки, драйвер состояния, прокси, лимит частоты. |
| `waffle:ban {ip} --minutes= --reason=` | Ручная блокировка IP/CIDR; пустые minutes = навсегда. |
| `waffle:unban {ip}` | Снять блокировку и обнулить репутацию (IPv6: весь /64). |
| `waffle:prune --days=` | Удалить события старше N дней; запускать ежедневно. |
| `waffle:hash-password` | Создать хеш для `WAFFLE_PASSWORD_HASH`. |
| `waffle:doctor` | PHP/PCRE/разрядность/JIT и компиляция всех правил (для диагностики). |

## Движки PHP и JavaScript

Оба движка принимают `(param, value)` и возвращают победивший класс выше порога или `null`:

```php
$engine = \Waffle\Inspector::load($root);
$engine->inspect('file', '../../etc/passwd');   // ?array
$engine->classify('<script>alert(1)</script>'); // без имени параметра
$engine->scoreClasses('q', "' OR 1=1 -- ");     // оценки всех классов
```

```js
const pack = await loadPack(root);
inspect('file', '../../etc/passwd', pack);
classify('<script>alert(1)</script>', pack);
scoreClasses('q', "' OR 1=1 -- ", pack);
```

Правила написаны в диалекте **Python `re`**, а не PCRE или JS. Каждый движок переводит их при загрузке, чтобы `\w`,
`\d`, `\s`, `\b`, `.`, `$`, `str.lower()`, `unquote_plus` и `html.unescape` вели себя как в Python — включая таблицы
Unicode 15.1. Конструкции, которые нельзя гарантировать (например, `\B`, `[]a]`), отклоняются при загрузке, а не
угадываются. Карта модулей — в [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

Для данных запроса `engines/js` также предоставляет `loadCatalog`, `matchCatalog`, `matchPath`, `observeHar`,
`observeParamlog` и `pathParams` (каталоги OpenAPI/Swagger и наблюдение HAR/paramlog).

## Изменение правил

`pack.json` + `classes/*.json` — источник истины; Python не нужен.

1. Измените `classes/<class>.json` (шаблоны в диалекте Python `re`, должны быть линейными).
2. Добавьте доказательства в `fixtures/vectors/<class>.json`: `fires`, `detect` и `benign`, если нужно.
3. Запустите `node tools/integrity.mjs`, `node tools/record-regression.mjs`, затем снова `node tools/integrity.mjs`.
4. Запустите `npm test` и `composer test`.

Не редактируйте `pack.json`, `integrity.json`, `integrity.test.json` или `fixtures/regression.json` вручную. Полный процесс:
**[docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md)**.

## Тестирование

```sh
npm test          # JS: регрессия, векторы правил, кросс-движок JS↔PHP, сломанные пакеты, request/
composer test     # PHP: 10 этапов (фикстуры, сырые байты, PCRE, диалект, плохие пакеты, схема, линейность, регрессия, векторы)
```

- `node tools/integrity.mjs --check` — хеши классов в `pack.json`, манифесте рантайма `integrity.json` и тестовом манифесте `integrity.test.json` всё ещё совпадают.
- `node tools/record-regression.mjs --check` — ответы пакета всё ещё совпадают с `fixtures/regression.json`.
- `node ../shadow/eval-rules.mjs --split dev|test` — recall/FPR на CSIC 2010 (в исследовательском репозитории, не в
  пакете).
- Опциональные инструменты Python: `tools/check_rules.py`, `check_dialect.py`, `check_pytables.py`, `check_perf.py`,
  `check_schema.py`, `check_layout.py`.

Что доказано, а что нет: **[docs/COVERAGE.md](docs/COVERAGE.md)**.

## Известные ограничения

- **На основе сигнатур.** Параметры проверяются по шаблонам; подмена параметров без сигнатуры инъекции (например,
  `price=100` → `price=1`) не обнаруживается. На CSIC 2010 recall составляет 25% для атак с параметрами при 0
  ложных срабатываний.
- **Multipart:** проверяется только имя файла, а не его содержимое.
- **Размер:** значения > 8 КБ проверяются не полностью (по умолчанию `flag` + 1 балл репутации). Ограничение
  защищает от линейной стоимости regex, которая всё равно растёт с размером.
- **Хеш ≠ подлинность.** Хеши доказывают согласованность файлов, а не подлинность пакета. Если подлинность важна,
  запишите sha256 `integrity.json` (манифеста рантайма) в релизном конвейере и сравните перед загрузкой.
  `integrity.test.json` существует только в репозитории и не входит в пакет.
- **CRLF.** Копия на Windows с `core.autocrlf=true` меняет байты и делает пакет незагружаемым (fail-closed).
  `.gitattributes` требует `eol=lf`.
- **Ограничения PCRE.** Значения около 1 млн символов могут достичь `pcre.backtrack_limit` в некоторых правилах;
  PHP бросает `RuntimeException`, а не возвращает «нет совпадения». Перехватывайте и блокируйте/изолируйте.
- **Известные пробелы правил.** `ldapi.ldap_composite` не срабатывает на операторах без открывающей скобки; payload
  всё равно ловится другим классом с меньшей оценкой. `redirect.redir_scheme` работает на представлении `n`,
  поэтому `data:` в любом параметре считается перенаправлением.
- **Windows/PCRE.** Нужен **64-битный** PHP и PCRE2 >= 10.23. Если шаблон не компилируется, запустите
  `php artisan waffle:doctor`; начиная с 0.1.1 автоматически пробует компактный перевод, а `pcre.jit=0` — обходной
  путь, если сборка PCRE2 отвергает большой шаблон.

Полные цифры производительности и ограничения: [docs/COVERAGE.md](docs/COVERAGE.md).

## Документация

| Документ | Содержимое |
|---|---|
| [adapters/laravel/README.md](adapters/laravel/README.md) | Установка в Laravel, shadow → enforce, панель, прокси, Redis, блокировки |
| [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md) | Basic-аутентификация панели, чек-лист продакшена, диагностика |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Карта модулей, «если X не так — менять здесь» |
| [docs/COVERAGE.md](docs/COVERAGE.md) | Цепочка доказательств, что тестируется, ограничения и производительность |
| [docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md) | Как добавлять и менять правила |
| [SECURITY.md](SECURITY.md) | Политика сообщения об уязвимостях |
| [CITATION.cff](CITATION.cff) | Метаданные для цитирования |
| [NOTICE](NOTICE) | Атрибуция правил и таблиц Unicode/HTML5 |
| [LICENSE](LICENSE) | Лицензия MIT |

## Безопасность и цитирование

Не открывайте публичный issue с деталями эксплойта. Используйте
[GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new) или свяжитесь с мейнтейнером
для приватного канала. Полная политика: [SECURITY.md](SECURITY.md).

Если вы используете Waffle в научной работе, цитируйте его по метаданным в [CITATION.cff](CITATION.cff).

## Лицензия

MIT — см. [LICENSE](LICENSE).

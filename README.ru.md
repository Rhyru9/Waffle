# Waffle

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo-light.png">
    <img src="https://github.com/Rhyru9/Waffle/raw/develop/assets/logo.png" alt="Waffle" width="360">
  </picture>
</p>

**WAF уровня параметров для PHP и JavaScript.** Waffle проверяет каждый параметр запроса (строку запроса, форму, JSON, cookie, выбранные заголовки, сегменты пути) и возвращает класс атаки, оценку и сработавшие семейства правил. Движки PHP и JS выполняют одни и те же правила.

[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2-777BB4.svg)](#установка)
[![Node](https://img.shields.io/badge/Node-%E2%89%A520-339933.svg)](#автономное-использование)
[![Packagist](https://img.shields.io/packagist/v/rhyru9/waffle.svg)](https://packagist.org/packages/rhyru9/waffle)
[![CI](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/Rhyru9/Waffle/actions/workflows/ci.yml)

[Установка](#установка) · [Автономное использование](#автономное-использование) · [Панель](#панель) · [Ограничения](#известные-ограничения) · [Документация](#документация)

[Bahasa Indonesia](README.md) · [English](README.en.md) · [中文](README.zh.md) · **Русский**

---

## Что это

Слой обнаружения и блокировки **внутри приложения**, а не сетевой шлюз. Устанавливается в Laravel (middleware, репутация IP, блокировки, панель `/waf`) или вызывается как библиотека из PHP и Node. Не требует внешних сервисов, Python или CDN.

Обнаруживаемые классы: SQLi, XSS, command/code injection, path traversal, SSRF, XXE, десериализация, NoSQL/LDAP/XPath injection, SSTI, CRLF, JNDI, open redirect, prototype pollution, CSV injection, recon, опасные загрузки, GraphQL и фаззинг (format string, overflow). Полный список — в каталоге `classes/`.

- **Два движка, один ответ.** Оба тестируются на одном и том же регрессионном корпусе. Изменённый ответ виден как расхождение, которое нужно осознанно перезаписать.
- **Правила под хеш-замком.** `pack.json` и `integrity.json` фиксируют правила; изменённый файл отклоняется при загрузке.
- **Fail-closed.** Ошибка движка на вредоносном значении не считается «нет совпадения»; адаптер Laravel блокирует запрос.

> Waffle не заменяет валидацию ввода, параметризованные запросы, аутентификацию или контроль доступа.

## Установка

Требования: PHP 8.2+ с `mbstring`, Laravel 11/12/13, Composer.

```sh
composer require rhyru9/waffle
php artisan migrate        # waffle_events, waffle_bans, waffle_settings
php artisan waffle:cache   # проверка хешей + компиляция правил
```

`.env`:

```
WAFFLE_MODE=shadow                    # off | shadow | enforce
WAFFLE_TRUSTED_PROXIES=127.0.0.1,::1
```

Начальный режим — `shadow`: всё записывается, ничего не блокируется. Откройте `/waf`, а когда данных достаточно, переключитесь на `enforce` (из панели или `.env`) и выполните `php artisan config:cache`.

Service provider регистрируется автоматически, и firewall применяется ко всем запросам. Только для выбранных маршрутов задайте `WAFFLE_GLOBAL=false` и используйте `Route::middleware('waffle')`.

Зафиксировать версию: `composer require rhyru9/waffle:^0.5`. После обновления и при каждом деплое запускайте `php artisan waffle:cache`; без этого первый запрос загружает и компилирует правила (~160 мс).

<!-- временно: удалить после снятия флага malware -->
> Composer 2.10+ отклоняет версии, помеченные сканерами malware. Waffle содержит сигнатуры атак как данные для обнаружения. Если установка отклонена, см. [SECURITY.md](SECURITY.md).

### За прокси

Заголовки пересылки принимаются только тогда, когда прямое соединение приходит из `WAFFLE_TRUSTED_PROXIES`. Ошибка означает, что блокировки попадут на IP прокси, или IP клиента можно подделать.

| Размещение | Значение |
| --- | --- |
| PHP-FPM напрямую, без прокси | пусто |
| nginx/Caddy на той же машине | `127.0.0.1,::1` |
| Docker / Kubernetes / частный LB | `private` |
| За Cloudflare | `cloudflare` (+ `,private`, если перед ним локальный прокси) |

Для нескольких серверов приложения используйте Redis (`WAFFLE_STORE=redis`). Подробности в [adapters/laravel/README.md](adapters/laravel/README.md).

## Автономное использование

PHP:

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Waffle\Inspector;

$engine = Inspector::load(__DIR__ . '/vendor/rhyru9/waffle');

$hit = $engine->inspect('q', "' OR 1=1 -- ");
// null или ['class' => 'sqli', 'score' => 8, 'families' => ['boolean', 'quote']]
```

`load()` проверяет целостность и компилирует все шаблоны. Вызывайте один раз на процесс. Требуется PCRE2 ≥ 10.23. Также доступны `classify($value)` (без имени параметра) и `scoreClasses($param, $value)` (оценка по классам).

Node ≥ 20 (ESM). Движок JS не опубликован в npm; используйте его из checkout:

```js
import { loadPack, inspect } from './engines/js/src/index.js';

const pack = await loadPack('.');
const hit = inspect('q', "' OR 1=1 -- ", pack);
// null или { class: 'sqli', score: 8, families: ['boolean', 'quote'] }
```

## Панель

Панель находится в `/waf` (изменяется через `panel.path`): сводка, события с находками по параметрам, ручные блокировки, настройки режима и порога. По умолчанию открыта только в окружении `local`. Для продакшена включите Basic auth:

```
WAFFLE_AUTH=true
WAFFLE_USER=admin
WAFFLE_PASSWORD_HASH='$2y$12$...'
```

Создайте хеш командой `php artisan waffle:hash-password`. Панель требует HTTPS вне `local`/`testing` и ограничивает неудачные попытки входа. После изменения `.env` выполните `php artisan config:cache`. Чек-лист продакшена: [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md).

## Команды artisan

| Команда | Назначение |
| --- | --- |
| `waffle:cache` | Проверить и скомпилировать правила (`--clear` удаляет кэш). |
| `waffle:status` | Режим, пороги, активные блокировки, драйвер состояния, прокси. |
| `waffle:doctor` | Проверка PHP/PCRE/JIT и компиляция всех правил для отчётов поддержки. |

Другие команды (`waffle:ban`, `waffle:unban`, `waffle:prune`, `waffle:hash-password`) и полная конфигурация — в [adapters/laravel/README.md](adapters/laravel/README.md).

## Известные ограничения

- **На основе сигнатур.** Подмена параметров без шаблона инъекции (например, `price=100` → `price=1`) не обнаруживается. На CSIC 2010 (test split, 9 713 атак с параметрами): recall обнаружения 28,0%, recall блокировки 27,0%, 0 ложных срабатываний из 8 039 нормальных запросов. Через адаптер Laravel (проверяются также путь, cookie и User-Agent; `password` исключён по умолчанию), по всем 12 490 атакам, включая атаки без параметров: обнаружение 31,7%, блокировка 20,8%, 0 ложных срабатываний из 18 021 нормального запроса.
- **Загружаемые файлы:** правила инъекций читают только имя файла, не содержимое. Защита загрузок в адаптере Laravel проверяет содержимое на то, что сервер может выполнить (PHP-код, PHP в изображениях, содержимое zip), а не на полезные нагрузки инъекций.
- **Размер:** значения до 128 КБ сканируются целиком (`limits.max_value_bytes`, бюджет 512 КБ на запрос в `limits.max_scan_bytes`). Более крупные значения сканируются блоками, но считаются не просканированными целиком и блокируются в режиме enforce (`limits.oversize_action`, по умолчанию `block`).
- **Сырые тела:** тело, которое PHP не разбирает, проверяется как `_raw`, если его содержимое — текст (корректный UTF-8 без байта NUL), независимо от Content-Type. Бинарные тела (изображения, zip, PDF) не проверяются.
- **Хеш ≠ подлинность.** Хеши доказывают согласованность файлов, а не подлинность пакета. Если подлинность важна, запишите sha256 `integrity.json` (манифеста рантайма) в релизном конвейере и сравните перед загрузкой. `integrity.test.json` существует только в репозитории.
- **CRLF.** Копия Windows с `core.autocrlf=true` меняет байты, и пакет отклоняется. `.gitattributes` требует `eol=lf`.
- **Ограничение PCRE.** Значения около 1 млн символов могут достичь `pcre.backtrack_limit`; PHP выбрасывает `RuntimeException`, а не возвращает «нет совпадения». Перехватите и заблокируйте или изолируйте.
- **Windows.** Нужен 64-битный PHP и PCRE2 ≥ 10.23. Если появляется `pola gagal dikompilasi`, запустите `php artisan waffle:doctor`.

Полные ограничения и цифры производительности: [docs/COVERAGE.md](docs/COVERAGE.md).

## Документация

- [adapters/laravel/README.md](adapters/laravel/README.md): установка в Laravel, shadow → enforce, прокси, Redis, блокировки, конфигурация
- [adapters/laravel/AUTH.md](adapters/laravel/AUTH.md): Basic auth панели и диагностика
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): карта модулей
- [docs/COVERAGE.md](docs/COVERAGE.md): что тестируется, ограничения, производительность
- [docs/RULE-WORKFLOW.md](docs/RULE-WORKFLOW.md): изменение правил и запуск тестов (регрессия, векторы, каталог и `integrity.test.json` находятся только в репозитории, не в пакете Composer)

## Безопасность, цитирование, лицензия

Не открывайте публичный issue с деталями эксплойта; используйте [GitHub Security Advisories](https://github.com/Rhyru9/Waffle/security/advisories/new). Полная политика: [SECURITY.md](SECURITY.md). Цитирование: [CITATION.cff](CITATION.cff). Лицензия MIT: [LICENSE](LICENSE); атрибуция правил в [NOTICE](NOTICE).

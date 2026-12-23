# AGENTS.md — File Collection

Инструкции для AI-агентов и разработчиков, работающих с этим репозиторием.

> Родительский `/home/niknibud/Projects/AGENTS.md` описывает Python/FastAPI-проект и **к данному репозиторию не относится**.

## Проект

- **Тип:** PHP 8.2-приложение (без фреймворка, процедурный стиль с переходом к слоистой структуре)
- **Назначение:** загрузка и хранение файлов учеников, админ-панель учителя
- **Стек:** PHP 8.2 (PDO, session, mbstring, fileinfo), MySQL 8.0, Apache, Bootstrap 5.3 (CDN), Docker Compose
- **Язык интерфейса, комментариев и документации:** русский; идентификаторы кода — английский

## Документация по состоянию проекта

Перед любыми изменениями ознакомьтесь с:

- [`analysis.md`](analysis.md) — найденные ошибки, уязвимости и неэффективные решения (ID вида `F-01`, `S-01`, `P-01`, `D-01`).
- [`refactoring_plan.md`](refactoring_plan.md) — план рефакторинга по фазам `P0` → `P6` с критериями приёмки и целевой структурой.

**Порядок работ:** строго по фазам. Не переносить код в новую архитектуру (фаза 3), пока не закрыты падения и критические уязвимости (фазы 0–2). Каждая фаза должна оставлять приложение работоспособным.

## Структура (после фазы 5)

```
index.php              # front controller: конфиг → контейнер → Bootstrap → роутер
login.php, admin.php, dashboard.php, profile.php, download.php,
delete.php, logout.php, install.php   # тонкие обёртки URL → index.php (FC_ROUTE)
config/config.php      # чтение ENV / config.local.php, константы
config/config.local.php        # секреты хостинга (не коммитится)
config/container.php   # сборка зависимостей (DI-контейнер)
src/                   # Bootstrap, Container, View, Log, Http/, Database/, Repository/,
                       # Service/, Storage/, Validation/, Util/, Controller/
templates/             # layout.php, страницы и admin/ (реальная разметка)
assets/                # app.css, app.js (CSP без unsafe-inline)
bin/                   # migrate.php, create-admin.php, storage-audit.php, coverage-check.php (CLI)
tests/                 # только для разработки: bootstrap.php, AppTestCase, Support/,
                       # Unit/, Integration/, Security/
composer.json          # dev-зависимости (phpunit, phpstan, infection), PSR-4: App\ → src/, Tests\ → tests/
phpunit.xml, phpstan.neon, infection.json5  # конфигурация тестов, анализа и мутаций
.github/workflows/ci.yml   # CI: php -l, phpstan, phpunit, покрытие (≥80%), мутации, docker build
build/                 # артефакты покрытия и мутаций (не коммитится)
sql/001_initial.sql    # единая начальная схема
sql/migrations/        # версионированные миграции
docker/apache.conf     # конфиг Apache
.htaccess              # запреты для виртуального хостинга (config/, src/, logs/, uploads/ и др.)
config/.htaccess и др. # дубли в служебных каталогах — страховка при отключённом mod_rewrite
.user.ini              # лимиты PHP и часовой пояс для хостинга (PHP-FPM)
.gitattributes         # состав релизной сборки для хостинга (git archive, export-ignore)
Dockerfile, docker-compose.yml
uploads/               # файлы пользователей (содержимое не коммитится; .gitkeep/.htaccess — в Git)
logs/                  # логи приложения (не коммитится, закрыт от веба)
```

Развёртывание на хостинге: корень сайта = `public_html`, секреты — в `config/config.local.php`,
первый админ — через `install.php` (при заданном `SETUP_TOKEN`) или CLI. Docker — только для разработки.
`vendor/`, `tests/` и `composer.*` на хостинг не загружаются (и всё равно закрыты от веба).
Пошаговая инструкция — в [`DEPLOY.md`](DEPLOY.md); чистую релизную копию даёт `git archive HEAD`.

## Команды

```bash
# Локальная проверка синтаксиса всех PHP-файлов
find . -name '*.php' -not -path './.git/*' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l

# Запуск через Docker
docker compose up --build -d
docker compose logs -f app
docker compose down

# Тесты и статический анализ (в отдельном сервисе с тестовой БД)
docker compose --profile test run --rm tests
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite unit
docker compose exec app php vendor/bin/phpstan analyse

# Покрытие (pcov, порог 80%) и мутационное тестирование (Infection)
docker compose --profile test run --rm tests composer coverage
docker compose --profile test run --rm tests composer mutation
```

PHP на хосте может быть не установлен — проверку синтаксиса выполнять внутри контейнера:
`docker compose exec app sh -c "find /var/www/html -name '*.php' -print0 | xargs -0 -n1 php -l"`.

## Обязательные правила при написании кода

### Безопасность (не нарушать ни при каких обстоятельствах)

1. **CSRF:** все мутирующие операции — только `POST` + проверка токена через `AbstractController::requireCsrf()` (при неверном/пустом токене — 403). `verifyCsrfToken()` обязан отклонять пустой токен и отсутствующий токен в сессии. `GET` используется только для чтения.
2. **Права доступа:** ученик видит и скачивает только свои файлы; админ — все. Проверка прав выполняется на стороне сервера при каждом запросе, а не по ссылке в UI.
3. **Сессия:** `HttpOnly`, `SameSite=Lax`, `Secure` (на HTTPS), `use_strict_mode`, `session_regenerate_id(true)` при входе; актуальную роль/данные пользователя брать из БД, а не доверять устаревшей копии в `$_SESSION`.
4. **Файлы:** проверять не только расширение, но и MIME-тип по содержимому (`finfo`) и сигнатуры; не разрешать `svg`; санитизировать `original_name`; в `Content-Disposition` добавлять RFC 5987 (`filename*=UTF-8''...`); путь читать только через `realpath()` с проверкой границ `UPLOAD_DIR`.
5. **SQL:** только prepared statements (`prepare()` + `execute()`), никогда `query()` с плейсхолдерами; никакой конкатенации пользовательского ввода в SQL.
6. **Вывод:** экранировать все пользовательские данные (`htmlspecialchars` с `ENT_QUOTES | ENT_SUBSTITUTE`); не выводить сообщения PDO/стек вызовов конечному пользователю — писать в логи.
7. **Секреты:** не хранить пароли по умолчанию и ключи в коде/README; секреты — через переменные окружения, `.env` (Docker) или `config/config.local.php` (хостинг, в `.gitignore`). Служебные каталоги (`config/`, `src/`, `sql/`, `docker/`, `bin/`, `templates/`, `logs/`, `vendor/`, `tests/`) и файлы `.env`/`.git`/`.user.ini` не должны быть доступны через веб (Apache `<Directory>` в Docker и `.htaccess` на хостинге).
8. **Логи:** писать события через `App\Log` (`Log::info|warning|error|exception`), а не через `error_log()` напрямую; в логи не попадают пароли, токены и содержимое файлов.

### Стиль и архитектура

- PHP 8.2, объявлять строгие типы параметров и возвращаемых значений; для строк/error messages использовать `mb_*` функции (не `strlen` для UTF-8).
- Не добавлять `global $pdo` в новый код; новые модули собирать через DI/контейнер (см. фазу 3).
- Не размещать SQL и бизнес-логику в шаблонах и контроллерах.
- Все мутирующие операции с ФС и БД выполнять атомарно: сначала БД в транзакции, затем файлы; при удалении ученика удалять и его физические файлы; при ошибке `INSERT` удалять уже перемещённый файл.
- Уведомления пользователю передавать через одноразовый flash в сессии, а не через query string.
- Не добавлять новые зависимости без необходимости; готовность к фреймворку отсутствует — проект намеренно остаётся лёгким.

### Тесты и качество

- Composer используется **только для разработки и CI**: `vendor/` не загружается на хостинг, приложение от него не зависит (собственный автозагрузчик в `src/Bootstrap.php`). Новые runtime-зависимости не добавлять.
- Инструменты: PHPUnit 10 (`phpunit.xml`), PHPStan уровень 6 (`phpstan.neon`), CI — `.github/workflows/ci.yml`.
- Тесты размещаются в `tests/Unit`, `tests/Integration`, `tests/Security` в пространстве имён `Tests\`. Интеграционные тесты работают с отдельной БД `file_collection_test` и очищают данные (`Tests\Support\Database::reset()`); при недоступной БД они помечаются пропущенными, а не падают.
- Новую функциональность и исправления (особенно безопасность) сопровождать тестами; тесты не должны зависеть от порядка выполнения и внешней сети.

### Проверки перед коммитом

- `php -l` для всех изменённых PHP-файлов (без ошибок).
- `docker compose --profile test run --rm tests` — все тесты зелёные; при изменениях в `src/`/`bin/` — `docker compose exec app php vendor/bin/phpstan analyse` без ошибок.
- Ручной или автоматический прогон затронутых сценариев из `refactoring_plan.md` (раздел 10).
- В коммит не попадает содержимое `uploads/` и `logs/` (в Git хранятся только служебные `.gitkeep` и `.htaccess`), а также `vendor/`, `.env`, `.phpunit.cache/`, локальные конфиги.
- Коммиты — небольшие, по одной задаче из плана, с указанием ID проблемы в сообщении (например, `Fix F-01: use prepare() in getAllStudents()`).

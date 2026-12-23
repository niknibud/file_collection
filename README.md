# File Collection — Система сбора файлов учеников

PHP-приложение для загрузки и хранения файлов учениками с управлением через админ-панель учителя.

> Подробное руководство разработчика (архитектура, БД, безопасность, импорт, тесты, рецепты
> типовых задач и диагностика) — в [`docs/README.md`](docs/README.md).

## Возможности

- **Два типа пользователей**: учитель (админ) и ученик
- **Классы**: ученики привязаны к классам (7А, 9Б и т.д.)
- **Учитель** создаёт учеников, видит файлы всех учеников; списки учеников и файлов — с поиском и постраничной выдачей
- **Импорт учеников**: загрузка CSV/XLSX с колонками «Логин», «ФИО», «Пароль», предпросмотр распознанных строк и подтверждение импорта; валидные строки добавляются в класс одной транзакцией, отклонённые показываются в отчёте с причиной
- **Ученик** загружает файлы (в том числе несколько сразу, с прогресс-баром) и видит только свои; повторная загрузка того же файла (по SHA-256) отклоняется
- **Слоистая архитектура**: front controller `index.php`, контейнер зависимостей, репозитории, сервисы и шаблоны `templates/`
- **Логирование**: единый лог `logs/app.log` (ошибки БД, входы, загрузки/удаления, отказы в правах) с ротацией и откатом в `error_log()`
- **Скачивание больших файлов**: поддержка `Range` (докачка, перемотка видео/PDF) и условных запросов (`ETag`/`Last-Modified`, ответ `304`)
- **Работает и на виртуальном хостинге**: достаточно скопировать файлы по FTP (Docker нужен только для разработки)
- **Покрыт тестами**: unit-, интеграционные и security-тесты (покрытие ≥80%), PHPStan (уровень 6), мутационное тестирование (Infection) и CI на GitHub Actions

## Быстрый старт через Docker

### Запуск

```bash
cp .env.example .env      # задайте уникальные пароли в .env
docker compose up --build -d
```

### Доступ

| Сервис | URL | Порт |
|--------|-----|------|
| Приложение | http://localhost:8080 | 8080 |
| phpMyAdmin (только для разработки) | http://localhost:8081 | 8081, профиль `dev` |

phpMyAdmin запускается только по явному запросу: `docker compose --profile dev up -d`.

### Создание первого администратора

Дефолтного пароля в репозитории нет. Возможны два способа:

1. **CLI** (Docker, локальная разработка):

   ```bash
   docker compose exec app php bin/create-admin.php
   ```

   Скрипт запросит логин и пароль (минимум 8 символов) либо возьмёт их из `ADMIN_USERNAME` / `ADMIN_PASSWORD` в `.env`. При первом входе система обязательно потребует сменить временный пароль на странице профиля.

2. **Веб-установка** (хостинг без SSH/CLI): задайте случайный `SETUP_TOKEN` в конфиге и откройте `/install.php`. После создания администратора страница установки становится недоступной (403). Если `SETUP_TOKEN` пуст, установка отключена (404).

### Миграции и целостность файлов

- Миграции применяются автоматически при первом обращении к БД (и при старте контейнера `app` через `bin/migrate.php`): `sql/001_initial.sql`, затем невыполненные `sql/migrations/*.sql`. Версии и контрольные суммы хранятся в таблице `schema_migrations`, повторный запуск идемпотентен.
- Проверка расхождений между БД и диском: `docker compose exec app php bin/storage-audit.php`, исправление: `docker compose exec app php bin/storage-audit.php --fix`.

## Управление

```bash
docker compose down                    # Остановить (данные сохраняются)
docker compose down -v                 # Остановить + удалить БД и загруженные файлы
docker compose up --build -d           # Пересобрать
docker compose --profile dev up -d     # Поднять также phpMyAdmin
docker compose logs -f app             # Логи
docker compose exec app bash           # Shell в контейнере
```

> Файлы пользователей хранятся в именованном volume `uploads_data`, а не в каталоге хоста `uploads/`, поэтому контейнеру всегда доступна запись.

## Тесты и статический анализ

Инструменты качества (`phpunit`, `phpstan`) — **только для разработки**. Они лежат в `require-dev` и не загружаются на хостинг: приложение не зависит от `vendor/` (у него собственный автозагрузчик в `src/Bootstrap.php`).

```bash
# Все тесты (unit + integration + security) в отдельном сервисе с тестовой БД
docker compose --profile test run --rm tests

# Отдельные наборы
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite unit
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite integration
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite security

# Статический анализ и синтаксис
docker compose exec app php vendor/bin/phpstan analyse
docker compose exec app sh -c "find . -path ./vendor -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l"

# Покрытие кода (pcov) с проверкой порога 80% (библиотеку собирает Dockerfile)
docker compose --profile test run --rm tests composer coverage

# Мутационное тестирование (Infection): покрытие + прогон выживших мутаций
docker compose --profile test run --rm tests composer mutation
```

- **`tests/Unit`** — валидация (логин, пароль, ФИО, класс, санитизация имени файла, проверка MIME и сигнатур изображений), форматирование, логгер, контейнер, `Request`, `Csrf`, `View`, `FileStorage`, пагинатор и разбор целевого URL.
- **`tests/Integration`** — проверки на отдельной БД `file_collection_test` (создаётся автоматически при наличии `DB_ROOT_PASSWORD`, иначе тесты помечаются пропущенными): схема и миграции, вход и блокировка, CRUD классов/учеников, права на скачивание/удаление, удаление ученика вместе с файлами, пагинация и поиск по ученикам и файлам, дедупликация загрузок.
- **`tests/Security`** — регрессии на уязвимости: обход проверок загрузки (`.php.jpg`, SVG, подмена содержимого), обход каталогов и CRLF в имени; реальные HTTP-запросы через `php -S` и `ext-curl` (заголовки безопасности и CSP, отклонение POST без CSRF, ротация session id, GET-удаление, чужой файл, `Content-Disposition`, закрытый `admin.php`, отключённый `install.php`, мультизагрузка, дубликаты, JSON-ответ для XHR).
- **Покрытие** (`bin/coverage-check.php`) — порог 80% по операторам (`composer coverage`); входные точки и HTTP-обвязка (`src/Controller`, `src/Bootstrap.php`, `src/Http/Response.php`) исключены из знаменателя, так как проверяются сквозными HTTP-тестами в отдельном процессе.
- **Мутации** (`infection.json5`) — Infection поверх `src/` (кроме точек входа), запускается по покрытию; пороги `minMsi`/`minCoveredMsi` зафиксированы в конфиге.
- **CI** (`.github/workflows/ci.yml`): `php -l`, `phpstan analyse` (уровень 6), `phpunit` с сервисом MySQL, проверка покрытия (pcov, ≥80%), мутационное тестирование (Infection) и сборка Docker-образа со smoke-проверкой запретов.

Переменные для тестов: `DB_NAME` (по умолчанию `file_collection_test`), `DB_ROOT_USER` / `DB_ROOT_PASSWORD` — для создания тестовой БД и выдачи прав. Тесты используют отдельные `uploads/` и `logs/` во временном каталоге.

## Структура проекта

```
file_collection/
├── index.php               # Front controller (роутинг по $_SERVER['FC_ROUTE'] / ?route=)
├── login.php, admin.php, dashboard.php, profile.php,
│   download.php, delete.php, logout.php, install.php   # тонкие обёртки URL → index.php
├── config/
│   ├── config.php          # Чтение ENV / config.local.php (BD, файлы, лимиты)
│   ├── config.local.php.example  # Пример секретов для хостинга (копируется в config.local.php)
│   └── container.php       # Сборка зависимостей (DI)
├── src/
│   ├── Bootstrap.php       # Автозагрузка, часовой пояс, заголовки безопасности, сессия, ошибки
│   ├── Container.php       # Минимальный DI-контейнер
│   ├── View.php            # Рендер шаблонов + экранирование
│   ├── Log.php             # Простой логгер (logs/app.log, откат в error_log)
│   ├── Http/               # Request, Response, Csrf, Flash
│   ├── Database/           # Connection (ленивое PDO, time_zone), Migrator
│   ├── Repository/         # UserRepository, ClassRepository, UploadRepository
│   ├── Service/            # AuthService, StudentService, ClassService, FileService, StudentImportService
│   ├── Import/             # чтение и разбор CSV/XLSX для импорта учеников (ImportSession, CsvReader, XlsxReader)
│   ├── Storage/            # FileStorage (пути внутри uploads/)
│   ├── Validation/         # Validator (логин, пароль, ФИО, загрузка файлов)
│   ├── Util/               # Format (размер, дата), Paginator, Url (безопасный редирект)
│   └── Controller/         # Home, Auth, Dashboard, Admin, File, Install
├── templates/
│   ├── layout.php, home.php, login.php, dashboard.php, profile.php, install.php, admin.php
│   ├── admin/              # students.php, students_import.php, classes.php, files.php
│   └── partials/alerts.php # Уведомления
├── assets/                 # app.css, app.js (подтверждения без inline-скриптов, CSP)
├── bin/
│   ├── migrate.php         # Применение миграций из CLI
│   ├── create-admin.php    # Создание первого администратора
│   ├── storage-audit.php   # Сверка БД и файлов на диске
│   └── coverage-check.php  # Проверка порога покрытия по отчёту Clover
├── sql/
│   ├── 001_initial.sql     # Единая начальная схема БД
│   └── migrations/         # Версионированные миграции
├── docker/apache.conf      # Конфиг Apache (запрет доступа к служебным каталогам)
├── .htaccess               # Запреты для виртуального хостинга (config/, src/, logs/, uploads/ и др.)
│   config/.htaccess и др.  # Дублирующие запреты внутри служебных каталогов (страховка без mod_rewrite)
├── .user.ini               # Лимиты PHP и часовой пояс для хостинга (PHP-FPM)
├── .gitattributes          # Состав релизной сборки для хостинга (git archive, export-ignore)
├── tests/                  # Тесты (только для разработки): bootstrap, Support, Unit, Integration, Security
├── composer.json           # Зависимости только для разработки (phpunit, phpstan, infection), PSR-4 автозагрузка
├── phpunit.xml, phpstan.neon, infection.json5  # Тесты, статанализ и мутации
├── .github/workflows/ci.yml   # CI: линт, PHPStan, тесты, покрытие, мутации, сборка Docker
├── uploads/                # Файлы пользователей (в Docker — volume uploads_data; .htaccess/.gitkeep в Git)
├── logs/                   # Логи приложения (app.log; закрыт от веба)
├── Dockerfile, docker-compose.yml
├── DEPLOY.md               # Развёртывание на виртуальном хостинге (FTP/SSH, без Docker)
├── docs/                   # Подробное руководство разработчика (docs/README.md)
├── AGENTS.md, analysis.md, refactoring_plan.md
└── README.md
```

## Логирование и диагностика

- Все значимые события пишутся в `logs/app.log` в формате `[дата] [уровень] событие {json-контекст}`: ошибки подключения/миграций БД, входы и неудачные входы, блокировки, смена пароля, создание/удаление учеников и классов, загрузки (успешные и отклонённые), скачивания/удаления, отказы в правах.
- Файл ротируется по достижении 5 МБ (`app.log.1`). Каталог `logs/` закрыт от веба (`.htaccess` и `docker/apache.conf`) и исключён из Git.
- Если каталог недоступен на запись, логгер автоматически пишет в `error_log()` (в Docker — stderr контейнера, видно в `docker compose logs -f app`).
- Путь можно переопределить переменной `LOG_DIR`, часовой пояс — `APP_TIMEZONE` (по умолчанию `Europe/Moscow`).

## Требования хостинга

- PHP **8.2+** с расширениями `pdo_mysql`, `mbstring`, `fileinfo`; для импорта XLSX также нужны `dom` и `zlib` (обычно включены в сборки PHP).
- MySQL **8.0+** (или совместимый) и права на создание таблиц.
- Каталоги `uploads/` и `logs/` должны быть доступны PHP на запись.
- Опционально: OPcache (обычно включён в панели хостинга).

Для разработки и тестов дополнительно нужны Composer и расширение `curl` (для HTTP-тестов безопасности); на хостинг `vendor/` не загружается.

Быстрая проверка после загрузки: откройте `/index.php` (должно быть 200), затем `/config/config.php`, `/src/View.php`, `/sql/001_initial.sql`, `/.env`, `/logs/app.log`, `/tests/bootstrap.php` (все — 403).

## Развёртывание на виртуальном хостинге (TimeWeb, без Docker)

Полная инструкция с командами, проверками и разбором проблем — в [`DEPLOY.md`](DEPLOY.md). Кратко:

1. Залить рабочую часть проекта в корень сайта (`public_html`) — без `tests/`, `vendor/`, `composer.*`, `build/`, `.env`. Готовый список исключённых путей описан в `.gitattributes`, поэтому чистую сборку даёт `git archive HEAD`.
2. Создать **пустую** БД MySQL 8 и пользователя (схему создаст приложение), затем создать `config/config.local.php` с `DB_*`, случайным `SETUP_TOKEN`, `APP_TIMEZONE` и `SESSION_COOKIE_SECURE=1` для HTTPS. Файл исключён из Git, права — `600`.
3. Создать каталоги `uploads/` и `logs/` и дать PHP права на запись — либо вынести их за пределы `public_html` через `UPLOAD_DIR`/`LOG_DIR` (рекомендуется).
4. Проверить, что `.user.ini` читается PHP-FPM (лимиты загрузки 100 МБ, часовой пояс); если хостинг использует mod_php — задать те же параметры в панели управления.
5. Открыть `/index.php`: схема БД создастся автоматически при первом запросе (таблица `schema_migrations`).
6. Создать учителя на `/install.php` (нужен `SETUP_TOKEN`), после чего очистить `SETUP_TOKEN`, чтобы страница установки стала недоступна.
7. Проверить запреты: `/config/config.php`, `/src/View.php`, `/sql/001_initial.sql`, `/.env`, `/logs/app.log`, `/uploads/` должны отдавать 403. Загруженные файлы отдаются только через `download.php`.

## Схема БД

```
classes (id, name, teacher_name)
  ↑
users (id, username, password_hash, full_name, class_id, role, must_change_password)
  ↑
uploads (id, user_id, original_name, stored_name, file_path, file_size, mime_type)
  ↑
login_attempts, schema_migrations
```

## Лицензия

MIT

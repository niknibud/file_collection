# 06. Тесты, статический анализ и CI

## 1. Инструменты и философия

- **PHPUnit 10.5** (`phpunit.xml`) — unit, integration и security-тесты.
- **PHPStan 1.11**, уровень 6 (`phpstan.neon`) — анализирует `src/` и `bin/`, bootstrap-файл
  `config/config.php`; `treatPhpDocTypesAsCertain: false`; динамические константы
  `SETUP_TOKEN`, `SESSION_COOKIE_SECURE` не считаются литералами.
- **pcov** — драйвер покрытия (установлен в Docker-образе, включён в CI). Инструментируется
  только `src/` (`pcov.directory=/var/www/html/src`).
- **Infection 0.29** (`infection.json5`) — мутационное тестирование по `src/`, исключены
  `Controller`, `Bootstrap.php`, `Http/Response.php`; пороги `minMsi = 70`,
  `minCoveredMsi = 85`; запускается по покрытию (`composer mutation`).
- **CI** (`.github/workflows/ci.yml`) — `php -l`, PHPStan, PHPUnit с MySQL, покрытие (≥80%),
  мутации и сборка Docker-образа со smoke-тестом запретов (403 на служебные пути, 200 на `/`).

Все инструменты — только для разработки. Runtime-код не требует `vendor/`; автозагрузка
приложения — `App\Bootstrap::registerAutoloader()`.

## 2. Запуск тестов

```bash
# Все тесты
docker compose --profile test run --rm tests

# Наборы
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite unit
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite integration
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite security

# Один файл/тест
docker compose --profile test run --rm tests php vendor/bin/phpunit tests/Integration/AuthServiceTest.php
docker compose --profile test run --rm tests php vendor/bin/phpunit --filter testLoginSuccessFillsSession

# Покрытие и мутации
docker compose --profile test run --rm tests composer coverage
docker compose --profile test run --rm tests composer mutation
```

В тестовом сервисе команда по умолчанию делает `composer install` и запускает `phpunit`.
Если контейнер уже установил зависимости и вы хотите сэкономить время, можно выполнить
`docker compose --profile test run --rm tests php vendor/bin/phpunit ...` напрямую.

Актуальный прогон на момент написания: **245 тестов, 892 проверки**, покрытие около
**86%** (порог 80%), мутации по `src/Import` — около 94% covered MSI (порог 85%).

## 3. Изоляция тестов

`tests/bootstrap.php`:

- перемещает `uploads/` и `logs/` во временный каталог
  `<sys_get_temp_dir()>/file_collection_tests/uploads|logs`, чтобы тесты не касались рабочих
  файлов;
- задаёт `APP_TIMEZONE=Europe/Moscow`, `DB_NAME=file_collection_test` (переопределяется
  `TEST_DB_NAME`), `UPLOAD_DIR`, `LOG_DIR` через `putenv`/`$_ENV`/`$_SERVER` **до** загрузки
  `config/config.php`;
- подключает `config/config.php`, `src/Bootstrap.php` и регистрирует автозагрузчик;
- запускает сессию без cookie (`session.use_cookies=0`, `cache_limiter=''`), чтобы
  CSRF/аутентификация работали в CLI.

`tests/Support/Database.php`:

- при наличии `DB_ROOT_USER` (по умолчанию `root`) и `DB_ROOT_PASSWORD` создаёт тестовую БД
  `DB_NAME` и выдаёт права приложению (`DB_USER`/`DB_PASS`);
- использует `Connection::getPdo()`, поэтому схема и миграции применяются автоматически;
- `reset()` очищает таблицы `uploads`, `login_attempts`, `users`, `classes` (с
  `FOREIGN_KEY_CHECKS=0`), `schema_migrations` не трогает;
- если MySQL недоступна, `available()` возвращает `false`, а `AppTestCase::requireDatabase()`
  помечает тест пропущенным (`markTestSkipped`) с причиной — тесты не падают.

`tests/AppTestCase.php`:

- `requireDatabase()` — проверка доступности БД + очистка данных перед тестом;
- `container()` — ленивый контейнер из `config/container.php` (static на процесс);
- `tearDown()` — гарантирует активную сессию после `logout()` (которая её уничтожает) и
  очищает `$_SESSION`.

Для тестов через реальный HTTP (`tests/Security/HttpSecurityTest.php`) в `setUpBeforeClass`
запускается встроенный сервер `php -S 127.0.0.1:<свободный порт> -t BASE_DIR`, а запросы
идут через `Tests\Support\HttpClient` (ext-curl, cookie-jar, поддержка multipart).
`Tests\Support\HttpResponse` даёт доступ к статусу/заголовкам/телу; `XlsxBuilder` и
`ZipBuilder` собирают минимальные XLSX/ZIP для тестов импорта.

## 4. Что и где тестируется

### `tests/Unit` (без БД и сети)

- `ContainerTest` — регистрация/разрешение зависимостей, shared/не-shared, циклы, ошибки.
- `CsrfTest` — генерация токена, проверка пустого/отсутствующего/неверного токена,
  регенерация.
- `CsvReaderTest` — кодировки (UTF-8/BOM/UTF-16/Windows-1251), разделители, кавычки, пустые
  строки, лимит строк, бинарные данные.
- `XlsxReaderTest`, `ZipReaderTest` — разбор XLSX (shared/inline/числа/пропущенные ячейки,
  несколько листов, rels, ошибки структуры), ZIP-защиты (методы сжатия, CRC, лимиты,
  шифрование, zip-бомбы, path traversal в именах).
- `StudentImportParserTest` — заголовки/синонимы, валидация строк, дубликаты в файле,
  лимит строк, ошибки структуры.
- `ImportSessionTest` — сохранение/получение/очистка предпросмотра, TTL, чужой user_id,
  одноразовый отчёт.
- `ValidatorTest` — логин, пароль, ФИО, класс, учитель, санитизация имени, MIME/сигнатуры
  загрузок, файл импорта.
- `FileServiceNormalizeTest` — нормализация одиночных/множественных `$_FILES`.
- `FileStorageTest` — `resolve()` (границы `UPLOAD_DIR`, `../`), сохранение/удаление,
  `deleteUserDir`, `allFiles`.
- `FormatTest`, `PaginatorTest`, `RequestTest`, `UrlTest` — утилиты, маршрут, IP/HTTPS,
  безопасный redirect.
- `LogTest` — формат строки, ротация, fallback, контекст запроса/CLI.
- `ViewTest` — экранирование `$e`, рендер шаблона/partial, ошибки отсутствия шаблона.

### `tests/Integration` (отдельная БД `file_collection_test`)

- `SchemaTest` — наличие таблиц, запись `001_initial` в `schema_migrations`, часовой пояс
  `APP_TIMEZONE` (сравнение `NOW()`/`CURRENT_TIMESTAMP` и времени PHP).
- `AuthServiceTest` — вход/ошибка/блокировка после 5 попыток/сброс попыток, инвалидация
  сессии при смене пароля, принудительная смена пароля (минимум 8), логика редиректов,
  выход, вход ученика.
- `ClassServiceTest` — создание с преподавателем/без, пустое имя, дубликат, подсчёт учеников
  одним запросом, удаление.
- `StudentServiceTest` — создание без класса/с классом, сбор всех ошибок, несуществующий
  класс, неположительный `class_id`, дубликат логина, сброс пароля (и игнорирование админа,
  неизвестного пользователя), удаление ученика вместе с файлами (и отказ для админа).
- `FileServiceTest` — отклонение невалидного файла, права на скачивание/удаление
  (владелец/другой ученик/админ), отсутствие файла на диске, статистика и фильтрация.
- `PaginationTest` — пагинация и поиск учеников (логин/ФИО/класс) и файлов.
- `StudentImportServiceTest` — предпросмотр (валидные/невалидные строки, пароли скрыты),
  файл только с ошибками, несуществующий класс/битый файл, превышение лимита строк,
  импорт и отчёт, логин появился после предпросмотра, удалённый класс/повреждённый
  предпросмотр, строка без `password_hash`, откат всей пачки при ошибке БД.

### `tests/Security`

- `UploadSecurityTest` — опасные загрузки (`.php.jpg`, SVG, подмена содержимого, исполняемые
  файлы), path traversal и управляющие символы/кавычки в имени, запрещённые расширения.
- `HttpSecurityTest` — сквозные HTTP-проверки через `php -S`: заголовки безопасности/CSP,
  POST без CSRF (403), регенерация session id при входе, GET не удаляет файл, ученик не
  скачивает чужой файл, безопасные заголовки скачивания, отклонение PHP под видом JPG,
  закрытая админка, отключённый `install.php` без токена, CSRF на загрузке, полный цикл
  админ/ученик через HTTP, `intended_url` после входа, условный запрос (`304`), мультизагрузка,
  дубликаты, JSON для XHR, импорт CSV через веб (предпросмотр/подтверждение/отчёт) и
  отклонение импорта без CSRF/валидного `import_token`.

## 5. Как писать тесты

- Наследуйте `Tests\AppTestCase` (или `PHPUnit\Framework\TestCase`, если БД не нужна).
- Тесты, которым нужна БД, начинайте с `$this->requireDatabase();` — это гарантирует
  очистку данных и пропуск при недоступной MySQL.
- Для сервисов получайте зависимости из `$this->container()`; не создавайте собственные
  PDO/контейнеры, чтобы использовать тестовые конфиги.
- Тестовые данные создавайте через репозитории/сервисы (`UserRepository::insertStudent()`,
  `ClassRepository::create()`, `FileStorage`/`FileService`), а не SQL-вставками, если это
  возможно.
- Unit-тесты должны быть быстрыми и не зависеть от MySQL, сети и порядка выполнения.
  Интеграционные тесты не должны зависеть от данных, оставшихся от других тестов —
  `requireDatabase()` очищает таблицы перед каждым тестом.
- Для HTTP-тестов используйте `HttpClient` (cookie-jar, `csrfToken()`, `sessionId()`),
  реальный сервер запускается один раз на класс. Не забудьте про `--do-not-cache-result` или
  каталог кэша в `/tmp` в контейнере, если `.phpunit.cache` недоступен на запись.
- Явно проверяйте и успех, и отказ; для безопасности — негативные сценарии (пустой токен,
  чужая роль, чужой файл, неверный диапазон и т.п.).
- Новый код в `src/` должен быть покрыт тестами: CI проверяет общее покрытие ≥ 80% и
  мутации (MSI ≥ 70, covered MSI ≥ 85).

## 6. Покрытие и мутации

- `composer coverage` запускает `phpunit --coverage-clover build/clover.xml` с включённым
  pcov, затем `bin/coverage-check.php build/clover.xml 80`: читает
  `/coverage/project/metrics` (`statements`, `coveredstatements`) и возвращает код 1 при
  покрытии ниже порога.
- В `phpunit.xml` из покрытия исключены входные точки/HTTP-обвязка (`src/Controller`,
  `Bootstrap.php`, `Http/Response.php`) — они проверяются сквозными HTTP-тестами в
  отдельном процессе, которые pcov не инструментирует.
- `composer mutation` запускает Infection по `src/` (кроме исключённых), использует
  `build/infection-tmp` и пишет отчёты в `build/infection*.log|json`. Полный прогон может
  занимать несколько минут (в CI — отдельная job); при нехватке времени локально можно
  фильтровать по каталогу/файлу (см. документацию Infection: `--filter=src/Import`).
  Порог `minMsi`/`minCoveredMsi` — в `infection.json5`.

## 7. CI (`.github/workflows/ci.yml`)

Триггеры: `push` в `main` и все `pull_request`. Permissions: только чтение содержимого.

| Job | Что делает |
|-----|------------|
| `lint` | PHP 8.2, `find ... -name '*.php' | xargs php -l` (без `vendor/`) |
| `static-analysis` | `composer install`, `vendor/bin/phpstan analyse --memory-limit=512M` |
| `tests` | MySQL 8.0 сервис, `composer install`, ожидание MySQL, `composer test`; env: `DB_*`, `DB_ROOT_*`, `APP_TIMEZONE`, пустой `SETUP_TOKEN` |
| `coverage` | как `tests`, PHP с `coverage: pcov`, `composer coverage`, сохранение `build/clover.xml` как артефакта |
| `mutation` | как `coverage`, `composer mutation`, сохранение `build/infection.log` |
| `docker` | `docker build`, запуск контейнера без БД, smoke-проверка: `/` = 200, служебные пути (`/config/config.php`, `/src/View.php`, `/logs/app.log`, `/tests/bootstrap.php`, `/.user.ini`, `/uploads/`) = 403 |

Локально перед push в ветку повторите хотя бы `composer lint`, `phpunit` и `phpstan` в
Docker-контейнере; CI повторит остальное.

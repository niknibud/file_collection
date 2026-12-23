# 08. Справочник и глоссарий

## 1. Карта файлов и ответственности

### Корень

| Файл | Назначение |
|------|------------|
| `index.php` | front controller: конфиг, контейнер, `Bootstrap::init()`, роутинг по `FC_ROUTE`/`?route=`/`PATH_INFO`/имени скрипта |
| `login.php`, `logout.php`, `profile.php`, `admin.php`, `dashboard.php`, `download.php`, `delete.php`, `install.php` | тонкие обёртки: выставляют `$_SERVER['FC_ROUTE']` и подключают `index.php` |
| `.htaccess` | защита служебных каталогов и файлов на виртуальном хостинге |
| `.user.ini` | настройки PHP для хостинга (PHP-FPM) |
| `.gitattributes` | состав релизной сборки `git archive` (`export-ignore`) |
| `Dockerfile`, `docker-compose.yml` | dev-окружение: app, mysql, phpMyAdmin (profile dev), tests (profile test) |
| `composer.json`, `phpunit.xml`, `phpstan.neon`, `infection.json5` | инструменты разработки и качества |
| `README.md`, `DEPLOY.md`, `AGENTS.md`, `analysis.md`, `refactoring_plan.md` | описание, деплой, правила, история аудита/рефакторинга |
| `docs/` | это руководство разработчика |

### `config/`

| Файл | Назначение |
|------|------------|
| `config.php` | чтение `config.local.php` → ENV → дефолты, объявление всех констант (`DB_*`, лимиты, MIME, пути) |
| `container.php` | ручная сборка DI-контейнера: инфраструктура, репозитории, сервисы, импорт |
| `config.local.php.example` | пример локальных секретов для хостинга (копируется в `config.local.php`, не коммитится) |
| `.htaccess` | запрет веб-доступа к `config/` |

### `src/`

| Файл/каталог | Ответственность |
|--------------|-----------------|
| `Bootstrap.php` | автозагрузчик `App\`, часовой пояс, заголовки безопасности/CSP, `display_errors=Off`, глобальный обработчик исключений, параметры сессии |
| `Container.php` | минимальный DI-контейнер: `set`, `get` (shared/фабрики, защита от циклов), `has` |
| `View.php` | `e()` (экранирование), `render()` (шаблон + `layout.php`), `partial()` (`partials/*.php`) |
| `Log.php` | логгер `logs/app.log`, ротация 5 МБ, fallback в `error_log()`, контекст запроса/CLI, `exception()` |
| `Http/Request.php` | обёртка над superglobals: `get/post/input/file/intParam`, `route()`, `ip()`, `isHttps()`, `method/isPost` |
| `Http/Response.php` | `redirect()` (never), `render()`, `json()` (never), `errorPage()` (never), `download()` (ETag/304, Range 206/416, безопасный `Content-Disposition`) |
| `Http/Csrf.php` | токен в сессии (64 hex), `verify()` через `hash_equals` (пустой/отсутствующий отклоняется), `regenerate()` |
| `Http/Flash.php` | одноразовые уведомления `message`/`error` в сессии |
| `Database/Connection.php` | ленивое PDO (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES=false`), авто-миграции при первом `getPdo()`, `SET time_zone` под `APP_TIMEZONE`, 503 для веба / исключение для CLI |
| `Database/Migrator.php` | применение `001_initial.sql` + `sql/migrations/*.sql` с `GET_LOCK`, проверкой checksum и записью в `schema_migrations` |
| `Repository/UserRepository.php` | пользователи: поиск, список учеников с поиском/пагинацией, `existingUsernames`, вставка ученика/админа, смена пароля, удаление ученика, `hasAdmin`, `login_attempts` (блокировка/учёт/очистка) |
| `Repository/ClassRepository.php` | классы: `getAll`, `getAllWithStudentCount`, `getById`, `create`, `delete` |
| `Repository/UploadRepository.php` | файлы: `findForUser` (права), `getForUser`/`countForUser` (роль/ученик/поиск), `getStats`, `insert`, `existsByChecksum`, `deleteById`, `getFilePathsByUser`, `getAllFilePaths`, `deleteOrphanById` |
| `Service/AuthService.php` | вход/выход, блокировка перебора, выравнивание времени (dummy bcrypt), отпечаток сессии и инвалидация, смена/принудительная смена пароля, `currentUser()`, `passwordChangeTarget()`, `mustRedirectToPasswordChange()` |
| `Service/ClassService.php` | создание/удаление класса с валидацией и логом |
| `Service/StudentService.php` | создание ученика, сброс пароля, удаление ученика вместе с файлами |
| `Service/FileService.php` | загрузка (валидация, SHA-256 дубликаты, компенсация при ошибке БД), мультизагрузка, нормализация `$_FILES`, скачивание с проверкой прав/пути, удаление |
| `Service/StudentImportService.php` | предпросмотр импорта (валидация, хеширование паролей, проверка существующих логинов), импорт одной транзакцией, отчёт |
| `Import/StudentImportParser.php` | заголовки и синонимы, разбор CSV/XLSX в строки, валидация строк, дубликаты в файле |
| `Import/CsvReader.php` | чтение CSV: UTF-8/BOM/UTF-16/Windows-1251, автоопределение `;`, `,`, tab, пропуск пустых строк, лимит строк |
| `Import/XlsxReader.php` | чтение первого листа XLSX через `DOMDocument`: shared/inline-строки, числа, rels, пропущенные ячейки; требует `dom` |
| `Import/ZipReader.php` | read-only ZIP на `zlib`: методы 0/8, CRC32, лимиты записей/размеров, без ZIP64/шифрования |
| `Import/ImportException.php` | исключение с безопасным для пользователя текстом |
| `Import/ImportSession.php` | предпросмотр (token, user_id, TTL) и одноразовый отчёт в сессии |
| `Storage/FileStorage.php` | пути внутри `UPLOAD_DIR` (`realpath`-проверка), сохранение `<user_id>/<random>.<ext>`, удаление, `deleteUserDir`, `allFiles` |
| `Validation/Validator.php` | статические проверки: `username`, `password`, `fullName`, `className`, `teacherName`, `sanitizeOriginalName`, `uploadedFile`, `importFile` |
| `Util/Format.php` | `fileSize()` (человекочитаемый размер), `dateTime()` (`d.m.Y H:i` / `—`) |
| `Util/Paginator.php` | `page`, `pages`, `offset`, `perPage`, `total`, `hasPrev/hasNext/window()` |
| `Util/Url.php` | `safeRedirectTarget()` — только внутренние пути (защита от open redirect) |
| `Controller/AbstractController.php` | общие зависимости контроллера, `render()` с дефолтными переменными, `requireLogin()`, `requireAdmin()`, `requireCsrf()`, запоминание `intended_url` |
| `Controller/HomeController.php` | главная страница |
| `Controller/AuthController.php` | вход, выход, профиль/смена пароля |
| `Controller/DashboardController.php` | кабинет ученика: загрузка (обычная/XHR), список, статистика |
| `Controller/AdminController.php` | админка: вкладки, все POST-действия, импорт |
| `Controller/FileController.php` | скачивание и удаление файлов |
| `Controller/InstallController.php` | веб-установка первого админа по `SETUP_TOKEN` |

### `templates/`, `assets/`, `bin/`, `sql/`, `tests/`

| Путь | Содержимое |
|------|------------|
| `templates/layout.php` | общий HTML-каркас, навигация по роли/флагу смены пароля, Bootstrap CDN, `assets/app.js` |
| `templates/home.php`, `login.php`, `profile.php`, `install.php`, `dashboard.php`, `admin.php` | страницы |
| `templates/admin/students.php` | создание ученика, список с поиском/пагинацией, модалки сброса пароля, подключение `students_import.php` |
| `templates/admin/students_import.php` | форма импорта, предпросмотр с токеном, отчёт |
| `templates/admin/classes.php` | создание/список/удаление классов |
| `templates/admin/files.php` | файлы выбранного ученика, поиск/пагинация/действия |
| `templates/partials/alerts.php` | вывод `message`/`error`/`errors` |
| `templates/partials/pagination.php` | постраничная навигация |
| `assets/app.css` | минимальные стили (layout, футер) |
| `assets/app.js` | `data-confirm` (подтверждение), `data-upload` (XHR-загрузка с прогрессом и JSON) |
| `bin/migrate.php` | применение миграций из CLI (используется в Docker `CMD`) |
| `bin/create-admin.php` | создание первого админа (интерактивно или из ENV) |
| `bin/storage-audit.php` | сверка `uploads` с диском, `--fix` для исправления |
| `bin/coverage-check.php` | проверка порога покрытия по Clover XML |
| `sql/001_initial.sql` | начальная схема всех таблиц |
| `sql/migrations/002_indexes.sql` | удаление избыточных индексов, составной индекс `uploads(user_id, created_at DESC)` |
| `sql/migrations/003_uploads_checksum.sql` | колонка `uploads.checksum` и индекс |
| `tests/` | `bootstrap.php`, `AppTestCase.php`, `Support/`, `Unit/`, `Integration/`, `Security/` (см. [06-testing.md](06-testing.md)) |

## 2. Маршруты и действия

### HTTP-маршруты

| Маршрут (`FC_ROUTE`) | URL-обёртка | Контроллер | Доступ |
|----------------------|-------------|------------|--------|
| `index` | `index.php`, `/` | `HomeController::handle()` | все |
| `login` | `login.php` | `AuthController::login()` | анонимные (вошедших редиректит) |
| `logout` | `logout.php` | `AuthController::logout()` | все |
| `profile` | `profile.php` | `AuthController::profile()` | вход |
| `admin` | `admin.php` | `AdminController::handle()` | только `admin` |
| `dashboard` | `dashboard.php` | `DashboardController::handle()` | только `student` (админ → `admin.php`) |
| `download` | `download.php?id=N` | `FileController::download()` | вход + владелец/админ |
| `delete` | `delete.php` (POST) | `FileController::delete()` | вход + владелец/админ, POST+CSRF |
| `install` | `install.php` | `InstallController::handle()` | `SETUP_TOKEN` задан и админа нет |

### Параметры GET

| Страница | Параметры |
|----------|-----------|
| `admin.php` | `tab=students|classes|files`, `q` (поиск), `page` (пагинация), `student_id` (для `tab=files`) |
| `dashboard.php` | `q`, `page` |
| `download.php` | `id` |
| `index.php` | `route=<маршрут>` (альтернатива обёрткам) |

### POST-действия

| Где | `action` (или назначение) | Поля | Сервис |
|-----|---------------------------|------|--------|
| `login.php` | вход | `csrf_token`, `username`, `password` | `AuthService::login()` |
| `profile.php` | смена пароля | `csrf_token`, `new_password`, `confirm_password` | `AuthService::changePassword()` |
| `dashboard.php` | загрузка файлов | `csrf_token`, `files[]` (или `file`) | `FileService::uploadMany()` |
| `delete.php` | удаление файла | `csrf_token`, `id`, `student_id` (для админа) | `FileService::delete()` |
| `admin.php` | `create_class` | `csrf_token`, `class_name`, `teacher_name` | `ClassService::create()` |
| `admin.php` | `delete_class` | `csrf_token`, `id` | `ClassService::delete()` |
| `admin.php` | `create_student` | `csrf_token`, `username`, `password`, `full_name`, `class_id` | `StudentService::create()` |
| `admin.php` | `reset_password` | `csrf_token`, `student_id`, `new_password` | `StudentService::resetPassword()` |
| `admin.php` | `delete_student` | `csrf_token`, `id` | `StudentService::delete()` |
| `admin.php` | `import_preview` | `csrf_token`, `import_class_id`, `import_file` (multipart) | `StudentImportService::preview()` + `ImportSession` |
| `admin.php` | `import_confirm` | `csrf_token`, `import_token` | `StudentImportService::import()` + `ImportSession` |
| `admin.php` | `import_cancel` | `csrf_token` | `ImportSession::clearPreview()` |
| `install.php` | создание админа | `csrf_token`, `setup_token`, `username`, `full_name`, `password`, `confirm_password` | `UserRepository::insertAdmin()` |

## 3. Ключи сессии

| Ключ | Кто пишет | Назначение |
|------|-----------|------------|
| `csrf_token` | `Csrf::token()`, `regenerate()` | 64 hex-символа для защиты форм |
| `user_id`, `username`, `full_name`, `class_id`, `role`, `must_change_password` | `AuthService::syncSessionUser()` | кэш данных пользователя; решения о доступе всё равно принимаются по `currentUser()` из БД |
| `auth_fingerprint` | `AuthService` | SHA-256 от `password_hash|role|class_id|full_name|must_change_password`; несовпадение → logout |
| `intended_url` | `AbstractController::rememberIntendedUrl()` | внутренний URL для возврата после входа (только GET, проверяется `Url::safeRedirectTarget()`) |
| `flash` | `Flash::set()` | одноразовые `message`/`error` |
| `student_import_preview` | `ImportSession::savePreview()` | `{token, user_id, created_at, data}` — предпросмотр импорта, TTL 900 с |
| `student_import_report` | `ImportSession::saveReport()` | одноразовый отчёт импорта после редиректа |

## 4. События логов

| Событие | Уровень | Где | Пример контекста |
|---------|---------|-----|------------------|
| `db.connect_failed` | error | `Connection` | `host`, `db`, `message` |
| `db.migrate_failed` | error | `Connection` | класс/сообщение/файл/строка (через `exception`) |
| `db.migration_applied` | info | `Migrator` | `version` |
| `auth.login` | info | `AuthService` | `user_id`, `role` |
| `auth.login_failed` | warning | `AuthService` | `username` (до 50), `ip`, `exists` |
| `auth.locked` | warning | `AuthService` | `username`, `ip` |
| `auth.logout` | info | `AuthService` | `user_id` |
| `auth.password_changed` | info | `AuthService` | `user_id`, `forced` |
| `access.redirect_to_login` | info | `AbstractController` | `uri` |
| `access.denied` | warning | `AbstractController` | `required`, `user_id`, `role`, `uri` |
| `csrf.rejected` | warning | `AbstractController` | `uri`, `user_id` |
| `class.created` | info | `ClassService` | `name` |
| `class.deleted` | info | `ClassService` | `class_id` |
| `student.created` | info | `StudentService` | `student_id`, `username`, `class_id` |
| `student.deleted` | info | `StudentService` | `student_id`, `files` |
| `student.delete_failed` | error | `StudentService` | через `exception` |
| `student.password_reset` | warning | `StudentService` | `student_id` |
| `upload.stored` | info | `FileService` | `user_id`, `file_id`, `name`, `size` |
| `upload.rejected` | warning | `FileService` | `user_id`, `name`, `errors` |
| `upload.duplicate` | info | `FileService` | `user_id`, `name` |
| `upload.db_failed` | error | `FileService` | через `exception` |
| `file.deleted` | info | `FileService` | `file_id`, `user_id`, `actor_id`, `role` |
| `file.download_denied` | warning | `FileController` | `file_id`, `user_id`, `role` |
| `file.delete_denied` | warning | `FileController` | `file_id`, `user_id`, `role` |
| `file.unlink_failed` | error | `FileStorage` | `path`, `hint` |
| `file.read_failed`, `file.seek_failed` | error | `Response` | `path`, `offset` |
| `students.import_rejected` | warning | `StudentImportService` | `class_id`, `file`/`errors`, `reason` |
| `students.imported` | info | `StudentImportService` | `class_id`, `imported`, `skipped` |
| `students.import_failed` | error | `StudentImportService` | через `exception` |
| `install.admin_created` | info | `InstallController` | `username` |
| `storage_audit.unlink_failed` | error | `bin/storage-audit.php` | `path` |
| `uncaught` | error | `Bootstrap` (обработчик исключений) | через `exception` |

> В веб-запросе ко всем событиям добавляются `ip`, `method`, `uri`, `user`; в CLI — `cli: true`.
> Пароли, хэши паролей, CSRF/import-токены и содержимое файлов в лог не пишутся.

## 5. Константы и лимиты (шпаргалка)

| Что | Значение | Где менять |
|-----|----------|------------|
| Максимум файла ученика | 100 МБ (`MAX_FILE_SIZE`) | `config/config.php`, `upload_max_filesize`/`post_max_size` в `Dockerfile`/`.user.ini` |
| Размер страницы | 20 (`PAGE_SIZE`) | `config/config.php` |
| Файл импорта | 2 МБ (`IMPORT_MAX_FILE_SIZE`) | `config/config.php` |
| Строк импорта | 1000 (`IMPORT_MAX_ROWS`) | `config/config.php` |
| TTL предпросмотра импорта | 900 с (`IMPORT_PREVIEW_TTL`) | `config/config.php` |
| Записей в XLSX-ZIP | 2000 | `src/Import/ZipReader.php` (`MAX_ENTRIES`) |
| Размер одной записи ZIP | 10 МБ | `ZipReader::MAX_ENTRY_SIZE` |
| Суммарный размер ZIP | 30 МБ | `src/Import/ZipReader.php` (`MAX_TOTAL_SIZE`) |
| Попыток входа до блокировки | 5 | `UserRepository::recordFailedLogin()` (см. код) |
| Длительность блокировки | 15 минут | `UserRepository` |
| Минимальный пароль | 6 (обычный), 8 (временный/установка) | `Validator`/сервисы |
| Время жизни сессии | 3600 с | `SESSION_LIFETIME` |
| Ротация лога | 5 МБ | `Log::MAX_LOG_SIZE` |
| HTTP-заголовки безопасности | CSP, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy` | `src/Bootstrap.php` |

## 6. Глоссарий

- **Front controller** — единая точка входа `index.php`, через которую проходят все URL;
  тонкие обёртки в корне лишь задают маршрут.
- **Тонкая обёртка** — корневой `*.php` из 7 строк, сохраняющий исторический URL.
- **PRG (Post/Redirect/Get)** — после успешного POST выполняется редирект, чтобы обновление
  страницы не повторяло действие.
- **DI-контейнер** — `App\Container`: хранит фабрики и общие экземпляры сервисов;
  конфигурация — `config/container.php`.
- **Сервис** — класс бизнес-логики в `src/Service/`, координирует репозитории/хранилище.
- **Репозиторий** — класс доступа к БД в `src/Repository/`, только prepared statements.
- **Хранилище (`FileStorage`)** — работа с физическими файлами в `UPLOAD_DIR`.
- **Flash** — одноразовое сообщение в сессии, читается при следующем рендере и удаляется.
- **CSRF-токен** — случайные 32 байта (64 hex) в сессии; проверяется через `hash_equals`
  для всех мутирующих POST.
- **`auth_fingerprint`** — хэш ключевых полей пользователя; позволяет инвалидировать сессии
  при смене пароля/роли/класса/ФИО.
- **Предпросмотр импорта** — сохранённый в сессии результат разбора CSV/XLSX с ошибками
  строк и bcrypt-хэшами паролей, действителен 15 минут и подтверждается по `import_token`.
- **`Range`/`ETag`** — HTTP-механизмы докачки/кэширования при скачивании файлов.
- **`Opcache`** — кэш байт-кода PHP (включён в Docker и рекомендуется на хостинге).
- **`pcov`** — драйвер покрытия PHP для PHPUnit; **Infection** — мутационное тестирование.
- **`export-ignore`** — атрибут Git в `.gitattributes`, исключающий путь из `git archive`.

## 7. FAQ для нового разработчика

**Почему нет `vendor/` в рабочем приложении?**
Приложение использует собственный автозагрузчик (`Bootstrap::registerAutoloader()`), а
Composer-пакеты (PHPUnit, PHPStan, Infection) нужны только разработке и CI. На хостинг
`vendor/` не загружается.

**Где добавлять SQL?**
В `Repository/` (prepared statements). Для изменения схемы — новая миграция в
`sql/migrations/`; не редактируйте уже применённые файлы.

**Почему после смены пароля ученика его залогиненная сессия вылетает?**
`AuthService::currentUser()` сверяет `auth_fingerprint`, включающий `password_hash`. Это
сделано намеренно для инвалидации старых сессий.

**Почему нельзя использовать `onclick` в шаблоне?**
CSP `script-src 'self' https://cdn.jsdelivr.net` без `'unsafe-inline'` заблокирует
inline-обработчики. Используйте `data-confirm`/`data-upload` и `assets/app.js`.

**Почему импорт XLSX работает без `ext-zip`?**
Потому что `ZipReader` разбирает ZIP самостоятельно на `zlib` (`gzinflate`), чтобы работать
на хостингах без расширения `zip`. При этом нужны `dom` и `zlib`.

**Как узнать, почему пользователь не скачал файл?**
Ищите в `logs/app.log` события `file.download_denied`, `file.read_failed`,
`file.seek_failed`; проверьте запись в `uploads` и наличие файла через
`bin/storage-audit.php`.

**Куда смотреть при 403/404/500/503?**
См. таблицу диагностики в [07-operations.md](07-operations.md#4-диагностика-проблем) и
`logs/app.log` / `docker compose logs app`.

**Как безопасно выложить обновление?**
См. раздел «Обновление версии на хостинге» в [07-operations.md](07-operations.md#обновление-версии-на-хостинге)
и [`DEPLOY.md`](../DEPLOY.md).

# 01. Архитектура приложения

## 1. Назначение и роли

Приложение обслуживает два типа пользователей:

| Роль | Возможности |
|------|-------------|
| `admin` (учитель) | Вход в админ-панель; создание/удаление классов; создание учеников, сброс их паролей, удаление учеников; просмотр/поиск учеников и их файлов; скачивание/удаление любых файлов; импорт учеников в класс из CSV/XLSX; смена своего пароля |
| `student` (ученик) | Вход в личный кабинет; загрузка одного или нескольких файлов; просмотр/поиск/скачивание/удаление только своих файлов; смена своего пароля |

Роль хранится в БД (`users.role`), а не задаётся ссылкой или формой. При каждом запросе
актуальные данные пользователя перечитываются из БД (см. [03-security.md](03-security.md)).

## 2. Технологический стек и ограничения

- **PHP 8.2**, процедурно-объектный код без фреймворка: `declare(strict_types=1)`, классы,
  PSR-4-подобная автозагрузка `App\` → `src/`.
- **MySQL 8.0** через PDO (`pdo_mysql`), кодировка `utf8mb4`, collation
  `utf8mb4_unicode_ci`.
- **Apache** в Docker (`docker/apache.conf`) или Apache на виртуальном хостинге
  (`.htaccess`, `.user.ini`).
- **Bootstrap 5.3.3** подключается с CDN jsDelivr; своих сборщиков JS/CSS нет.
  `assets/app.js` и `assets/app.css` — статические файлы, подключаются из `layout.php`.
- **Composer только для разработки**: PHPUnit, PHPStan, Infection. Runtime-зависимостей от
  `vendor/` нет, на хостинг он не загружается.
- **Расширения PHP**: обязательны `pdo_mysql`, `mbstring`, `fileinfo`, `json`;
  для импорта XLSX также `dom` и `zlib` (собственный `ZipReader` не требует `ext-zip`).
  Для HTTP security-тестов при разработке нужен `curl`.
- **Совместимость URL**: исторические адреса `login.php`, `admin.php?tab=...`,
  `download.php?id=...` и т.д. должны продолжать работать — на них могут быть закладки и
  ссылки. Новые страницы добавляются по той же схеме (тонкая обёртка + front controller).

## 3. Карта каталогов

```text
file_collection/
├── index.php                 # front controller: конфиг → контейнер → Bootstrap → роутер
├── login.php, logout.php, profile.php, admin.php, dashboard.php,
│   download.php, delete.php, install.php   # тонкие обёртки URL → index.php (FC_ROUTE)
├── config/
│   ├── config.php            # чтение ENV / config.local.php, все константы
│   ├── container.php         # ручная сборка зависимостей (DI)
│   ├── config.local.php.example  # пример секретов для хостинга
│   └── .htaccess             # запрет веб-доступа к каталогу
├── src/
│   ├── Bootstrap.php         # автозагрузка, заголовки, сессия, обработчик исключений
│   ├── Container.php         # минимальный DI-контейнер
│   ├── View.php              # рендер шаблонов + экранирование ($e)
│   ├── Log.php               # логгер logs/app.log с ротацией и fallback в error_log
│   ├── Http/                 # Request, Response, Csrf, Flash
│   ├── Database/             # Connection (ленивое PDO), Migrator
│   ├── Repository/           # SQL-запросы: UserRepository, ClassRepository, UploadRepository
│   ├── Service/              # бизнес-логика: Auth, Student, Class, File, StudentImport
│   ├── Import/               # чтение и разбор CSV/XLSX, сессия предпросмотра импорта
│   ├── Storage/              # FileStorage: физические файлы внутри UPLOAD_DIR
│   ├── Validation/           # Validator: правила ввода и загружаемых файлов
│   ├── Util/                 # Format, Paginator, Url
│   └── Controller/           # контроллеры страниц и действий
├── templates/                # PHP-шаблоны (layout, страницы, admin/, partials/)
├── assets/                   # app.css, app.js (без inline-скриптов из-за CSP)
├── bin/                      # CLI: migrate, create-admin, storage-audit, coverage-check
├── sql/
│   ├── 001_initial.sql       # начальная схема (единый источник для Docker initdb)
│   └── migrations/           # версионированные миграции 002_..., 003_..., ...
├── tests/                    # PHPUnit: Unit, Integration, Security, Support
├── docker/                   # docker/apache.conf
├── uploads/                  # файлы пользователей (содержимое не в Git)
├── logs/                     # логи приложения (не в Git, закрыты от веба)
├── Dockerfile, docker-compose.yml
├── README.md, DEPLOY.md, AGENTS.md, analysis.md, refactoring_plan.md
└── docs/                     # это руководство
```

Подробная карта «файл → ответственность» — в [08-reference.md](08-reference.md).

## 4. Слои и направление зависимостей

```text
Браузер
  │ HTTP
  ▼
Тонкая обёртка (*.php) ──► index.php (front controller)
                                  │
                                  ├─► Controller (AbstractController)
                                  │        │  проверка входа/роли/CSRF
                                  │        ▼
                                  │      Service  ──► Validator (статическая валидация)
                                  │        │
                                  │        ├──► Repository ──► Database\Connection ──► MySQL
                                  │        ├──► Storage\FileStorage ──► uploads/
                                  │        ├──► Import\* / ImportSession
                                  │        └──► Log
                                  │        │
                                  │        ▼
                                  └─► View ──► templates/*.php + layout.php ──► HTML/JSON/файл
```

Правила разделения ответственности:

- **Controller** (`src/Controller/`) — принимает HTTP-запрос, проверяет доступ и CSRF,
  вызывает сервисы/репозитории для чтения данных, передаёт данные в шаблон, делает редирект.
  Не содержит SQL и сложной бизнес-логики.
- **Service** (`src/Service/`) — бизнес-операции: валидация, хеширование паролей, транзакции,
  вызовы нескольких репозиториев/хранилища, логирование. Возвращает массивы вида
  `['success' => bool, 'errors' => list<string>, ...]` для ожидаемых ошибок; неожиданные
  исключения пробрасывает.
- **Repository** (`src/Repository/`) — только доступ к БД: prepared statements, маппинг строк в
  массивы. Никакого HTML и бизнес-правил.
- **Validation** (`src/Validation/Validator.php`) — статические проверки пользовательского
  ввода и файлов. Возвращает `null` (успех) или строку/список ошибок на русском.
- **Storage** (`src/Storage/FileStorage.php`) — работа с физическими файлами внутри
  `UPLOAD_DIR`: сохранение, безопасное разрешение пути, удаление, обход файлов.
- **Import** (`src/Import/`) — чтение CSV/XLSX и хранение предпросмотра/отчёта импорта в
  сессии администратора.
- **Http** (`src/Http/`) — обёртки над superglobals (`Request`), формирование ответов
  (`Response`), CSRF (`Csrf`), flash-уведомления (`Flash`).
- **View** (`src/View.php`) + `templates/` — только отображение и экранирование. SQL и
  вычисление бизнес-правил в шаблонах запрещены.
- **Util** (`src/Util/`) — небольшие чистые утилиты без состояния БД/HTTP.

> В существующем коде есть несколько «исторических» исключений (например, часть контроллеров
> напрямую вызывает репозитории для чтения списков, а `InstallController` вставляет админа
> через репозиторий). Для нового кода следуйте правилам выше: изменения данных и
> многошаговые операции — через сервис.

## 5. Жизненный цикл HTTP-запроса

Рассмотрим запрос `POST /admin.php?tab=students` с формой создания ученика:

1. **Обёртка** `admin.php` выставляет `$_SERVER['FC_ROUTE'] = 'admin'` и подключает
   `index.php`. Все обёртки в корне устроены одинаково (7 строк).
2. `index.php` подключает `config/config.php` (читает `config/config.local.php` → ENV →
   значения по умолчанию, объявляет константы) и `config/container.php` (регистрирует
   сервисы и возвращает `Container`).
3. `Bootstrap::init()`:
   - регистрирует автозагрузчик `App\` → `src/`;
   - устанавливает часовой пояс `APP_TIMEZONE`;
   - для веб-запросов выставляет безопасные заголовки (`CSP`, `X-Frame-Options` и др.),
     выключает `display_errors`, включает `log_errors`;
   - регистрирует глобальный обработчик исключений (пишет в лог, отдаёт общую 500-страницу);
   - запускает сессию с `HttpOnly`, `SameSite=Lax`, `Secure` при HTTPS, `use_strict_mode=1`.
4. `$route = (new Request())->route()`: берёт `FC_ROUTE`, иначе `?route=`, иначе `PATH_INFO`,
   иначе имя скрипта без `.php`.
5. `AuthService::mustRedirectToPasswordChange($route)`: если у вошедшего пользователя
   `must_change_password = 1`, он принудительно перенаправляется на `profile.php` (кроме
   маршрутов `profile`, `logout`, `login`, `install`).
6. `switch ($route)` в `index.php` создаёт нужный контроллер и вызывает его метод.
7. `AdminController::handle()`:
   - `requireAdmin()` → `requireLogin()` → `AuthService::currentUser()`:
     - читает пользователя из БД по `$_SESSION['user_id']`,
     - сверяет `auth_fingerprint` (хэш от пароля, роли, класса, ФИО и флага смены пароля);
       при несовпадении сессия сбрасывается;
     - обновляет данные в сессии, убирает `password_hash`, приводит тип флага к bool;
   - для POST вызывает `handleAction()`: сначала `requireCsrf()`, затем `switch ($action)`.
8. Действие `create_student` вызывает `StudentService::create()`, который валидирует поля,
   проверяет существование класса, хеширует пароль и через `UserRepository::insertStudent()`
   выполняет `INSERT`. При успехе — `flash` + редирект (редирект делает `exit`), при
   ошибке — возвращает список ошибок.
9. Для GET контроллер загружает данные активной вкладки (список учеников, классы, предпросмотр
   импорта и т.п.) и вызывает `render('admin', $data)`.
10. `AbstractController::render()` добавляет общие переменные (`csrfToken`, `user`,
    `flash`, `pageTitle`, ...) и через `View::render()` рендерит `templates/admin.php`,
    затем оборачивает в `templates/layout.php`. В шаблоне всё пользовательское выводится
    через `$e(...)`.
11. `Response::redirect()`/`Response::json()`/`Response::download()` завершают запрос через
    `exit`. Исключения попадают в обработчик из `Bootstrap::init()`.

### Где что ловится

- Ошибки подключения к БД и миграций: `Connection::getPdo()` пишет в лог и для веба отдаёт
  аккуратную страницу **503**, для CLI пробрасывает исключение.
- `PDOException` с кодом `23000` (нарушение UNIQUE) в сервисах ожидаемо обрабатывается как
  «пользователь/класс уже существует».
- `ImportException` — ожидаемая ошибка разбора файла импорта; её текст безопасно показать
  пользователю.
- Все прочие `Throwable` — в глобальный обработчик: запись в лог и общая 500-страница.

## 6. Роутинг и URL

Маршрут определяется в `Request::route()` в таком порядке:

1. `$_SERVER['FC_ROUTE']` (выставляется обёртками в корне);
2. GET-параметр `?route=...` (очищается до `[a-z0-9_-]`);
3. `PATH_INFO` (например, `/index.php/admin`);
4. имя текущего скрипта без `.php` (`index.php` → `index`).

Обратите внимание: последний пункт означает, что прямой запрос к `index.php` даёт маршрут
`index` (главная страница), а не 404.

| URL | Маршрут | Контроллер и метод | Доступ |
|-----|---------|--------------------|--------|
| `index.php`, `/` | `index` | `HomeController::handle()` | все |
| `login.php` | `login` | `AuthController::login()` | все (вошедших редиректит) |
| `logout.php` | `logout` | `AuthController::logout()` | вошедшие (иначе просто чистит сессию) |
| `profile.php` | `profile` | `AuthController::profile()` | требуется вход |
| `admin.php` | `admin` | `AdminController::handle()` | только `admin` |
| `dashboard.php` | `dashboard` | `DashboardController::handle()` | только `student` (админа редиректит в `admin.php`) |
| `download.php` | `download` | `FileController::download()` | требуется вход; ученик — только свой файл |
| `delete.php` | `delete` | `FileController::delete()` | требуется вход; только POST + CSRF |
| `install.php` | `install` | `InstallController::handle()` | только при заданном `SETUP_TOKEN` и отсутствии админа |

Параметры страницы передаются в query string (`admin.php?tab=classes`, `?q=...`, `?page=...`,
`download.php?id=...`). Мутирующие операции — только `POST` (формы отправляют
`action=...` и `csrf_token`), после успеха выполняется редирект (PRG — Post/Redirect/Get),
чтобы обновление страницы не повторяло операцию.

### Как добавить новый маршрут

См. пошаговый рецепт в [05-development.md](05-development.md#рецепт-1-новая-страницамаршрут).
Кратко: контроллер → ветка `switch` в `index.php` → тонкая обёртка `newpage.php` (если нужен
отдельный URL) → шаблон → проверка прав → тесты. Не добавляйте маршрут без явной проверки
`requireLogin()`/`requireAdmin()` (кроме намеренно публичных страниц вроде главной/входа/install).

## 7. DI-контейнер

`src/Container.php` — минимальный контейнер с ручными фабриками, без рефлексии:

- `set(string $id, callable $factory, bool $shared = true)` — регистрирует фабрику;
- `get(string $id)` — создаёт объект (или возвращает сохранённый для `shared`), передаёт
  фабрике сам контейнер; обнаруживает циклические зависимости;
- `has(string $id)` — проверяет наличие регистрации.

Все зависимости перечислены в `config/container.php`. Там зарегистрированы:

- инфраструктура: `Connection`, `FileStorage`, `Request`, `Response`, `Csrf`, `Flash`,
  `View`;
- репозитории: `UserRepository`, `ClassRepository`, `UploadRepository`;
- сервисы: `AuthService`, `ClassService`, `StudentService`, `FileService`,
  `StudentImportService`;
- импорт: `ImportSession`, `StudentImportParser`.

Контроллеры не регистрируются в контейнере: `index.php` создаёт их сам и передаёт
`$container` в `AbstractController::__construct()`, который достаёт из контейнера общие
зависимости (`Request`, `Response`, `View`, `AuthService`, `Flash`, `Csrf`).

### Как зарегистрировать новый сервис

```php
// config/container.php
use App\Service\ReportService;

$container->set(ReportService::class, static fn (Container $c): ReportService =>
    new ReportService(
        $c->get(Connection::class),
        $c->get(UserRepository::class),
    ));
```

В контроллере/сервисе получайте зависимость через `$this->container->get(ReportService::class)`
(или через конструктор другого сервиса). Если класс не зарегистрирован, `get()` бросит
`RuntimeException("Сервис не зарегистрирован в контейнере: ...")`.

> Не создавайте новые глобальные переменные и не используйте `global $pdo`: `Connection`
> ленивый и общий в пределах запроса, PDO создаётся только при первом обращении.

## 8. Ключевые компоненты

### Http

- `Request` — чтение `GET`/`POST`/`$_FILES`, `intParam($key, 'get'|'post')`, определение
  маршрута, `ip()` (только `REMOTE_ADDR`, обрезанный до 45 символов), `isHttps()` (учитывает
  `HTTPS`, порт 443 и `X-Forwarded-Proto: https`).
- `Response` — `redirect()` (`never`, `exit`), `status()`, `render()`, `json()` (`never`),
  `errorPage()` (`never`, экранирует текст), `download()` (Range, ETag/304, безопасный
  `Content-Disposition`).
- `Csrf` — токен в `$_SESSION['csrf_token']`, `verify()` через `hash_equals` (пустой токен
  или отсутствие токена в сессии отклоняются), `regenerate()`.
- `Flash` — `set($type, $message)` и одноразовый `take()` (`message`/`error`), хранится в
  `$_SESSION['flash']`.

### База данных

- `Database\Connection` — ленивое PDO-подключение (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`,
  `EMULATE_PREPARES = false`), применение миграций при первом `getPdo()`, установка
  `time_zone` под `APP_TIMEZONE`, обработка ошибок подключения (503/исключение).
- `Database\Migrator` — применение `sql/001_initial.sql` и `sql/migrations/*.sql` с
  блокировкой `GET_LOCK`, проверкой контрольных сумм и таблицей `schema_migrations`.

Подробнее — в [02-database.md](02-database.md).

### View и шаблоны

- `View::e($value)` — экранирование: `htmlspecialchars((string)($value ?? ''),
  ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`. В шаблонах доступна переменная-функция `$e`.
- `View::render($template, $data)` — рендерит `templates/<template>.php`, складывает
  результат в `$content` и оборачивает в `templates/layout.php`.
- `View::partial($name, $data)` — рендерит `templates/partials/<name>.php`; вызывается как
  `$this->partial('alerts', [...])` внутри шаблона.
- `AbstractController::render()` добавляет значения по умолчанию: `csrfToken`, `flash`
  (вызывает `Flash::take()`), `user` (из `AuthService::currentUser()`), `isAuthenticated`,
  `mustChangePassword`, `currentPage`, `pageTitle`, `message`, `errors`. Переданные
  контроллером значения имеют приоритет (через `array_merge` поверх дефолтов).

### Логирование

`App\Log` — статический логгер: `Log::info|warning|error($event, $context)`,
`Log::exception($e, $event)`. В веб-запросе автоматически добавляет `ip`, `method`, `uri`,
`user`; в CLI — `cli: true`. Формат строки:
`[2026-12-23 12:00:00] [info] auth.login {"user_id":1,"role":"admin",...}`.
Ротация при размере > 5 МБ (`app.log.1`), fallback в `error_log()`, если каталог недоступен.
Подробнее — в [07-operations.md](07-operations.md).

### Утилиты

- `Format::fileSize()` — человекочитаемый размер (`1.5 МБ`);
- `Format::dateTime()` — `d.m.Y H:i` или `—`;
- `Paginator` — вычисляет `page`, `pages`, `offset`, `hasPrev()`, `hasNext()`, `window()`;
  используется с `PAGE_SIZE = 20`;
- `Url::safeRedirectTarget()` — разрешает только внутренние пути, начинающиеся с одного `/`,
  без `//`, `\`, управляющих символов (защита от open redirect).

## 9. Обработка ошибок и пользовательские сообщения

- **Ожидаемые ошибки валидации** возвращаются сервисами в `errors` (список строк) и
  показываются в шаблоне через `partials/alerts.php`; введённые значения формы сохраняются в
  `$old` (`AdminController::oldInput()`).
- **Успешные операции** после редиректа показывают flash-сообщение
  (`Flash::set('message', ...)`), ошибки уровня операции — `Flash::set('error', ...)`.
- **Ошибки импорта на уровне файла** приходят как `ImportException` и показываются списком
  под формой; ошибки отдельных строк попадают в предпросмотр/отчёт.
- **Неожиданные ошибки** логируются (с классом, сообщением, файлом и строкой) и не
  раскрывают детали пользователю. На хостинге `display_errors=Off`; в Docker —
  `error_log=/dev/stderr`, смотрите `docker compose logs -f app`.

## 10. Что важно не нарушать при развитии

- Не переносите SQL в контроллеры/шаблоны и не добавляйте `global $pdo`.
- Не добавляйте runtime-зависимости из Composer и не требуйте `vendor/` в рабочем коде.
- Не ломайте существующие URL и параметры (`?tab=`, `?page=`, `?q=`, `download.php?id=`).
- Не выводите пользовательские данные без `$e()` и не добавляйте inline-скрипты/обработчики
  (`onclick=...`) — CSP запрещает inline-script; поведение добавляйте в `assets/app.js` через
  `data-*`-атрибуты.
- Все новые POST-действия должны проверять CSRF и права; все новые файловые операции —
  проверять содержимое и путь.
- Не редактируйте применённые миграции и не храните секреты в Git.
- После изменения поведения обновляйте соответствующий документ в `docs/` и тесты.

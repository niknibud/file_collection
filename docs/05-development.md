# 05. Разработка: среда, соглашения и рецепты

## 1. Требования

- **PHP 8.2+** с расширениями `pdo_mysql`, `mbstring`, `fileinfo`, `json`; для импорта
  XLSX — `dom` и `zlib`; для HTTP security-тестов локально/в CI — `curl`.
- **MySQL 8.0+**.
- **Docker + Docker Compose** — основной способ локального запуска (образ PHP 8.2 Apache
  уже содержит всё нужное, Composer, pcov и настройки PHP).
- **Composer** — только для разработки и тестов (PHPUnit, PHPStan, Infection). Runtime от
  `vendor/` не зависит.

Проверить версию PHP и расширения в контейнере:

```bash
docker compose exec app php -v
docker compose exec app php -m
```

## 2. Локальный запуск (Docker)

```bash
cp .env.example .env
# задайте уникальные DB_ROOT_PASSWORD, DB_NAME, DB_USER, DB_PASS
docker compose up --build -d
```

- Приложение: <http://localhost:8080>
- phpMyAdmin (только по запросу): `docker compose --profile dev up -d` → <http://localhost:8081>
- Логи приложения: `docker compose exec app tail -f logs/app.log` или `docker compose logs -f app`.
- Остановка: `docker compose down` (данные в volumes сохраняются) или `docker compose down -v`
  (удаляет БД и загруженные файлы).

Создание первого администратора:

```bash
docker compose exec app php bin/create-admin.php
# или передать ENV: docker compose exec -e ADMIN_USERNAME=teacher -e ADMIN_PASSWORD=... app php bin/create-admin.php
```

Миграции применяются автоматически при старте контейнера (`bin/migrate.php` в `CMD`) и при
первом подключении к БД.

> **Важно о файлах:** каталог `uploads/` в Docker примонтирован именованным volume
> `uploads_data`, поэтому файлы, загруженные через веб, не появляются в каталоге `uploads/`
> на хосте. Это нормально. Рабочие данные БД `file_collection` не засоряйте тестами — они
> используют отдельную `file_collection_test`.

## 3. Конфигурация

`config/config.php` подключается первым и объявляет константы. Приоритет источников:

1. `config/config.local.php` (если файл есть и возвращает массив; не коммитится);
2. переменные окружения / `$_ENV` / `$_SERVER` / `getenv()`;
3. значения по умолчанию из `config/config.php`.

Пустая строка из `config.local.php` или ENV игнорируется — применяется следующий источник.
Функция `env(string $key, $default = null)` доступна в `config.php` (но не является частью
приложения — в `src/` используйте константы).

| Константа | По умолчанию | Назначение |
|-----------|--------------|------------|
| `BASE_DIR` | корень проекта | абсолютный путь к приложению |
| `DB_HOST` | `mysql` | хост MySQL |
| `DB_NAME` | `file_collection` | имя БД |
| `DB_USER` | `fileuser` | пользователь БД |
| `DB_PASS` | `filepass` | пароль БД (в реальном окружении только из `.env`/`config.local.php`) |
| `DB_CHARSET` | `utf8mb4` | кодировка подключения |
| `SESSION_LIFETIME` | `3600` | время жизни сессии/cookie, сек |
| `SESSION_COOKIE_SECURE` | `false` | принудительно `Secure` для cookie сессии (1/true/yes) |
| `SETUP_TOKEN` | `''` | токен веб-установки; пусто — `install.php` отключён |
| `APP_TIMEZONE` | `Europe/Moscow` | часовой пояс PHP и сессии MySQL |
| `LOG_DIR` | `BASE_DIR/logs` | каталог `app.log` |
| `PAGE_SIZE` | `20` | размер страницы списков |
| `UPLOAD_DIR` | `BASE_DIR/uploads/` | каталог загруженных файлов |
| `MAX_FILE_SIZE` | `100 МБ` | максимум на один загружаемый файл |
| `IMPORT_MAX_FILE_SIZE` | `2 МБ` | максимум файла импорта |
| `IMPORT_MAX_ROWS` | `1000` | максимум строк данных импорта |
| `IMPORT_PREVIEW_TTL` | `900` | TTL предпросмотра импорта, сек |
| `ALLOWED_EXTENSIONS` | список из 22 типов | разрешённые расширения файлов |
| `ALLOWED_MIME_TYPES` | карта расширение → MIME | допустимые MIME по `finfo` |
| `BOOTSTRAP_CSS`, `BOOTSTRAP_JS` | CDN jsDelivr 5.3.3 | подключаемые ресурсы Bootstrap |

Что менять при добавлении нового типа файлов: расширение в `ALLOWED_EXTENSIONS`, MIME в
`ALLOWED_MIME_TYPES` (проверить реальный `finfo`-тип образца!), при необходимости — тесты
в `tests/Unit/ValidatorTest.php` и `tests/Security/UploadSecurityTest.php`. Помните про
лимиты PHP: `upload_max_filesize` и `post_max_size` (Dockerfile `app.ini` и `.user.ini` на
хостинге) должны быть не меньше `MAX_FILE_SIZE` плюс запас.

### Переменные окружения Docker

`docker-compose.yml` прокидывает в `app`: `DB_HOST=mysql`, `DB_NAME`, `DB_USER`, `DB_PASS`,
`SESSION_COOKIE_SECURE`, `ADMIN_USERNAME`, `ADMIN_PASSWORD`, `ADMIN_FULL_NAME`,
`SETUP_TOKEN`. В `.env` также задаются `DB_ROOT_PASSWORD` и `APP_TIMEZONE` (последний
читается `app` только если добавить его в `environment`, в compose сейчас не прокинут —
для Docker используется `date.timezone=Europe/Moscow` из `app.ini`). В тестовом сервисе
`tests` дополнительно задаются `DB_ROOT_USER=root`, `DB_ROOT_PASSWORD`,
`DB_NAME=file_collection_test`.

## 4. Команды разработчика

Все команды выполняются из корня проекта.

```bash
# Запуск/остановка
docker compose up --build -d
docker compose down
docker compose logs -f app
docker compose exec app bash

# Синтаксис
docker compose exec app composer lint
# или вручную:
docker compose exec app sh -c "find . -path ./vendor -prune -o -path ./.git -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l"

# Статический анализ (PHPStan уровень 6, src/ и bin/)
docker compose exec app php vendor/bin/phpstan analyse
# или docker compose exec app composer phpstan

# Все тесты (в отдельном сервисе с тестовой БД; при первом запуске сделает composer install)
docker compose --profile test run --rm tests

# Наборы тестов
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite unit
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite integration
docker compose --profile test run --rm tests php vendor/bin/phpunit --testsuite security

# Конкретный тест/файл
docker compose --profile test run --rm tests php vendor/bin/phpunit tests/Unit/ValidatorTest.php
docker compose --profile test run --rm tests php vendor/bin/phpunit --filter testUploadRejectsInvalidFile

# Покрытие (порог 80%)
docker compose --profile test run --rm tests composer coverage

# Мутации (Infection)
docker compose --profile test run --rm tests composer mutation
```

Особенности окружения:

- В контейнере `tests` рабочая директория `/var/www/html`, код примонтирован с хоста, поэтому
  `vendor/` и `build/` могут быть недоступны на запись из контейнера (владелец файлов на
  хосте — ваш пользователь). Если падает запись кэша/отчётов в `build/`, запускайте команды
  с путями в `/tmp`:

  ```bash
  docker compose --profile test run --rm tests php vendor/bin/phpunit --do-not-cache-result
  docker compose --profile test run --rm tests php vendor/bin/phpunit --cache-directory=/tmp/phpunit-cache
  ```

- Для интеграционных тестов нужны `DB_ROOT_PASSWORD` (создание тестовой БД и выдача прав).
  В compose он уже передаётся из `.env`; если запускаете PHPUnit вручную в контейнере `app`,
  передайте `-e DB_ROOT_PASSWORD=... -e SETUP_TOKEN= file_collection_app php vendor/bin/phpunit`.
  Без доступной MySQL интеграционные тесты будут пропущены (`Skipped`), а не упадут.
- После изменения миграций/кода контейнер `app` перезапускать не обязательно (том с
  исходниками), но после изменения `Dockerfile`/`docker-compose.yml` — `docker compose up
  --build -d`.
- На хосте PHP может отсутствовать; все проверки делайте в контейнере. Если PHP на хосте
  есть, `composer`-скрипты работают и вне Docker (но БД/расширения должны быть настроены).

## 5. Соглашения кода

Обязательные правила — в [`AGENTS.md`](../AGENTS.md). Кратко:

- `declare(strict_types=1);` в каждом PHP-файле; типы параметров и возвратов указываются
  явно; для строк — `mb_strlen`, `mb_substr`, `mb_strtolower(..., 'UTF-8')`.
- Идентификаторы — английские, сообщения пользователю и комментарии — русские.
- Слои: `Controller` (HTTP, доступ, CSRF, рендер) → `Service` (бизнес-операции) →
  `Repository` (SQL) / `Storage` (ФС) / `Validation` (статические проверки). SQL не в
  контроллерах и шаблонах, `global $pdo` не использовать.
- Контроллеры наследуют `AbstractController`, получают зависимости через `$this->container->get(...)`
  и не регистрируются в контейнере. Новые сервисы/репозитории регистрируются в
  `config/container.php`.
- Ожидаемые ошибки сервисов возвращаются как `['success' => false, 'errors' => [...]]`
  (или `null`/`false` для поиска/удаления), неожиданные — пробрасываются в глобальный
  обработчик.
- Пользовательские уведомления — только через `Flash` (`$this->flash->set('message'|'error', ...)`),
  не через query string.
- Весь вывод в шаблонах — через `$e(...)`. Не используйте `<?= $var ?>` без экранирования.
  HTML не собирается в контроллерах.
- События пишутся через `App\Log::info|warning|error|exception($event, $context)`;
  напрямую `error_log()` в новом коде не использовать. В контекст не кладите пароли,
  токены, содержимое файлов.
- Формы: мутирующие операции — `POST` + `<input type="hidden" name="csrf_token"
  value="<?= $e($csrfToken) ?>">`; контроллер вызывает `$this->requireCsrf()` до любых
  изменений. После успеха — `$this->response->redirect(...)` (PRG).
- Новые JS-обработчики — только в `assets/app.js`, привязка через `data-*`-атрибуты
  (`data-confirm`, `data-upload`). Inline-скрипты и `onclick=...` запрещены CSP.
- Для новых файлов/классов соблюдайте PSR-4-подобную структуру: `App\Foo\Bar` →
  `src/Foo/Bar.php`. Автозагрузчик в `src/Bootstrap.php` сам найдёт файл; `composer dump-autoload`
  для runtime не нужен.

## 6. Рецепты типовых задач

### Рецепт 1. Новая страница/маршрут

Пример: страница «Отчёты» (`reports.php`), доступная только администратору.

1. **Контроллер** `src/Controller/ReportController.php`:

   ```php
   <?php

   declare(strict_types=1);

   namespace App\Controller;

   final class ReportController extends AbstractController
   {
       public function handle(): void
       {
           $this->requireAdmin();

           $this->render('reports', [
               'pageTitle'   => 'Отчёты — File Collection',
               'currentPage' => 'reports',
           ]);
       }
   }
   ```

2. **Шаблон** `templates/reports.php` (разметка на Bootstrap, весь вывод через `$e`).
   При необходимости добавьте пункт меню в `templates/layout.php` с проверкой роли.

3. **Маршрут** в `index.php`: подключите класс в `use` и добавьте ветку `switch`:

   ```php
   use App\Controller\ReportController;
   // ...
   case 'reports':
       (new ReportController($container))->handle();
       break;
   ```

4. **Тонкая обёртка** `reports.php` в корне (если нужен отдельный URL):

   ```php
   <?php
   /** Тонкая обёртка для совместимости URL: /reports.php */

   declare(strict_types=1);

   $_SERVER['FC_ROUTE'] = 'reports';
   require_once __DIR__ . '/index.php';
   ```

   После этого `/reports.php`, `/index.php?route=reports` и `/index.php/reports`
   (при `PATH_INFO`) приведут к контроллеру.

5. **Доступ**: публичная страница — без проверок; для пользователей — `requireLogin()`;
   для учителя — `requireAdmin()`. Не полагайтесь на скрытие ссылки в меню.

6. **Проверки**: `php -l`, `phpstan`, добавьте HTTP-тест доступа (гость/ученик/админ) в
   `tests/Security/HttpSecurityTest.php` и unit-тест логики, если она есть.
   При необходимости добавьте `reports` в исключения `mustRedirectToPasswordChange`?
   **Нет** — по умолчанию пользователь с временным паролем должен быть перенаправлен на
   профиль.

### Рецепт 2. Новое POST-действие в существующей форме

Пример: «заблокировать ученика» на вкладке учеников.

1. В шаблоне (`templates/admin/students.php`) добавьте форму:

   ```php
   <form method="POST" action="admin.php?tab=students" data-confirm="Заблокировать ученика?">
       <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
       <input type="hidden" name="action" value="block_student">
       <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
       <button type="submit" class="btn btn-sm btn-outline-warning">Заблокировать</button>
   </form>
   ```

2. В `AdminController::handleAction()` (после `requireCsrf()`) добавьте `case`:

   ```php
   case 'block_student':
       if ($studentService->block($this->request->intParam('id'))) {
           $this->flash->set('message', 'Ученик заблокирован.');
       } else {
           $this->flash->set('error', 'Ученик не найден.');
       }
       $this->response->redirect('admin.php?tab=students');
   ```

3. Реализуйте метод в `StudentService` (валидация, репозиторий, лог), при необходимости
   добавьте метод репозитория с prepared statement. Если добавляете поле в БД — сначала
   миграцию (см. рецепт 3).
4. Если действие может вернуть ошибки валидации, верните `list<string>` из `handleAction()`;
   при успехе обязательно `redirect()` (он завершает запрос через `exit`).
5. Тесты: интеграционный на сервис + HTTP-тест, что без CSRF действие отклоняется (403) и
   что ученик не может вызвать его на `admin.php`.

### Рецепт 3. Новое поле/таблица в БД (миграция)

1. Создайте `sql/migrations/004_short_description.sql` (следующий свободный номер).
2. Пишите каждое выражение с `;` в конце строки; не используйте `DELIMITER`/процедуры;
   для идемпотентности по возможности `IF NOT EXISTS`/`IF EXISTS`.

   ```sql
   -- Пример: заметка к ученику
   ALTER TABLE users ADD COLUMN note VARCHAR(255) DEFAULT NULL;
   ```

3. **Не редактируйте** применённые файлы (`001_initial.sql`, `002_indexes.sql`,
   `003_uploads_checksum.sql`): их контрольные суммы уже в `schema_migrations`.
4. Примените миграцию: `docker compose exec app php bin/migrate.php` (или просто откройте
   сайт/запустите тесты — `Connection::getPdo()` применит её сам). Проверьте
   `SELECT version, checksum, applied_at FROM schema_migrations ORDER BY version;`.
5. Обновите SQL в репозиториях (`INSERT`/`UPDATE`/`SELECT`), маппинг в сервисах/шаблонах,
   тесты (`tests/Integration/SchemaTest.php`, тесты сервисов). На хостинг загрузите только
   новый файл миграции — приложение применит его при первом запросе или через
   `bin/migrate.php`.

### Рецепт 4. Новый сервис и регистрация в DI

1. Создайте класс в `src/Service/MyService.php` с явными зависимостями в конструкторе

   ```php
   <?php

   declare(strict_types=1);

   namespace App\Service;

   use App\Database\Connection;
   use App\Log;

   final class MyService
   {
       public function __construct(private readonly Connection $connection)
       {
       }

       public function doSomething(int $id): bool
       {
           // ...
           Log::info('my.done', ['id' => $id]);
           return true;
       }
   }
   ```

2. Зарегистрируйте фабрику в `config/container.php`:

   ```php
   use App\Service\MyService;

   $container->set(MyService::class, static fn (Container $c): MyService =>
       new MyService($c->get(Connection::class)));
   ```

3. Получайте сервис в контроллере: `$this->container->get(MyService::class)`. Если сервис
   нужен другому сервису — передайте его в фабрике конструктора.
4. Не создавайте зависимости через `new` внутри сервисов, если их можно внедрить: это
   упрощает тестирование. `Connection` ленивый — реальное подключение к MySQL произойдёт
   только при первом `getPdo()`.

### Рецепт 5. Новое событие в логе

Используйте `App\Log` с точечным именем события (`область.событие`):

```php
Log::info('report.generated', ['report_id' => $id, 'rows' => $count]);
Log::warning('report.denied', ['user_id' => $userId, 'reason' => 'forbidden']);
Log::error('report.failed', ['error' => $e->getMessage()]);
```

Правила: не логируйте пароли, хэши паролей, CSRF/import-токены, содержимое файлов; для
ошибок используйте `Log::exception($e, 'report.failed')` (пишет класс, сообщение, файл,
строку). В веб-запросе `App\Log` сам добавит `ip`, `method`, `uri`, `user`, в CLI — `cli: true`.
Список существующих событий — в [08-reference.md](08-reference.md#4-события-логов).

### Рецепт 6. Новый файл/расширение

1. Добавьте расширение в `ALLOWED_EXTENSIONS` и MIME-варианты в `ALLOWED_MIME_TYPES`
   (`config/config.php`). Проверьте `finfo` на реальном файле:

   ```bash
   docker compose exec app php -r '$f=new finfo(FILEINFO_MIME_TYPE); echo $f->file("/path/to/file"), PHP_EOL;'
   ```

2. Если для типа нужна дополнительная проверка сигнатуры/содержимого — добавьте её в
   `Validator::uploadedFile()`.
3. Обновите подсказки в интерфейсе (они строятся автоматически из списка) и тесты:
   валидный файл должен приниматься, подмена расширения — отклоняться.

### Рецепт 7. Новый шаблон/partial

- Страница: `templates/<name>.php`, рендер через `$this->render('<name>', $data)`.
  Шаблон получает `$content` только внутри `layout.php`; доступные общие переменные
  (`$csrfToken`, `$user`, `$flash`, `$e`, `$pageTitle`, ...) добавляет
  `AbstractController::render()`.
- Partial: `templates/partials/<name>.php`, вызов `$this->partial('<name>', [...])`
  (внутри шаблона `$this` — это `View`).
- Не делайте в шаблоне SQL и сложных вычислений; подготовьте данные в контроллере/сервисе.
  Все значения экранируйте через `$e(...)`.

## 7. Git-процесс

- Основная ветка `main` должна оставаться стабильной. Новые функции и исправления — в
  отдельных ветках (например, `feat/...`, `fix/...`, `docs/...`).
- Коммиты небольшие, по одной задаче; в сообщении полезно указывать область/ID проблемы
  (например, `Fix F-01: ...` или `Feat: ...`).
- Слияние в `main` и `push` выполняются только после проверок и по явному решению
  владельца проекта (в этом репозитории — по слову пользователя «слить»).
- Не коммитьте: `.env`, `config/config.local.php`, `vendor/`, `build/`, `.phpunit.cache/`,
  содержимое `uploads/` и `logs/` (там хранятся только служебные `.htaccess`/`.gitkeep`),
  локальные дампы и временные файлы.
- Перед коммитом посмотрите `git status` и `git diff --staged`; убедитесь, что не попали
  секреты/пароли и посторонние файлы.

## 8. Чек-лист перед коммитом

- [ ] `php -l` по изменённым/новым PHP-файлам (или `composer lint`) без ошибок.
- [ ] `docker compose --profile test run --rm tests` — все тесты зелёные.
- [ ] При изменениях в `src/`/`bin/` — `phpstan analyse` (уровень 6) без ошибок.
- [ ] Новые функции/исправления покрыты тестами; исправления безопасности — тест в
      `tests/Security/`.
- [ ] Если менялась логика, критичная для покрытия — `composer coverage` остаётся ≥ 80%;
      при необходимости `composer mutation`.
- [ ] Вручную/автотестом пройден затронутый сценарий (вход, загрузка, импорт и т.п.).
- [ ] Функциональность проверена по чек-листу безопасности из [03-security.md](03-security.md#9-чек-лист-безопасности-для-любой-задачи).
- [ ] Обновлены документация (`docs/`, при необходимости `README.md`/`DEPLOY.md`) и
      комментарии, если изменилось поведение/команды/требования.
- [ ] `git status` чистый от секретов, `uploads/`, `logs/`, `vendor/`, `build/`.

## 9. Частые проблемы при разработке

| Симптом | Причина и решение |
|---------|-------------------|
| `Tests skipped`: «MySQL недоступна для тестов» | Нет доступа к тестовой БД или не передан `DB_ROOT_PASSWORD`/`DB_HOST`. Проверьте `.env`, что контейнер `mysql` здоров (`docker compose ps`), запустите тесты через `docker compose --profile test run --rm tests`. |
| Тесты не могут создать/очистить `file_collection_test` | У пользователя БД нет прав; нужен `DB_ROOT_PASSWORD` (root создаёт БД и выдаёт гранты). |
| `Permission denied` при записи `build/`, `.phpunit.cache` | Кэш/артефакты в контейнере пишутся от `www-data`/root, а каталог принадлежит хосту. Используйте `/tmp` (`--do-not-cache-result`, `--cache-directory=/tmp/phpunit-cache`) или запускайте от пользователя с правами. |
| `Class "DOMDocument" not found` при импорте XLSX | В PHP нет `dom` или `zlib`. В Docker-образе они есть; на хостинге включите расширения или используйте CSV. |
| Импорт ругается «Файл содержит слишком много строк» | В файле больше 1000 непустых строк с данными после заголовка. Разделите файл или увеличьте `IMPORT_MAX_ROWS` (потребует проверки производительности/тестов). |
| Импорт пишет «В файле не найдены обязательные колонки» | Первая непустая строка должна содержать заголовки «Логин», «ФИО», «Пароль» (или их синонимы); проверьте, что нет объединённых ячеек/пустых строк перед заголовком. |
| `composer install` не находит пакеты / нет `vendor/` | В рабочем приложении `vendor/` не нужен (свой автозагрузчик). Для тестов/анализа установите Composer-зависимости: `docker compose --profile test run --rm tests` (сам выполнит `composer install`) или `composer install` локально. |
| Сайт отдаёт 503 «Не удалось подключиться к базе данных» | MySQL ещё не готов/неверные `DB_*`; смотрите `docker compose logs mysql` и `logs/app.log` (событие `db.connect_failed`). |
| Изменения в коде не видны в контейнере | Проверьте, что контейнер собран/запущен; в Docker исходники примонтированы, но после правки `Dockerfile`/`docker-compose.yml` нужен `docker compose up --build -d`. |
| На хостинге 403 на служебные пути — это нормально | Так и должно быть (`config/`, `src/`, `sql/`, `logs/`, `uploads/` и т.д.). Если 403 на обычную страницу — проверьте `.htaccess`/права/`mod_rewrite`. |

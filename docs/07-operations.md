# 07. Эксплуатация, логи, CLI и диагностика

## 1. Логирование

### Как устроен `App\Log`

`src/Log.php` — минимальный статический логгер:

- `Log::info($event, $context)`, `Log::warning(...)`, `Log::error(...)` — пишут строку в
  `logs/app.log` (каталог задаётся `LOG_DIR`; по умолчанию `BASE_DIR/logs`);
- `Log::exception(Throwable $e, $event = 'exception')` — уровень `error` с полями `class`,
  `message`, `file`, `line`;
- `Log::directory()`, `Log::reset()` — используются тестами/CLI для управления каталогом и
  сброса кэша доступности;
- `Log::write($level, $event, $context)` — низкоуровневая запись.

Формат строки:

```text
[2026-12-23 12:00:00] [info] auth.login {"user_id":1,"role":"admin","ip":"172.18.0.1","method":"POST","uri":"/login.php","user":1}
```

- В веб-запросе автоматически добавляются `ip` (`REMOTE_ADDR`), `method`, `uri` (до 255
  символов), `user` (ID из сессии или `null`).
- В CLI добавляется `"cli":true`, HTTP-контекста нет.
- JSON кодируется с `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES |
  JSON_INVALID_UTF8_SUBSTITUTE`.
- **Ротация**: при размере `app.log` больше 5 МБ файл переименовывается в `app.log.1`
  (предыдущий `app.log.1` перезаписывается — хранится одна архивная копия).
- **Fallback**: если каталог нельзя создать или он недоступен на запись, логгер один раз
  помечает файл недоступным и пишет через `error_log()`:
  - в Docker — `error_log=/dev/stderr`, смотрите `docker compose logs -f app`;
  - на хостинге — журнал ошибок сайта в панели управления.
- Каталог `logs/` закрыт от веба (`logs/.htaccess`, `docker/apache.conf`) и исключён из Git.
  Файлы логов не удаляйте через веб — только через файловую систему/панель хостинга.

### События логов

Полный список и контекст — в [08-reference.md](08-reference.md#4-события-логов). Наиболее
важные для диагностики:

- `db.connect_failed`, `db.migrate_failed`, `db.migration_applied`;
- `auth.login`, `auth.login_failed`, `auth.locked`, `auth.logout`,
  `auth.password_changed`;
- `student.created`, `student.deleted`, `student.password_reset`,
  `student.delete_failed`;
- `class.created`, `class.deleted`;
- `upload.stored`, `upload.rejected`, `upload.duplicate`, `upload.db_failed`;
- `file.deleted`, `file.download_denied`, `file.delete_denied`, `file.unlink_failed`,
  `file.read_failed`, `file.seek_failed`;
- `students.imported`, `students.import_rejected`, `students.import_failed`;
- `access.redirect_to_login`, `access.denied`, `csrf.rejected`;
- `install.admin_created`, `storage_audit.unlink_failed`.

## 2. CLI-скрипты

Все скрипты в `bin/` проверяют `PHP_SAPI === 'cli'` (при веб-запросе отдают 403), подключают
`config/config.php`, контейнер и `Bootstrap::init()`. Запуск в Docker:

```bash
docker compose exec app php bin/<script>.php
```

На хостинге при наличии SSH: `php ~/public_html/bin/<script>.php` (если хостинг не даёт
CLI — используйте веб-установку и авто-миграции при первом запросе).

### `bin/migrate.php`

- Применяет `sql/001_initial.sql` и все неприменённые `sql/migrations/*.sql` через
  `Connection::getPdo()` (логика — `Database\Migrator`).
- Ждёт до 30 секунд TCP-доступности `DB_HOST:3306` (нужно при старте Docker, пока MySQL
  поднимается).
- При ошибке пишет в STDERR и завершает с кодом 1.
- В Docker вызывается автоматически в `CMD` перед `apache2-foreground`; вручную —
  после добавления миграции.

### `bin/create-admin.php`

- Создаёт первого администратора, если его ещё нет (`UserRepository::hasAdmin()`).
- Логин/пароль/ФИО: из ENV `ADMIN_USERNAME`, `ADMIN_PASSWORD`, `ADMIN_FULL_NAME` или
  интерактивно. Пароль — минимум 8 символов, логин по общим правилам.
- Создаёт с `must_change_password = 1` — при первом входе обязательна смена пароля.
- Если админ уже есть — сообщение и код возврата 1.

### `bin/storage-audit.php [--fix]`

Сверяет записи `uploads` с файлами в `UPLOAD_DIR`:

- без `--fix` — только отчёт, ничего не меняет;
- `--fix`:
  - «БД без файла» (запись есть, физического файла нет) — удаляет запись из БД
    (`deleteOrphanById`);
  - «Файл без БД» (файл есть, записи нет) — удаляет файл с диска; при ошибке —
    `storage_audit.unlink_failed` в лог;
  - удаляет пустые подкаталоги пользователей в `UPLOAD_DIR`;
- скрытые файлы (`.htaccess`, `.gitkeep`, `.DS_Store`) игнорируются (`FileStorage::allFiles()`
  пропускает имена, начинающиеся с `.`);
- если каталог загрузок не найден (`realpath(UPLOAD_DIR)` не существует) — ошибка и код 1.

Когда запускать: после сбоя удаления файла (`file.unlink_failed`), после ручных операций с
`uploads/`, при подозрении на расхождение после аварийного завершения запроса.

### `bin/coverage-check.php [clover.xml] [80]`

- Используется в `composer coverage` и CI: читает Clover-отчёт, считает процент покрытых
  операторов (`coveredstatements / statements`) и сравнивает с порогом (по умолчанию 80).
- Коды возврата: 0 — норма, 1 — ниже порога, 2 — файл/метрики не найдены/не прочитаны.

## 3. Развёртывание

### Docker (разработка)

См. [05-development.md](05-development.md#2-локальный-запуск-docker) и `README.md`. В
Docker-образе:

- PHP 8.2 Apache, расширения `pdo_mysql`, `opcache`, `pcov`; `dom`/`zlib`/`mbstring`/
  `fileinfo` входят в базовый образ;
- Composer 2 и `unzip`/`git`/`default-libmysqlclient-dev` — для установки dev-зависимостей;
- `app.ini`: `upload_max_filesize=100M`, `post_max_size=105M`, `memory_limit=256M`,
  `max_execution_time=60`, `display_errors=Off`, `log_errors=On`, `error_log=/dev/stderr`,
  часовой пояс `Europe/Moscow`, OPcache;
- `uploads/` и `logs/` созданы и принадлежат `www-data`; `uploads/` — volume `uploads_data`;
- `docker/apache.conf` закрывает `.git`, `config/`, `includes/`, `sql/`, `docker/`,
  `templates/`, `bin/`, `src/`, `logs/`, `vendor/`, `tests/`, `uploads/`, `docs/` и
  скрытые файлы (`FilesMatch "^\."`).

> Docker — только для разработки. На хостинге используется обычный PHP-FPM/Apache + MySQL,
> без `vendor/`, `tests/` и `composer.*`.

### Хостинг (TimeWeb и аналоги)

Полная пошаговая инструкция, включая FTP/SSH, права, `.user.ini`, проверки и разбор проблем —
в [`DEPLOY.md`](../DEPLOY.md). Кратко:

1. Соберите релиз: `git archive HEAD | tar -x -C /path/to/release` (`.gitattributes` с
   `export-ignore` исключает `tests/`, `vendor/`, `docker/`, `Dockerfile`,
   `docker-compose.yml`, `composer.*`, конфиги тестов/анализа, `docs/`, `README.md`,
   `DEPLOY.md`, `AGENTS.md`, `analysis.md`, `refactoring_plan.md`, `.github/`, `.env.example`,
   `config/config.local.php.example`). Либо загрузите файлы вручную, не загружая
   исключённое.
2. Корень сайта = `public_html`. Секреты — в `config/config.local.php` (права `600`, не в
   Git), создайте пустую БД MySQL 8 и пользователя с правами на неё.
3. Создайте `uploads/` и `logs/` с правами на запись для PHP (или вынесите их за пределы
   `public_html` через `UPLOAD_DIR`/`LOG_DIR` в `config.local.php`).
4. Проверьте `.user.ini` (PHP-FPM): лимиты 100M/105M, `memory_limit=256M`,
   `max_execution_time=60`, `display_errors=Off`, `date.timezone=Europe/Moscow`,
   `session.gc_maxlifetime=3600`, `use_strict_mode=1`, `cookie_httponly=1`, OPcache. Если
   хостинг использует mod_php (`.user.ini` не читается) — задайте те же значения в панели.
5. Откройте `/index.php` — схема БД создастся автоматически (миграции + `schema_migrations`).
6. Создайте администратора: через `bin/create-admin.php` (если есть SSH) или через
   `/install.php` с `SETUP_TOKEN` в `config.local.php`. После установки очистите
   `SETUP_TOKEN` (иначе страница станет 404).
7. Проверьте запреты: `/index.php` — 200; `/config/config.php`, `/src/View.php`,
   `/sql/001_initial.sql`, `/.env`, `/logs/app.log`, `/uploads/`, `/tests/bootstrap.php`,
   `/docs/README.md` — 403.
8. Настройте HTTPS и `SESSION_COOKIE_SECURE=1` в `config.local.php` (или полагайтесь на
   автоопределение HTTPS в `Request::isHttps()`, но явная настройка надёжнее за прокси).

### Обновление версии на хостинге

1. Сделайте резервную копию БД и `uploads/` (и `config/config.local.php`).
2. Загрузите изменённые файлы кода (не перезаписывая `config.local.php`, `uploads/`,
   `logs/`). Если в релизе есть новые миграции — загрузите их в `sql/migrations/`.
3. Откройте сайт (миграции применятся автоматически) или выполните
   `php bin/migrate.php`; проверьте `schema_migrations`.
4. Прогоните smoke-проверку: вход, загрузка/скачивание, запреты на служебные пути.
5. При откате: верните файлы кода, а БД — из резервной копии (миграции не откатываются
   автоматически; не редактируйте уже применённые файлы, чтобы не сломать checksum).

### Резервное копирование

- **БД**: `mysqldump` (или резервная копия в панели хостинга). Восстановление — в пустую БД;
  `schema_migrations` входит в дамп.
- **Файлы**: каталог `UPLOAD_DIR` (в Docker — volume `uploads_data`). Без файлов метаданные
  `uploads` бесполезны.
- **Конфиг**: `config/config.local.php` / `.env` (секреты) — храните отдельно.
- Периодически запускайте `bin/storage-audit.php` (без `--fix`) для контроля расхождений.

## 4. Диагностика проблем

Начните с `logs/app.log` (или `docker compose logs -f app` / журнала ошибок хостинга).

| Симптом | Вероятная причина | Что проверить / сделать |
|---------|-------------------|--------------------------|
| **503** «Не удалось подключиться к базе данных» / «Не удалось подготовить схему БД» | MySQL недоступна, неверные `DB_*`, нет прав/БД, ошибка миграции | `db.connect_failed`/`db.migrate_failed` в логе; `docker compose ps`; `DB_HOST/NAME/USER/PASS`; права пользователя БД; `bin/migrate.php` вручную; для миграции — текст ошибки в логе. |
| **403** на обычную страницу | `.htaccess`/Apache-правила, `Require all denied` в каталоге, неверный корень сайта | Убедитесь, что корень = `public_html` и entry-скрипты лежат в корне; проверьте, что mod_rewrite не перенаправляет лишнее; не заливайте `.git` и служебные каталоги внутрь публичного корня без `.htaccess`. 403 на `/config`, `/src`, `/logs`, `/uploads`, `/tests`, `/docs` — ожидаемое поведение. |
| **404** на `install.php` | `SETUP_TOKEN` пуст | Это штатное отключение; задайте токен в `config.local.php`/ENV и перезагрузите. |
| **403** на `install.php` | Админ уже создан | Штатно; войдите или сбросьте пароль через `bin/create-admin.php` (если админа нет) / БД. |
| **500** «Внутренняя ошибка сервера» | Неперехваченное исключение | `uncaught`/`Log::exception` в `logs/app.log` или журнале ошибок; в Docker — `docker compose logs app`; на хостинге включите `log_errors` (не `display_errors`!) и повторите. |
| Не удаётся войти: «Неверное имя пользователя или пароль» | Неверный пароль/логин или пользователь не создан | Проверьте запись в `users`; создайте админа `bin/create-admin.php` (если админа нет) или сбросьте пароль ученика в админке. |
| «Слишком много неудачных попыток входа» | Сработала блокировка `login_attempts` (5 попыток → 15 минут) | Подождите или очистите запись: `DELETE FROM login_attempts WHERE username = '...' AND ip = '...';` (или все для пользователя). |
| Загрузка файла: «Файл слишком большой (превышен лимит сервера)» | Лимиты PHP меньше `MAX_FILE_SIZE` | Согласуйте `upload_max_filesize`/`post_max_size` (Docker `app.ini`, хостинг `.user.ini` или панель) и `MAX_FILE_SIZE`. |
| Загрузка: «Недопустимый тип файла» / «Содержимое файла не соответствует его расширению» | Расширение не в списке или `finfo` определил другой MIME | Проверьте `ALLOWED_EXTENSIONS`/`ALLOWED_MIME_TYPES` и реальный `finfo`; не ослабляйте проверку без причины. |
| Скачивание: 302 обратно в кабинет вместо файла | Нет прав/файла или файл отсутствует на диске | `file.download_denied` в логе; проверьте владельца в `uploads` и наличие файла в `UPLOAD_DIR`; запустите `bin/storage-audit.php`. |
| Импорт: «Для импорта XLSX требуется расширение PHP DOM» / ошибка `zlib` | На хостинге отключены `dom`/`zlib` | Включите расширения в PHP или используйте CSV; проверьте `php -m`. |
| Импорт: «Файл не является корректным XLSX-архивом» / «слишком большой после распаковки» / «слишком много внутренних файлов» | Битый/защищённый/слишком сложный XLSX или сработали лимиты `ZipReader` | Пересохраните файл в Excel как обычный XLSX или CSV; проверьте размер/структуру; лимиты — сознательная защита. |
| Импорт: «В файле не найдены обязательные колонки» | Нет заголовков «Логин»/«ФИО»/«Пароль» в первой непустой строке | Добавьте заголовки (допустимы синонимы) в первую строку; убедитесь, что нет объединённых ячеек/строк над заголовком. |
| Импорт: «Предпросмотр импорта устарел» | Прошло > 15 минут, предпросмотр отменён/потерян, неверный `import_token`, сменилась сессия | Загрузите файл заново и подтвердите в течение 15 минут. |
| Импорт: все строки «Пропуск» | Ошибки валидации или логины уже есть в БД | Смотрите причины в таблице предпросмотра; исправьте файл. |
| После удаления файла/ученика остались файлы на диске | `unlink` не удался или запрос прервался | `file.unlink_failed` в логе; запустите `bin/storage-audit.php` (отчёт), затем `--fix`. |
| «Миграция X изменена после применения» | Отредактировали уже применённый `.sql` | Верните исходное содержимое файла (checksum должен совпасть) и оформите изменение новой миграцией. |
| Логи не пишутся в `logs/app.log` | Каталог не существует/нет прав | Логгер уйдёт в `error_log()`; создайте каталог с правами на запись для пользователя веб-сервера или задайте `LOG_DIR`. |
| Тесты падают/пропускаются в Docker | Нет доступа к тестовой БД или прав на запись `build/` | См. раздел 9 в [05-development.md](05-development.md#9-частые-проблемы-при-разработке). |

### Полезные команды диагностики

```bash
# Docker: состояние и логи
docker compose ps
docker compose logs --tail=100 app
docker compose logs --tail=100 mysql
docker compose exec app tail -n 100 logs/app.log

# Проверка PHP/расширений
docker compose exec app php -v
docker compose exec app php -m

# Миграции
docker compose exec app php bin/migrate.php
docker compose exec mysql mysql -u root -p"$DB_ROOT_PASSWORD" "$DB_NAME" \
  -e "SELECT version, applied_at FROM schema_migrations ORDER BY version;"

# Сверка файлов и БД
docker compose exec app php bin/storage-audit.php

# Проверка запретов через curl (Docker)
for p in / /config/config.php /src/View.php /sql/001_initial.sql /.env /logs/app.log /uploads/ /docs/README.md; do
  printf '%s -> ' "$p"; curl -s -o /dev/null -w '%{http_code}\n' "http://localhost:8080$p"
done
```

Ожидаемо: `/` → 200 (может редиректить на `index.php`), служебные пути → 403 или 404 (не
200 и не содержимое файлов).

# 02. База данных, миграции и целостность

## 1. Подключение

Подключение инкапсулировано в `App\Database\Connection` (`src/Database/Connection.php`):

- **ленивое**: PDO создаётся только при первом вызове `getPdo()`;
- DSN: `mysql:host=DB_HOST;dbname=DB_NAME;charset=utf8mb4`;
- настройки PDO: `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES = false`
  (настоящие подготовленные выражения);
- при первом `getPdo()` запускается `Migrator` (если миграции ещё не применялись в этом
  процессе);
- при подключении выставляется `SET time_zone = '<смещение APP_TIMEZONE>'` (фиксированное
  смещение, например `+03:00`), чтобы `TIMESTAMP` в MySQL и даты в PHP совпадали независимо
  от часового пояса сервера;
- `getPdoOrRaw()` возвращает PDO без запуска миграций — используется самим мигратором и
  тестовой инфраструктурой.

Параметры `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` задаются в `.env` (Docker) или
`config/config.local.php` (хостинг), см. [05-development.md](05-development.md#3-конфигурация).

При ошибке подключения:

- в веб-запросе пишется лог `db.connect_failed` и отдаётся страница **503** с общим текстом
  «Не удалось подключиться к базе данных»;
- в CLI исключение пробрасывается наружу (скрипты завершаются с ошибкой и текстом).

## 2. Схема БД

Начальная схема — `sql/001_initial.sql`, изменения — в `sql/migrations/`. Таблицы InnoDB,
`utf8mb4`, collation `utf8mb4_unicode_ci` (регистр логинов в MySQL не различается).

```text
classes (id, name UNIQUE, teacher_name, created_at)
   │ 1
   │
   │ N (users.class_id, ON DELETE SET NULL)
users (id, username UNIQUE, password_hash, full_name,
       class_id, role ENUM('admin','student'), must_change_password,
       created_at, updated_at)
   │ 1
   │
   │ N (uploads.user_id, ON DELETE CASCADE)
uploads (id, user_id, original_name, stored_name, file_path,
         file_size, mime_type, created_at, checksum)

login_attempts (id, username, ip, attempts, locked_until, updated_at,
                UNIQUE(username, ip))

schema_migrations (version PK, checksum, applied_at)   -- служебная таблица мигратора
```

### `classes` — классы учеников

| Поле | Тип | Назначение |
|------|-----|------------|
| `id` | `INT UNSIGNED AUTO_INCREMENT PK` | идентификатор |
| `name` | `VARCHAR(20) NOT NULL UNIQUE` | название класса (`7А`, `9Б`); уникально |
| `teacher_name` | `VARCHAR(100) NULL` | классный руководитель (необязательно) |
| `created_at` | `TIMESTAMP DEFAULT CURRENT_TIMESTAMP` | дата создания |

При удалении класса (`ON DELETE SET NULL`) ученики **не удаляются**, у них просто
обнуляется `class_id`.

### `users` — пользователи (учителя и ученики)

| Поле | Тип | Назначение |
|------|-----|------------|
| `id` | `INT UNSIGNED AUTO_INCREMENT PK` | идентификатор |
| `username` | `VARCHAR(50) NOT NULL UNIQUE` | логин; только латиница, цифры, `_ . -`, 3–50 символов |
| `password_hash` | `VARCHAR(255) NOT NULL` | результат `password_hash(..., PASSWORD_DEFAULT)` (bcrypt) |
| `full_name` | `VARCHAR(100) NOT NULL` | ФИО |
| `class_id` | `INT UNSIGNED NULL` | класс ученика; FK → `classes.id` `ON DELETE SET NULL` |
| `role` | `ENUM('admin','student') NOT NULL DEFAULT 'student'` | роль |
| `must_change_password` | `TINYINT(1) NOT NULL DEFAULT 0` | принудительная смена пароля после входа |
| `created_at`, `updated_at` | `TIMESTAMP` | даты создания/изменения (`updated_at` обновляется автоматически) |

Индексы: уникальный индекс по `username` (создан ограничением `UNIQUE`), `idx_class_id`.
Индексы `idx_username` и `idx_role` были удалены миграцией `002_indexes.sql` как избыточные
/ низкоселективные.

### `uploads` — метаданные загруженных файлов

| Поле | Тип | Назначение |
|------|-----|------------|
| `id` | `INT UNSIGNED AUTO_INCREMENT PK` | идентификатор файла |
| `user_id` | `INT UNSIGNED NOT NULL` | владелец; FK → `users.id` `ON DELETE CASCADE` |
| `original_name` | `VARCHAR(255) NOT NULL` | санитизированное исходное имя (для отображения и скачивания) |
| `stored_name` | `VARCHAR(255) NOT NULL` | имя на диске (`<32 hex>.<ext>`) |
| `file_path` | `VARCHAR(500) NOT NULL` | относительный путь от `UPLOAD_DIR`: `<user_id>/<stored_name>` |
| `file_size` | `BIGINT UNSIGNED NOT NULL` | размер в байтах |
| `mime_type` | `VARCHAR(100) NULL` | MIME, определённый `finfo` по содержимому (не по клиенту) |
| `created_at` | `TIMESTAMP DEFAULT CURRENT_TIMESTAMP` | дата загрузки |
| `checksum` | `CHAR(64) NULL` | SHA-256 содержимого (миграция `003_uploads_checksum.sql`), для старых записей NULL |

Индексы: `idx_user_id`, `idx_created_at`, составной `idx_user_created (user_id, created_at DESC)`
(миграция `002_indexes.sql`), `idx_uploads_checksum` (миграция `003_uploads_checksum.sql`).
Проверка дубликата при загрузке: `WHERE user_id = ? AND checksum = ?`.

### `login_attempts` — защита от перебора паролей

| Поле | Тип | Назначение |
|------|-----|------------|
| `id` | `INT UNSIGNED AUTO_INCREMENT PK` | идентификатор |
| `username` | `VARCHAR(50) NOT NULL` | логин, который пытались использовать |
| `ip` | `VARCHAR(45) NOT NULL` | IP клиента (`REMOTE_ADDR`, до 45 символов) |
| `attempts` | `SMALLINT UNSIGNED NOT NULL DEFAULT 0` | число неудачных попыток |
| `locked_until` | `TIMESTAMP NULL` | до какого времени вход заблокирован |
| `updated_at` | `TIMESTAMP` | обновляется автоматически |

Уникальный ключ `uq_login_attempts (username, ip)`. Логика: после 5-й неудачной попытки
для пары «логин + IP» ставится блокировка на 15 минут; успешный вход удаляет запись.

### `schema_migrations` — применённые миграции

| Поле | Назначение |
|------|------------|
| `version` | имя файла без `.sql` (`001_initial`, `002_indexes`, ...) — первичный ключ |
| `checksum` | SHA-256 содержимого файла на момент применения |
| `applied_at` | время применения |

## 3. Миграции

### Как работает `Migrator`

`src/Database/Migrator.php`:

1. Формирует список файлов: `sql/001_initial.sql` + все `sql/migrations/*.sql`,
   отсортированные по имени (`sort(..., SORT_STRING)`). Поэтому нумерация `002_`, `003_`,
   `004_` задаёт порядок.
2. Создаёт таблицу `schema_migrations`, если её нет.
3. Берёт блокировку MySQL `GET_LOCK('fc_schema_migrations', 10)` — защита от одновременного
   применения миграций двумя запросами (актуально на хостинге).
4. Для каждого файла:
   - если версия уже есть в `schema_migrations`, сверяет SHA-256. Несовпадение →
     исключение «Миграция X изменена после применения»;
   - иначе читает файл, **вырезает строки `CREATE DATABASE ...;` и `USE ...;`** (на хостинге
     у пользователя БД может не быть прав на создание БД, а `USE` указывает на несуществующую
     базу);
   - разбивает SQL на отдельные выражения по `;` в конце строки (`;\s*(?:\r?\n|$)`),
     пропускает пустые фрагменты и комментарии, выполняет каждое выражение через `PDO::exec()`;
   - записывает версию и checksum в `schema_migrations`, логирует `db.migration_applied`.
5. В `finally` освобождает блокировку через `SELECT RELEASE_LOCK(...)` с вычитыванием
   результата (иначе MySQL может вернуть ошибку 2014 «Commands out of sync»).

Миграции запускаются автоматически при первом `Connection::getPdo()` в запросе/скрипте.
Кроме того:

- в Docker контейнер `app` при старте выполняет `php bin/migrate.php` до запуска Apache;
- в Docker MySQL при первой инициализации пустого volume применяет `001_initial.sql`
  через `docker-entrypoint-initdb.d` (создаёт БД `file_collection` и таблицы), а остальные
  миграции затем применяет приложение;
- вручную: `docker compose exec app php bin/migrate.php` или на хостинге
  `php ~/public_html/bin/migrate.php` (см. [DEPLOY.md](../DEPLOY.md)).

> **Важно:** DDL-запросы в MySQL (`ALTER TABLE`, `CREATE TABLE`) вызывают неявный `COMMIT`,
> поэтому обернуть миграцию в транзакцию нельзя. `schema_migrations` фиксирует версию только
> после успешного выполнения **всех** выражений файла. Если миграция упала посередине, часть
> изменений могла примениться — разберитесь с состоянием схемы вручную и не просто
> перезапускайте файл вслепую.

### Как добавить миграцию

1. Придумайте следующий номер: `004_краткое_описание.sql` (латиница/цифры/подчёркивания).
2. Создайте файл в `sql/migrations/`. Пример:

   ```sql
   -- Добавляем заметку к ученику
   ALTER TABLE users ADD COLUMN note VARCHAR(255) DEFAULT NULL;
   ALTER TABLE users ADD INDEX idx_users_note (note);
   ```

3. Требования к файлу:
   - каждое выражение заканчивается `;` в конце строки (не пишите несколько выражений в
     одну строку; не используйте `DELIMITER`, хранимые процедуры и т.п.);
   - комментарии — обычные `-- ...` (фрагменты только из комментариев пропускаются);
   - используйте `IF NOT EXISTS` / `IF EXISTS`, где это поддерживает MySQL, чтобы снизить
     риск при частичном применении;
   - **не редактируйте** уже применённые файлы (включая `001_initial.sql`, `002_indexes.sql`,
     `003_uploads_checksum.sql`): их checksum зафиксирован в `schema_migrations` у всех
     существующих установок;
   - новые установки получают схему как `001_initial.sql` + все миграции по порядку — менять
     `001_initial.sql` для новых изменений не нужно.
4. Проверьте локально:

   ```bash
   docker compose exec app php bin/migrate.php
   # или в тестовом контейнере
   docker compose --profile test run --rm tests php bin/migrate.php
   ```

   И посмотрите применённые версии, например через phpMyAdmin или SQL:
   `SELECT version, checksum, applied_at FROM schema_migrations ORDER BY version;`
5. Если миграция меняет данные, которые читают/пишут репозитории, обновите код и тесты
   (`tests/Integration/SchemaTest.php` проверяет базовую схему и миграции — дополняйте его
   при необходимости).
6. На хостинге обновление: загрузите новый файл миграции и откройте сайт или запустите
   `bin/migrate.php`; **не** импортируйте `001_initial.sql` вручную (см. `DEPLOY.md`).

## 4. Транзакции и целостность данных

Общий принцип: **сначала БД в транзакции, затем файловая система**. Если файловая операция не
удалась после коммита БД, это не откатывает БД, но фиксируется в логе, а расхождение можно
устранить `bin/storage-audit.php --fix`.

### Загрузка файла (`FileService::upload`)

1. Валидация файла (`Validator::uploadedFile`): ошибки загрузки PHP, размер, расширение,
   MIME по `finfo`, сигнатура изображения.
2. Вычисляется SHA-256 временного файла; если у этого пользователя уже есть файл с таким
   `checksum` → возврат `duplicate: true` (повторно не сохраняется).
3. `FileStorage::moveUploadedFile()` переносит файл в `UPLOAD_DIR/<user_id>/<random>.<ext>`
   (каталог пользователя создаётся с `0755`).
4. `UploadRepository::insert()` вставляет запись. Если `INSERT` упал с любым `Throwable` —
   уже перемещённый файл удаляется, ошибка логируется (`upload.db_failed`) и пробрасывается.

Отдельной транзакции вокруг одиночного `INSERT` нет; атомарность «БД + файл» достигается
компенсирующим удалением файла при ошибке БД. Ограничение: при одновременной загрузке двух
одинаковых файлов одним учеником уникального индекса по `(user_id, checksum)` нет, поэтому
оба могут пройти проверку — это известное ограничение, а не гарантия.

### Удаление файла (`FileService::delete`)

1. `UploadRepository::findForUser()` проверяет существование и права (владелец или админ).
2. В транзакции: `deleteById()` + `commit()`; при ошибке — `rollBack()` и проброс исключения.
3. После коммита `FileStorage::delete($file_path)` удаляет физический файл (путь проверяется
   через `realpath()` внутри `UPLOAD_DIR`). Если `unlink` не удался — запись в лог
   `file.unlink_failed` с подсказкой про `storage-audit.php --fix`; запись в БД уже удалена.

### Удаление ученика (`StudentService::delete`)

1. До удаления собираются пути всех файлов ученика (`UploadRepository::getFilePathsByUser()`):
   после `DELETE` они исчезнут каскадно.
2. В транзакции `DELETE FROM users WHERE id = ? AND role = 'student'` (каскадно удаляются
   `uploads`); при ошибке — откат, лог `student.delete_failed`, проброс исключения.
3. Если строка не удалена (нет такого ученика) — `false`.
4. После коммита удаляются физические файлы по собранным путям и пустой каталог
   `uploads/<student_id>/` (`FileStorage::deleteUserDir()`).
5. Лог `student.deleted` с количеством файлов.

Админ не удаляется через этот метод: условие `role = 'student'` защищает от случайного
удаления учителя.

### Удаление класса (`ClassService::delete`)

`DELETE FROM classes WHERE id = ?`. Благодаря `ON DELETE SET NULL` у учеников обнуляется
`class_id`; файлы и пользователи остаются.

### Импорт учеников (`StudentImportService::import`)

Импорт валидных строк выполняется **одной транзакцией**:

1. Проверяется существование класса (он мог быть удалён после предпросмотра).
2. Из предпросмотра собираются строки без ошибок и с готовым `password_hash`; строки с
   ошибками сразу попадают в `skipped`.
3. Внутри транзакции ещё раз проверяются существующие логины (`existingUsernames()`, без
   учёта регистра) — пользователь мог появиться между предпросмотром и подтверждением.
4. Для каждой строки вызывается `UserRepository::insertStudent()`. Если сработал уникальный
   ключ (`PDOException` с кодом `23000`), строка пропускается с причиной «Пользователь с
   таким именем уже существует»; остальные ошибки БД прерывают импорт.
5. При любом `Throwable` транзакция откатывается, ошибка логируется `students.import_failed`
   и пробрасывается; при успехе — `commit()`, отчёт, лог `students.imported`, `usort`
   пропущенных строк по номеру.

### Сверка БД и диска

`bin/storage-audit.php` сравнивает `uploads.file_path` с реальными файлами в `UPLOAD_DIR`:

- «БД без файла» — в БД есть запись, файла нет; с `--fix` запись удаляется;
- «Файл без БД» — файл есть, записи нет; с `--fix` файл удаляется;
- с `--fix` также удаляются пустые каталоги пользователей;
- скрытые файлы (начинающиеся с `.`) игнорируются (`uploads/.htaccess`, `uploads/.gitkeep`).
  Подробнее — в [07-operations.md](07-operations.md#2-cli-скрипты).

## 5. Правила работы с SQL в коде

- Только **prepared statements**: `$pdo->prepare($sql)` + `$stmt->execute([...])` или
  `bindValue()`. Не подставляйте пользовательский ввод в SQL-строку.
- В существующем коде есть `query()` для статических запросов без параметров (например,
  `ClassRepository::getAll()`, `UserRepository::hasAdmin()`,
  `UploadRepository::getAllFilePaths()`). Для нового кода предпочитайте `prepare()/execute()`;
  `query()` с плейсхолдерами запрещён.
- Для `LIMIT`/`OFFSET` используйте `bindValue(..., PDO::PARAM_INT)` — при
  `EMULATE_PREPARES = false` их нельзя передавать строкой.
- Для `IN (...)` плейсхолдеры формируются только из количества элементов:
  `implode(',', array_fill(0, count($chunk), '?'))`, значения передаются в `execute($chunk)`
  (см. `UserRepository::existingUsernames()`, пакетами по 500).
- Поиск `LIKE` экранирует `\`, `%`, `_` (см. `UserRepository::like()`,
  `UploadRepository::buildFilter()`); для `COUNT(*)` используются отдельные методы.
- Логины сравниваются без учёта регистра: в БД коллация `utf8mb4_unicode_ci` сравнивает
  `username` без учёта регистра, а в PHP ключи `existingUsernames()` приводятся к нижнему
  регистру через `mb_strtolower(..., 'UTF-8')`.
- Не используйте `strlen()` для пользовательских UTF-8 строк — только `mb_strlen()`,
  `mb_substr()` и т.п.
- Возвращайте из репозиториев массивы строк (`FETCH_ASSOC` уже настроен в `Connection`).

## 6. Как проверить состояние БД локально

```bash
# применить миграции
docker compose exec app php bin/migrate.php

# подключиться к MySQL (пароль из .env)
docker compose exec mysql mysql -u root -p"$DB_ROOT_PASSWORD" file_collection

# или через phpMyAdmin (профиль dev): http://localhost:8081
```

Полезные SQL-запросы:

```sql
SELECT version, applied_at FROM schema_migrations ORDER BY version;
SELECT id, username, full_name, role, class_id, must_change_password FROM users ORDER BY id;
SELECT COUNT(*) FROM uploads;
SHOW CREATE TABLE uploads;
```

Рабочую БД `file_collection` не используйте для экспериментов: тесты работают с отдельной
`file_collection_test` и очищают её через `Tests\Support\Database::reset()`.

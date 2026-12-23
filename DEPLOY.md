# Развёртывание на виртуальном хостинге

Инструкция для виртуального хостинга (TimeWeb и аналоги) **без Docker**: файлы копируются
в корень сайта (`public_html`), секреты хранятся в `config/config.local.php`, схема БД создаётся
автоматически при первом запросе.

- Docker нужен **только для разработки** и на хостинг не переносится.
- `vendor/` (Composer, PHPUnit, PHPStan) не загружается: у приложения собственный автозагрузчик (`src/Bootstrap.php`).
- Требуется PHP **8.2+** (`pdo_mysql`, `mbstring`, `fileinfo`; для импорта XLSX также `dom`, `zlib`), MySQL **8.0+**, права на запись в `uploads/` и `logs/`, HTTPS.
- Ни один файл с секретами в Git не хранится: коммитятся только `config/config.local.php.example` и `.env.example` с заглушками.

## Краткий чек-лист

- [ ] PHP 8.2+ в режиме FPM, расширения `pdo_mysql`, `mbstring`, `fileinfo` (и `dom`, `zlib` для импорта XLSX) включены
- [ ] DocumentRoot домена = `public_html`, HTTPS включён
- [ ] Создана пустая БД MySQL 8 и пользователь к ней
- [ ] Рабочие файлы залиты в `public_html` (без `tests/`, `vendor/`, `composer.*`, `build/`, `.env`)
- [ ] `config/config.local.php` создан на сервере, права `600`
- [ ] Каталоги `uploads/` и `logs/` существуют и доступны PHP на запись
- [ ] `/index.php` открывается (200), таблица `schema_migrations` заполнена
- [ ] Админ создан через `/install.php`, затем `SETUP_TOKEN` очищен
- [ ] Служебные каталоги и `/.env` отдают 403

## 1. Что заливать, а что нет

| Заливать в `public_html` | Не заливать |
|---|---|
| `index.php`, `login.php`, `logout.php`, `profile.php`, `admin.php`, `dashboard.php`, `download.php`, `delete.php`, `install.php` | `tests/`, `build/`, `.github/`, `.phpunit.cache/` |
| `config/config.php`, `config/container.php` + **созданный на сервере** `config/config.local.php` | `config/config.local.php.example`, `.env`, `.env.example` |
| `src/`, `templates/`, `assets/`, `sql/`, `bin/` | `vendor/`, `composer.json`, `composer.lock` |
| `.htaccess`, `.user.ini` и защитные `.htaccess` в служебных каталогах | `phpunit.xml`, `phpstan.neon`, `infection.json5` |
| каталоги `uploads/` и `logs/` (в сборке есть `.gitkeep`, а в `uploads/` ещё и защитный `.htaccess`) | `Dockerfile`, `docker-compose.yml`, `docker/` |
| — | документация: `README.md`, `DEPLOY.md`, `AGENTS.md`, `analysis.md`, `refactoring_plan.md` |

Готовый список исключённых путей зафиксирован в `.gitattributes` (`export-ignore`), поэтому
релизную копию можно выгружать «одной командой» — см. способ A.

## 2. Настройки в панели хостинга

1. **PHP → 8.2+**, режим **PHP-FPM** (только FPM/CGI читают `.user.ini`).
2. Включить расширения `pdo_mysql`, `mbstring`, `fileinfo`; для импорта XLSX также `dom` и `zlib` (`session`, `hash`, `json` есть всегда).
3. **DocumentRoot** домена = `public_html`. Проект размещается **прямо в `public_html`** (не в подпапке): все ссылки, формы и `.htaccess` рассчитаны на это.
4. Включить **HTTPS** (в TimeWeb — бесплатный сертификат Let's Encrypt). После этого `SESSION_COOKIE_SECURE=1`.
5. Создать **БД MySQL 8** и пользователя; выписать `DB_HOST` (обычно `localhost`), `DB_NAME`
   (на шеринге обычно с префиксом аккаунта, например `user_filecol`), `DB_USER`, `DB_PASS`.

## 3. База данных: создать пустую, схему не заливать вручную

**Не импортируйте `sql/001_initial.sql` через phpMyAdmin.** В начале файла есть
`CREATE DATABASE file_collection;` и `USE file_collection;`, а на виртуальном хостинге прав на
создание БД нет, и `USE` укажет на несуществующую базу.

Схему создаёт само приложение: при первом обращении к БД `src/Database/Migrator.php` применяет
`001_initial.sql`, затем миграции из `sql/migrations/`, предварительно вырезая строки
`CREATE DATABASE`/`USE`. Версии и контрольные суммы пишутся в таблицу `schema_migrations`.

Достаточно **пустой БД** и пользователя с правами на неё.

> Если очень нужно импортировать вручную: удалите из начала `001_initial.sql` строки
> `CREATE DATABASE ...;` и `USE ...;` и импортируйте файл в уже выбранную базу. Тогда в
> `schema_migrations` придётся самому добавить записи `001_initial`/`002_indexes`/`003_uploads_checksum`
> с их `sha256`, иначе авто-мигратор попробует применить их повторно (это идемпотентно, но лучше не смешивать).

## 4. Доставка файлов на сервер

Ниже три способа. Выбирайте тот, который доступен: SSH-консоль (рекомендуется), `scp`/SFTP или обычный FTP.

### Способ A — Git + SSH (рекомендуется)

Репозиторий держим **вне веб-корня**, а в `public_html` раскладываем чистую сборку. Список
исключений берётся из `.gitattributes`, поэтому достаточно `git archive`.

```bash
# один раз
cd ~ && git clone https://github.com/USER/file_collection.git repo

# каждое обновление
cd ~/repo && git pull --ff-only
mkdir -p ~/public_html
git archive HEAD | tar -x -C ~/public_html
```

`git archive` не удаляет файлы, которых больше нет в релизе, поэтому иногда полезно
синхронизировать дерево с чисткой (`--delete`):

```bash
rsync -a --delete \
  --filter='P /config/config.local.php' \
  --include='/uploads/' --include='/uploads/.htaccess' --include='/uploads/.gitkeep' \
  --exclude='/uploads/*' \
  --exclude='/tests/' --exclude='/vendor/' --exclude='/build/' \
  --exclude='/.git*' --exclude='/.github/' --exclude='/.env*' \
  --exclude='/docker/' --exclude='/Dockerfile' --exclude='/docker-compose.yml' \
  --exclude='/composer.json' --exclude='/composer.lock' \
  --exclude='/phpunit.xml' --exclude='/phpstan.neon' --exclude='/infection.json5' \
  --exclude='/README.md' --exclude='/DEPLOY.md' --exclude='/AGENTS.md' \
  --exclude='/analysis.md' --exclude='/refactoring_plan.md' \
  ~/repo/ ~/public_html/
```

Пояснения: `--filter='P ...'` защищает `config/config.local.php` от удаления; правила для `uploads/`
переносят служебные `.gitkeep`/`.htaccess`, но не дают `--delete` тронуть файлы учеников
(условия проверяются по порядку, поэтому `--include` идут раньше `--exclude`).

### Способ B — `git archive` + scp/SFTP

```bash
# локально
git archive --format=tar.gz -o /tmp/opencode/fc.tar.gz HEAD
scp /tmp/opencode/fc.tar.gz USER@HOST:~/
# на сервере
mkdir -p ~/public_html && tar -xzf ~/fc.tar.gz -C ~/public_html
```

Сборка уже без `tests/`, `vendor/`, `composer.*`, `Dockerfile` и документации.

### Способ C — FTP/SFTP вручную

Распакуйте архив локально и залейте **содержимое** в `public_html` (не саму папку). Обязательно
включите в FTP-клиенте передачу скрытых файлов, иначе `.htaccess` и `.user.ini` не попадут на сервер.

## 5. Секреты: `config/config.local.php`

Файл создаётся **только на сервере** (в Git исключён через `.gitignore`):

```bash
nano ~/public_html/config/config.local.php
```

```php
<?php

declare(strict_types=1);

return [
    'DB_HOST' => 'localhost',
    'DB_NAME' => 'user_filecol',                  // как выдала панель
    'DB_USER' => 'user_filecol',
    'DB_PASS' => 'сильный-пароль-из-панели',

    // Случайный токен: php -r "echo bin2hex(random_bytes(16));" (или openssl rand -hex 16)
    'SETUP_TOKEN' => 'вставьте-случайные-32-hex',

    // '1', если сайт работает только по HTTPS
    'SESSION_COOKIE_SECURE' => '1',

    'APP_TIMEZONE' => 'Europe/Moscow',

    // Хранение данных и логов ВНЕ публичного корня (рекомендуется)
    // 'UPLOAD_DIR' => __DIR__ . '/../../fc-data/uploads/',
    // 'LOG_DIR'    => __DIR__ . '/../../fc-data/logs',
];
```

```bash
chmod 600 ~/public_html/config/config.local.php
```

`config/config.local.php` имеет приоритет над переменными окружения и значениями по умолчанию из
`config/config.php`. Если указали `UPLOAD_DIR`/`LOG_DIR` вне корня — создайте эти каталоги:

```bash
mkdir -p ~/fc-data/uploads ~/fc-data/logs
```

## 6. Каталоги и права

В релизной сборке каталоги `uploads/` и `logs/` уже присутствуют (служебные `.gitkeep`), причём
`uploads/` закрыт собственным `.htaccess`. Если вы заливали файлы вручную по FTP и каталогов нет —
создайте их:

```bash
mkdir -p ~/public_html/uploads ~/public_html/logs
chmod 755 ~/public_html/uploads ~/public_html/logs
```

Приложение создаёт `uploads/<id>/` и `logs/` само (`mkdir 0755`), но родительский каталог должен
быть доступен PHP на запись. Если файл не загружается из-за ошибки записи — попробуйте `chmod 775`
(на TimeWeb SSH-пользователь и пользователь PHP-FPM обычно совпадают).

> Не удаляйте `uploads/.htaccess` и `uploads/.gitkeep` при очистке каталога: первый закрывает
> каталог от веба, второй нужен Git. `bin/storage-audit.php` эти файлы игнорирует.

## 7. Первый запуск: авто-миграции

Откройте `https://ВАШ-ДОМЕН/index.php` — должна открыться главная (200), таблицы создаются на этом
же запросе. Проверьте в phpMyAdmin, что в таблице `schema_migrations` есть строки
`001_initial`, `002_indexes`, `003_uploads_checksum`.

Если сайт отдаёт 503 «Не удалось подготовить схему базы данных» — смотрите `logs/app.log` (или лог
ошибок хостинга). Причины почти всегда две: неверные `DB_*` в `config/config.local.php` либо у
пользователя БД нет прав `CREATE`/`ALTER`/`INDEX` на свою базу.

## 8. Первый администратор

Откройте `https://ВАШ-ДОМЕН/install.php`, введите `SETUP_TOKEN`, логин и пароль учителя
(от 8 символов). При первом входе система потребует сменить временный пароль.

После создания администратора страница установки закрывается:

- админ существует → `/install.php` отдаёт **403**;
- `SETUP_TOKEN` пуст → **404** (рекомендуется очистить токен сразу после установки).

Если есть SSH, можно вообще не открывать `install.php`:

```bash
php ~/public_html/bin/create-admin.php
```

## 9. Проверки после установки

**Запреты и статусы** (всё, кроме `index.php`, должно отдавать 403):

```
https://ДОМЕН/index.php                → 200
https://ДОМЕН/config/config.php        → 403
https://ДОМЕН/src/View.php             → 403
https://ДОМЕН/sql/001_initial.sql      → 403
https://ДОМЕН/logs/app.log             → 403
https://ДОМЕН/uploads/1/любое-имя.jpg  → 403
https://ДОМЕН/.env                     → 403
https://ДОМЕН/composer.json            → 403 (в релизе файла нет — допустимо и 404)
https://ДОМЕН/install.php              → 403 (после создания админа)
```

Список проверен на реальном Apache (`AllowOverride All`) как с включённым `mod_rewrite`, так и без
него: все пути выше отдают 403 в обоих режимах. Единственное исключение — каталог `.git`, который
закрыт только правилом `RewriteRule`; поэтому его нельзя заливать на сервер.

Если на хостинге **отключён `mod_rewrite`** (или `AllowOverride` запрещает правила), правила
`RewriteRule` из корневого `.htaccess` не применяются. На этот случай в релизе уже лежат
собственные `.htaccess` (`Require all denied`) в `config/`, `src/`, `sql/`, `bin/`, `templates/`,
`logs/`, `uploads/`, а список файлов разработки в `<FilesMatch>` работает независимо от
`mod_rewrite`. Обратите внимание: каталог `.git` защищён только правилом `RewriteRule`, поэтому
**не заливайте `.git` на сервер** (релизная сборка через `git archive` его не содержит).

Проверка, что `uploads/` закрыт, даже если файл ученика угадали по URL:

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://ДОМЕН/uploads/1/любое-имя.jpg   # ожидаем 403
```

**Функциональная проверка:**

1. Вход учителя → создание класса (`7А`) → создание ученика.
2. Вход ученика → загрузка одного файла и мультизагрузка (прогресс-бар).
3. Повторная загрузка того же файла отклоняется (сравнение по SHA-256).
4. Скачивание, докачка/перемотка (`Range`, ответ 206) и условные запросы (`ETag` → 304).
5. Удаление файла; ученик не может скачать чужой (`download.php?id=…` → отказ в правах).
6. Поиск и постраничная выдача в админ-панели (по 20 записей).

**Инфраструктура:**

- `.user.ini` реально читается: загрузите файл ~90 МБ (лимит `MAX_FILE_SIZE` — 100 МБ, `post_max_size` — 105 МБ).
  Если лимиты хостинга меньше или `.user.ini` игнорируется (Apache mod_php), задайте
  `upload_max_filesize`/`post_max_size`/`memory_limit` в панели управления.
- HTTPS-редирект работает, cookie сессии имеет флаг `Secure`, OPcache включён.
- Логи пишутся: `tail -f ~/public_html/logs/app.log` (или ваш `LOG_DIR`).
- Сверка БД и файлов на диске:

```bash
php ~/public_html/bin/storage-audit.php          # только отчёт
php ~/public_html/bin/storage-audit.php --fix    # удалить осиротевшие записи/файлы
```

## 10. Обновление версии

```bash
cd ~/repo && git pull --ff-only
git archive HEAD | tar -x -C ~/public_html      # или rsync из способа A
php ~/public_html/bin/migrate.php               # необязательно: миграции применятся и при первом запросе
```

Способы B/C: залейте изменившиеся файлы, **не затрагивая** `config/config.local.php`, `uploads/` и `logs/`.

Важно: уже применённые миграции редактировать нельзя — `Migrator` сверяет `sha256` и упадёт с
сообщением «Миграция X изменена после применения». Любое изменение схемы — только новым файлом
в `sql/migrations/`.

## 11. Резервное копирование

- **БД:** панель хостинга, `mysqldump -u USER -p DBNAME > backup.sql` или экспорт в phpMyAdmin.
- **Файлы:** каталог `uploads/` (или ваш `UPLOAD_DIR`) и `config/config.local.php`.
- Больше нигде значимых данных нет: остальное восстанавливается из Git.

## 12. Частые проблемы

| Симптом | Причина и решение |
|---|---|
| 503 «Не удалось подготовить схему БД» | неверные `DB_*`; нет расширения `pdo_mysql`; у пользователя БД нет прав на свою базу |
| `/install.php` → 404 | пустой `SETUP_TOKEN` |
| `/install.php` → 403 | администратор уже создан (нормально) |
| Файл не загружается, обрывается, «нет места» | не читается `.user.ini` (mod_php) либо лимиты хостинга — задать в панели |
| «Миграция X изменена после применения» | отредактирован применённый `.sql`; откатить правку и добавить новую миграцию |
| Каталоги `config/`, `src/`, `logs/` открываются в браузере | в релизе уже есть `.htaccess` внутри них; значит, `AllowOverride` не разрешает их чтение — включите `AllowOverride All`/`AuthConfig` или задайте запрет в панели |
| Файлы из `uploads/` доступны по прямому URL | проверьте, что `rewrite`/`AllowOverride` включены и защитный `uploads/.htaccess` на месте (шаг 9); надёжнее вынести `UPLOAD_DIR` за пределы `public_html` |
| Не грузятся стили/скрипты | недоступен `cdn.jsdelivr.net` (Bootstrap 5.3) или CSP |
| Всё отдаёт 500 без деталей | смотреть `logs/app.log` и лог ошибок хостинга; `display_errors` намеренно выключен |

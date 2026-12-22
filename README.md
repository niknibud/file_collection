# File Collection — Система сбора файлов учеников

PHP-приложение для загрузки и хранения файлов учениками с управлением через админ-панель учителя.

## Возможности

- **Два типа пользователей**: учитель (админ) и ученик
- **Классы**: ученики привязаны к классам (7А, 9Б и т.д.)
- **Учитель** создаёт учеников, видит файлы всех учеников
- **Ученик** загружает файлы и видит только свои
- **Слоистая архитектура**: front controller `index.php`, контейнер зависимостей, репозитории, сервисы и шаблоны `templates/`
- **Работает и на виртуальном хостинге**: достаточно скопировать файлы по FTP (Docker нужен только для разработки)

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
│   ├── Bootstrap.php       # Автозагрузка, заголовки безопасности, сессия, ошибки
│   ├── Container.php       # Минимальный DI-контейнер
│   ├── View.php            # Рендер шаблонов + экранирование
│   ├── Http/               # Request, Response, Csrf, Flash
│   ├── Database/           # Connection (ленивое PDO), Migrator
│   ├── Repository/         # UserRepository, ClassRepository, UploadRepository
│   ├── Service/            # AuthService, StudentService, ClassService, FileService
│   ├── Storage/            # FileStorage (пути внутри uploads/)
│   ├── Validation/         # Validator (логин, пароль, ФИО, загрузка файлов)
│   ├── Util/               # Format (размер, дата)
│   └── Controller/         # Home, Auth, Dashboard, Admin, File, Install
├── templates/
│   ├── layout.php, home.php, login.php, dashboard.php, profile.php, install.php, admin.php
│   ├── admin/              # students.php, classes.php, files.php
│   └── partials/alerts.php # Уведомления
├── assets/                 # app.css, app.js (подтверждения без inline-скриптов, CSP)
├── bin/
│   ├── migrate.php         # Применение миграций из CLI
│   ├── create-admin.php    # Создание первого администратора
│   └── storage-audit.php   # Сверка БД и файлов на диске
├── sql/
│   ├── 001_initial.sql     # Единая начальная схема БД
│   └── migrations/         # Версионированные миграции
├── docker/apache.conf      # Конфиг Apache (запрет доступа к служебным каталогам)
├── .htaccess               # Аналогичные запреты для виртуального хостинга
├── uploads/                # Файлы пользователей (в Docker — volume uploads_data)
├── Dockerfile, docker-compose.yml
├── AGENTS.md, analysis.md, refactoring_plan.md
└── README.md
```

## Развёртывание на виртуальном хостинге (TimeWeb, без Docker)

1. Скопируйте файлы проекта в корень сайта (`public_html`). Каталог `uploads/` должен быть доступен на запись PHP.
2. Создайте БД и пользователя MySQL 8, затем скопируйте `config/config.local.php.example` в `config/config.local.php` и укажите `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, случайный `SETUP_TOKEN` и `SESSION_COOKIE_SECURE=1` для HTTPS. Файл исключён из Git и `config/` закрыт от веба через `.htaccess`.
3. Откройте сайт: схема БД создастся автоматически при первом запросе (таблица `schema_migrations`).
4. Создайте учителя на странице `/install.php` (нужен `SETUP_TOKEN`) — CLI и SSH на хостинге не требуются.
5. Проверьте, что `.htaccess` применяется: `/config/config.php`, `/src/View.php`, `/sql/001_initial.sql`, `/.env` должны отдавать 403.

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

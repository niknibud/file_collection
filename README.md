# File Collection — Система сбора файлов учеников

PHP-приложение для загрузки и хранения файлов учениками с управлением через админ-панель учителя.

## Возможности

- **Два типа пользователей**: учитель (админ) и ученик
- **Классы**: ученики привязаны к классам (7А, 9Б и т.д.)
- **Учитель** создаёт учеников, видит файлы всех учеников
- **Ученик** загружает файлы и видит только свои
- **Шаблоны**: HTML вынесен в `templates/`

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

Дефолтного пароля в репозитории нет. После запуска контейнеров создайте админа вручную:

```bash
docker compose exec app php bin/create-admin.php
```

Скрипт запросит логин и пароль (минимум 8 символов) либо возьмёт их из `ADMIN_USERNAME` / `ADMIN_PASSWORD` в `.env`. При первом входе система обязательно потребует сменить временный пароль на странице профиля.

### Миграции и целостность файлов

- При старте контейнера `app` автоматически выполняется `bin/migrate.php`: применяются невыполненные SQL из `sql/migrations/`, версии учитываются в таблице `schema_migrations`. Повторный запуск идемпотентен.
- Начальная схема хранится в единственном файле `sql/001_initial.sql` и загружается MySQL только при первой инициализации volume.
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
├── config/
│   └── config.php          # Настройки (БД, файлы, расширения)
├── bin/
│   ├── migrate.php         # Авто-мигратор схемы БД
│   ├── create-admin.php    # Создание первого администратора
│   └── storage-audit.php   # Сверка БД и файлов на диске
├── docker/
│   └── apache.conf         # Конфиг Apache
├── includes/
│   ├── bootstrap.php       # Заголовки безопасности, обработчик исключений
│   ├── db.php              # PDO подключение
│   ├── auth.php            # Аутентификация, роли, CRUD учеников
│   ├── functions.php       # Классы, файлы, утилиты
│   └── view.php            # Шаблонизатор
├── sql/
│   ├── 001_initial.sql     # Единая начальная схема БД
│   └── migrations/
│       └── 002_indexes.sql # Версионированные миграции
├── templates/
│   ├── layout.php          # Основной layout
│   └── partials/
│       └── alerts.php      # Уведомления
├── uploads/                # Директория файлов (в Docker — volume uploads_data)
├── Dockerfile
├── docker-compose.yml
├── admin.php               # Админ-панель (ученики, классы, файлы)
├── dashboard.php           # Кабинет ученика
├── delete.php              # Удаление файла
├── download.php            # Скачивание файла
├── index.php               # Главная
├── login.php               # Вход
├── logout.php              # Выход
├── profile.php             # Профиль + смена пароля
├── AGENTS.md               # Инструкции для агентов и разработчиков
├── analysis.md             # Результаты анализа проекта
├── refactoring_plan.md     # План рефакторинга по фазам
└── README.md
```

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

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

### Вход по умолчанию (только для разработки)

- **Учитель**: логин `admin`, пароль `password`

> ⚠️ Это временная учётная запись с слабым паролем. При развёртывании не оставляйте её: пароль нужно сменить сразу после первого входа, а на фазе P2 план рефакторинга (`refactoring_plan.md`) предусматривает полный отказ от захардкоженного админа в SQL.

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
├── docker/
│   ├── apache.conf         # Конфиг Apache
│   └── init.sql            # Инициализация БД
├── includes/
│   ├── bootstrap.php       # Заголовки безопасности, обработчик исключений
│   ├── db.php              # PDO подключение
│   ├── auth.php            # Аутентификация, роли, CRUD учеников
│   ├── functions.php       # Классы, файлы, утилиты
│   └── view.php            # Шаблонизатор
├── templates/
│   ├── layout.php          # Основной layout
│   └── partials/
│       └── alerts.php      # Уведомления
├── sql/
│   └── schema.sql          # Схема БД
├── uploads/                # Директория файлов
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
users (id, username, password_hash, full_name, class_id, role)
  ↑
uploads (id, user_id, original_name, stored_name, file_path, file_size)
```

## Лицензия

MIT

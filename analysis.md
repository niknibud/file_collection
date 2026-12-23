# Анализ проекта File Collection

**Дата:** 2026-12-22  
**Объект:** `/home/niknibud/Projects/file_collection`  
**Стек:** PHP 8.2 (процедурный), MySQL 8.0, Apache, Bootstrap 5.3 CDN, Docker Compose  
**Объём:** ~1856 строк, 25 PHP-файлов (из них 5 — пустые заглушки шаблонов), 2 SQL-схемы, тесты и CI отсутствуют

> Примечание: родительский `AGENTS.md` описывает Python/FastAPI-проект, тогда как данный репозиторий — PHP-приложение. Инструкции из него к проекту не применимы.

---

## 1. Резюме

Проект представляет собой рабочий прототип системы сбора файлов учеников, но содержит **критические дефекты в трёх категориях**:

1. **Несколько гарантированно падающих сценариев** (получение списка учеников, создание ученика без класса, инициализация БД из `schema.sql`, вход в Docker-развёртывании).
2. **Серьёзные уязвимости безопасности**: обход CSRF-проверки пустым токеном, CSRF через GET на удаление, доступ к конфигу и исходникам напрямую через Apache, неверный пароль администратора в документации, отсутствие регенерации ID сессии.
3. **Архитектурная несогласованность**: HTML-разметка находится в корневых PHP-скриптах, а `templates/*.php` — пустые заглушки; SQL выполняется прямо в шаблонах; дублируются SQL-схемы и код доступа к файлам; отсутствуют транзакции, очистка физических файлов, тесты.

**Оценка готовности к эксплуатации:** не готова. Требуется как минимум выполнение фазы P0/P1 из [`refactoring_plan.md`](refactoring_plan.md).

### Статус исправлений

- **Фаза P0** (ветка `fix/p0-hotfix`, слита в `main`): закрыты `F-01`, `F-02`, `F-03`, `F-04`, `F-05`, `F-06`, `F-07`, `F-09`, `F-11`, `S-01`, `S-02`, `S-03`.
- **Фаза P1** (ветка `fix/p1-security`, слита в `main`): закрыты `F-08`, `S-04`–`S-11`, `D-01`–`D-07`; часть `P-02` (удаление файла в транзакции после DELETE) и `A-03` (объединение проверки прав в `findUploadForUser()`) выполнены досрочно.
- **Фаза P2** (ветка `fix/p2-db-integrity`, слита в `main`): закрыты `A-05` (единая схема `sql/001_initial.sql` + авто-миграции), `P-02`, `P-03` (удаление файлов ученика, откат при сбое INSERT, `bin/storage-audit.php`), `P-04` (индексы), удалён дефолтный пароль админа (`bin/create-admin.php` + `must_change_password`).
- **Фаза P3** (ветка `fix/p3-architecture`, слита в `main`): закрыты `A-01` (реальный шаблонизатор `src/View.php` + разметка в `templates/`), `A-02` (SQL только в `Repository/`), `A-04` (`global $pdo` удалён, ленивое PDO, DI-контейнер, front controller), остаток `S-10` (CSP без `unsafe-inline`, подтверждения через `assets/app.js`), `P-01` (`ClassRepository::getAllWithStudentCount()`), `P-05` (данные для активной вкладки админки), `A-07` в части типизации (`Format`, строгие типы, `mb_*`), `D-06` в части роутинга.
- **Фаза P4** (ветка `fix/p4-observability`): закрыты `4.1`–`4.3` досрочно в P3; в этой фазе — `4.4` (единый логгер `src/Log.php` в `logs/app.log` с ротацией и откатом в `error_log`), `4.5` (OPcache, `date.timezone=Europe/Moscow`, `session.gc_maxlifetime`, `.user.ini` для хостинга), `4.6` (корректная обработка ошибок чтения при скачивании + поддержка `Range`: 206/416, `Accept-Ranges`), защита каталога `logs/` в `.htaccess` и `docker/apache.conf`.
- **Фаза P5** (ветка `test/p5-quality`): закрыт `A-06` — `composer.json` (dev-only), PHPUnit 10 (unit, integration с отдельной тестовой БД, security с реальными HTTP-запросами), PHPStan уровень 6 без ошибок, `php -l` и CI (`.github/workflows/ci.yml`); централизованная проверка CSRF для всех POST (403), `vendor/`/`tests/` закрыты от веба. Порог покрытия 80 % и мутационное тестирование вынесены в P6.
- **Фаза P6** (ветка `feat/p6-improvements`): закрыты остаток `S-12` (клиентские ограничения `maxlength`/`pattern` + сохранение введённых значений при ошибке и список ошибок вместо склеенной строки) и UX-замечания (возврат на исходную страницу после входа, коды `ETag`/`Last-Modified`/`304` при скачивании); добавлены пагинация и поиск в списках учеников и файлов, мультизагрузка с прогрессом и дедупликация по SHA-256, покрытие ≥80 % и мутационное тестирование (Infection).
- **Остаются открытыми:** не входят в объём P6 и вынесены за его границы: аудит журнала `activity_log`, квоты на дисковое пространство, локальные ассеты вместо CDN, ролевая модель расширений.

### Сводная таблица

| ID | Уровень | Категория | Проблема | Файл |
|----|---------|-----------|----------|------|
| F-01 | Критический | Функция | `getAllStudents()` использует `query()` с плейсхолдером при отключённых эмуляциях — падает всегда | `includes/functions.php:91-98` |
| F-02 | Критический | Функция | `createStudent()` получает `''` при выборе «Без класса» → `TypeError` | `admin.php:57`, `includes/auth.php:107` |
| F-03 | Критический | Функция | `sql/schema.sql` создаёт `users` с FK на ещё не существующие `classes` | `sql/schema.sql:13-34` |
| F-04 | Критический | Функция | `docker/init.sql` не создаёт учётную запись админа → вход в Docker невозможен | `docker/init.sql`, `sql/schema.sql:52` |
| F-05 | Критический | Безопасность | Пароль админа в `schema.sql` — `password`, а не `admin`, как указано в README | `sql/schema.sql:52`, `README.md:30` |
| F-11 | Критический | Функция | `View::render()` перезаписывает `$content` заглушкой → все страницы пустые | `includes/view.php:29-37` |
| S-01 | Критический | Безопасность | Обход CSRF: `hash_equals('', '') === true`, если токен не создан | `includes/functions.php:284-288` |
| S-02 | Критический | Безопасность | Удаление классов/учеников/файлов через GET без CSRF-токена | `admin.php:40-46,83-87`, `delete.php` |
| S-03 | Критический | Безопасность | Apache отдаёт `config/`, `includes/`, `sql/`, `docker/`, `.env` напрямую | `docker/apache.conf` |
| S-04 | Высокий | Безопасность | Нет регенерации ID сессии при входе (session fixation) | `includes/auth.php:65-85` |
| S-05 | Высокий | Безопасность | Роль и данные пользователя кэшируются в сессии и не обновляются из БД | `includes/auth.php:48-60,78-82` |
| S-06 | Высокий | Безопасность | `Content-Disposition` без санитизации/кодирования имени → инъекция заголовка | `download.php:35` |
| S-07 | Высокий | Безопасность | Загрузка проверяется только по расширению из клиента; разрешён SVG | `includes/functions.php:149-192`, `config/config.php:24` |
| D-01 | Критический | Инфраструктура | Bind-mount `uploads` под владельцем хоста → запись из контейнера `www-data` невозможна | `docker-compose.yml:9`, `Dockerfile:28` |
| D-02 | Высокий | Инфраструктура | Лимиты PHP (2 МБ / 8 МБ) не согласованы с `MAX_FILE_SIZE = 100 МБ` | `config/config.php:23`, `Dockerfile` |
| A-01 | Высокий | Архитектура | «Шаблонизатор» фиктивный: весь HTML в entry-скриптах, `templates/*.php` пусты | `index.php`, `dashboard.php`, `admin.php`, `templates/` |
| P-01 | Средний | Производительность | N+1: по `COUNT(*)` на каждый класс в цикле | `admin.php:285-290` |
| P-02 | Средний | Надёжность | Удаление файла до удаления строки БД; не удаляются файлы при удалении ученика | `includes/functions.php:227-253`, `includes/auth.php:172-179` |

Полный перечень дефектов — в разделах 2–7.

---

## 2. Функциональные ошибки и баги

### F-01. `getAllStudents()` гарантированно падает
`includes/functions.php:91-98`:
```php
$stmt = $pdo->query('SELECT ... WHERE u.role = :role ...');
$stmt->execute([':role' => 'student']);
```
`PDO::query()` сразу подготавливает **и выполняет** запрос без параметров. При `PDO::ATTR_EMULATE_PREPARES => false` (`includes/db.php:13`) MySQL получает запрос с неразрешённым `:role` → `SQLSTATE[HY093]` / ошибка синтаксиса. Вследствие этого вкладка «Ученики» админ-панели (`admin.php:94`) не работает вообще.  
**Исправление:** `$stmt = $pdo->prepare($sql); $stmt->execute([':role' => 'student']);`

### F-02. Создание ученика без класса приводит к фатальной ошибке
`admin.php:57` передаёт `$_POST['class_id'] ?? null` в `createStudent(string ..., ?int $classId)` (`includes/auth.php:107`). При выборе `<option value="">— Без класса —</option>` (`admin.php:155`) приходит пустая строка `''`. В PHP 8 нечисловая строка не приводится к `int` в слабом режиме → `TypeError`, белая страница.  
**Исправление:** `$classId = ($_POST['class_id'] ?? '') !== '' ? (int) $_POST['class_id'] : null;` плюс проверка существования класса.

### F-03. `sql/schema.sql` не применяется с нуля
`sql/schema.sql:13-26` объявляет `users` с `FOREIGN KEY (class_id) REFERENCES classes(id)`, а таблица `classes` создаётся только на строке 29. На чистой БД `CREATE TABLE users` завершается ошибкой `Cannot add foreign key constraint`. Кроме того, строка 52 вставляет админа без `INSERT IGNORE` / `ON DUPLICATE KEY UPDATE`, поэтому повторный запуск падает на дубликате `username`.  
`docker/init.sql` в этом отношении порядок таблиц исправил, но рассинхронизировал схему с `sql/schema.sql` (см. A-05).

### F-04 / F-05. Администратор в Docker-развёртывании и несовпадение пароля
- `docker/init.sql` **не содержит INSERT админа**, а `sql/schema.sql` в Docker не монтируется → после `docker compose up --build` в системе нет ни одного пользователя, вход невозможен.
- Хэш `$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi` (`sql/schema.sql:52`) проверен: это bcrypt от **`password`**, а не от `admin`, хотя `README.md:30` уверяет «логин `admin`, пароль `admin`». Попытка входа с `admin/admin` всегда даёт «Неверное имя пользователя или пароль».

### F-11. Все страницы рендерят заглушку вместо контента
`includes/view.php:29-37`: после `extract($this->data)` переменная `$content` содержит сформированный HTML страницы, но следующая строка `$content = ob_get_clean();` перезаписывает её содержимым файла `templates/<view>.php` (однострочный комментарий `<!-- ... view placeholder -->`), который затем попадает в `layout.php`. В результате на всех страницах вместо интерфейса отображается только комментарий-заглушка; формы и ссылки отсутствуют. Обнаружено при smoke-тесте после фазы 0.  
**Исправление:** сохранять результат рендера view в отдельную переменную (`$viewContent`) и подставлять в layout `$content = $content ?? $viewContent;`; использовать `extract(..., EXTR_SKIP)` и `try/finally` для `ob_get_clean()`.

### F-06. Undefined array key / undefined variable warnings
- `admin.php:26,49,68` читают `$_POST['action']` без `?? ''` — warning при любом POST без поля `action`.
- `templates/partials/alerts.php:1,7,13` обращается к `$message`, `$error`, `$errors` без проверки Existence. `login.php:43` передаёт только `compact('errors')` → на странице входа два PHP Warning.
- `includes/functions.php:153-188` не проверяет структуру `$file` (наличие ключей `error`, `size`, `name`, `tmp_name`, `type`).
- `includes/auth.php:54-58` читает ключи `$_SESSION` без `??`.

### F-07. Мгновенное отбрасывание Сообщений и некорректный редирект в `logout.php`
`logout.php:9`: `header('Location: login.php?message=Вы вышли из системы.')` — не закодированные кириллица и пробелы в заголовке `Location`; при этом `login.php` **вообще не читает** `$_GET['message']`, поэтому сообщение не показывается. Аналогично передаются сообщения в `dashboard.php:34`, `delete.php:23,26`, `admin.php:32,44,60,75,85` (не `urlencode`, нет flash-once → сообщение остаётся при обновлении страницы).

### F-08. Игнорируются лимиты PHP при загрузке
`MAX_FILE_SIZE = 100 МБ` (`config/config.php:23`), но в `php:8.2-apache` по умолчанию `upload_max_filesize=2M`, `post_max_size=8M`. Файл 5 МБ даёт `UPLOAD_ERR_INI_SIZE` и общее «Ошибка загрузки файла» (`includes/functions.php:153-155`); файл >8 МБ не попадает в `$_FILES` вообще, и `dashboard.php:28` не выводит никакой ошибки.

### F-09. Потеря контекста после удаления файла админом
`delete.php:22-26` редиректит админа на `admin.php` без `?tab=files&student_id=...` — администратор возвращается на первый таб вместо списка файлов ученика.

### F-10. Некорректная навигация для администратора
`templates/layout.php:39-41` показывает пункт «Мои файлы» (`dashboard.php`) админу, хотя `dashboard.php:19-22` сразу редиректит его на `admin.php`.

---

## 3. Безопасность

### S-01. Обход CSRF пустым токеном (критический)
`includes/functions.php:284-288`:
```php
function verifyCsrfToken(string $token): bool {
    initSession();
    return hash_equals($_SESSION['csrf_token'] ?? '', $token);
}
```
Если у сессии ещё нет `csrf_token`, а злоумышленник отправляет `csrf_token=` (пустая строка), `hash_equals('', '')` возвращает `true`. Условие выполняется для всех POST-форм (вход, создание ученика/класса, смена пароля, загрузка файла).  
**Исправление:** проверять `$token !== '' && !empty($_SESSION['csrf_token']) && hash_equals(...)`; при отсутствии токена в сессии генерировать/отвергать. Дополнительно — привязать токен к сессии и ротировать после входа.

### S-02. Изменение состояния через GET без CSRF (критический)
- `admin.php:40-46` — `?action=delete_class&id=N`
- `admin.php:83-87` — `?action=delete_student&id=N`
- `delete.php` — `?id=N` (удаление файла)

Достаточно заставить админа открыть `<img src="http://.../admin.php?action=delete_student&id=2">` (или ссылку из письма) для удаления данных. В `admin.php:41` есть формальный `if (isAdmin())`, создающий ложное ощущение защиты; на самом деле проверка уже сделана на строке 11 и не имеет отношения к CSRF.  
**Исправление:** все мутирующие операции → `POST` + `verifyCsrfToken()`; `GET` только на чтение; для удаления использовать форму с кнопкой (не `<a>` + `confirm()`).

### S-03. Раскрытие конфигурации и исходников через Apache (критический)
`docker/apache.conf` запрещает доступ только к `.git` и `uploads`. При этом `DocumentRoot /var/www/html` и `Require all granted` на весь каталог → по адресам `/config/config.php`, `/includes/db.php`, `/includes/auth.php`, `/sql/schema.sql` (с хэшем админа), `/docker/init.sql`, `/README.md`, `/.env` отдаются исходники и настройки (в том числе параметры БД и структура файлов).  
**Исправление:** вынести `config/`, `includes/`, `sql/`, `docker/` за пределы DocumentRoot (например, `/var/www/app` + `public/`), либо явно запретить доступ ко всем служебным каталогам и файлам; `AllowOverride All` заменить на `AllowOverride None`.

### S-04. Session fixation и отсутствие параметров cookie
`includes/auth.php:11-18` выставляет только `cookie_httponly` и `use_only_cookies`:
- нет `session_regenerate_id(true)` при успешном входе (`loginUser()`, строки 77-82);
- нет `session.cookie_samesite` (Lax/Strict);
- нет `session.cookie_secure` для HTTPS;
- нет `session.use_strict_mode=1`;
- константа `SESSION_LIFETIME = 3600` (`config/config.php:19`) **нигде не используется** — реальный срок жизни задаётся `session.gc_maxlifetime` PHP (по умолчанию 1440 с = 24 мин), а cookie вообще без `expires` (до закрытия браузера).

### S-05. Устаревшие привилегии в сессии
`getCurrentUser()` (`includes/auth.php:48-60`) берёт `role`, `class_id`, `full_name` из `$_SESSION`, записанных один раз при логине. После удаления ученика, изменения его класса или смены пароля админом существующая сессия продолжает работать со старыми правами/данными; смена собственного пароля в `profile.php:33-36` не завершает другие сессии.  
**Исправление:** загружать пользователя из БД по `user_id` на каждый запрос (один запрос), либо хранить в сессии `user_version`/`password_hash` и инвалидировать при несовпадении.

### S-06. Инъекция в `Content-Disposition`
`download.php:35`:
```php
header('Content-Disposition: attachment; filename="' . basename($file['original_name']) . '"');
```
`basename()` не убирает `"` и `\r\n`. Имя файла, загруженное пользователем, напрямую попадает в HTTP-заголовок: кавычки ломают атрибут, CRLF в PHP 8 вызывает `ValueError` (отказ отдачи файла), в старых версиях — расщепление ответа. Кириллические имена также некорректно передаются без RFC 5987.  
**Исправление:** оставлять только безопасные символы для `filename="..."`, добавлять `filename*=UTF-8''rawurlencode($name)`, выставлять `Cache-Control: private, no-store`.

### S-07. Недостаточная проверка загружаемых файлов
`includes/functions.php:149-192` доверяет клиентским `$file['name']` и `$file['type']`:
- проверяется только расширение из `ALLOWED_EXTENSIONS` (`config/config.php:24`), в котором присутствует **`svg`** (SVG — активный XML с `<script>`; при ошибочном переключении на inline-отдачу или хранении на доступном пути → XSS);
- нет проверки MIME-типа по содержимому (`finfo_file`), сигнатур (magic bytes), размера файла по `$file['size'] >= 0`;
- `$file['type']` сохраняется в БД как `mime_type` без проверки;
- `original_name` сохраняется без очистки от управляющих символов / путь-подобных конструкций.

Плюс `download.php:28-32` и `includes/functions.php:216-219` проверяют `file_exists()` вместо `is_file()` и не ограничивают `file_path` методом `realpath()` внутри `UPLOAD_DIR` (защита от path traversal при повреждении/подмене БД).

### S-08. Брутфорс и перебор логинов
`loginUser()` (`includes/auth.php:65-85`) не ограничивает количество попыток, не хранит счётчики/блокировки, не выравнивает время ответа для несуществующего пользователя (при отсутствии пользователя `password_verify` не вызывается → по времени можно отличать существующий логин от несуществующего, несмотря на общее сообщение об ошибке).

### S-09. Слабая политика паролей и открытый ввод пароля админом
- Минимум 6 символов без требований к сложности (`includes/auth.php:116,154`, `profile.php:30`).
- `admin.php:227`: поле нового пароля ученика имеет `type="text"` — пароль виден на экране; для полей ввода пароля нужен `type="password"`.
- Отсутствует подтверждение нового пароля в форме сброса админом.

### S-10. Отсутствие HTTP-заголовков безопасности
Нет `Content-Security-Policy`, `Referrer-Policy`, `X-Frame-Options`, `Permissions-Policy`, `Cache-Control: no-store` на авторизованных страницах и при скачивании; `X-Content-Type-Options: nosniff` выставляется только в `download.php:37`.

### S-11. Утечка деталей подключения к БД
`includes/db.php:17`: `die('Ошибка подключения к базе данных: ' . htmlspecialchars($e->getMessage()))` выводит текст исключения PDO (включая имя хоста/БД) конечному пользователю; `htmlspecialchars()` здесь бесполезен (ответ не HTML-экранированный документ), логирование отсутствует. Остальные `PDOException` не перехватываются → при `display_errors=On` возможна утечка стека и SQL.

### S-12. Неполная валидация при создании пользователя/класса
`createStudent()` (`includes/auth.php:107-145`): проверка уникальности — `SELECT COUNT(*)` затем `INSERT` (race condition при параллельных запросах; `createClass()` уже корректно ловит `23000`, а `createStudent()` — нет), нет проверки существования `class_id` (ошибка FK → 500), нет валидации формата логина и длины ФИО (`VARCHAR(100)`), `strlen()` считает **байты**, а не символы UTF-8 (хотя `mbstring` установлен). Аналогично `createClass()` не валидирует длину `teacher_name` и не делает `trim()`.

**Закрыто:** серверная валидация и уникальность — `App\Validation\Validator` + `StudentService`/`ClassService` (фаза P3, ловится `23000`); в P6 добавлены клиентские ограничения (`maxlength`/`pattern` в `templates/admin/students.php`, `templates/admin/classes.php`, `templates/login.php`) и сохранение введённых значений (`$old`) при ошибке вместо потери формы.

---

## 4. Архитектура, поддерживаемость и качество кода

### A-01. Имитация шаблонизатора
`includes/view.php` требует наличие `templates/<view>.php`, но все эти файлы — однострочные заглушки (`<!-- index.php view placeholder -->`): `templates/index.php`, `login.php`, `dashboard.php`, `admin.php`, `profile.php`. Реальный HTML генерируется в корневых скриптах через `ob_start()` … `$content = ob_get_clean()`, после чего `$content` передаётся в `View::render()`, который снова подключает пустой файл и подставляет `$content` в `layout.php`. Итог: двойная буферизация, мёртвые файлы, бизнес-логика и SQL перемешаны с разметкой, нет секции контента.

### A-02. SQL и обращения к `$pdo` внутри HTML
- `dashboard.php:59-64` — запрос названия класса прямо в разметке (и бессмысленный `global $pdo;` в глобальной области видимости).
- `profile.php:71-75` — такой же запрос, причём `$pdo` неявно «протекает» из `require_once includes/functions.php`.
- `admin.php:285-290` — запрос `COUNT(*)` в цикле вывода таблицы.
- `profile.php:33-36` — `UPDATE users` выполняется прямо в entry-скрипте вместо сервисной функции.

### A-03. Дублирование кода
- Блок «получить файл с проверкой прав» скопирован в `downloadFile()` (`includes/functions.php:197-222`) и `deleteFile()` (`:227-253`).
- Проверка существования файла повторяется в `downloadFile()` и ещё раз в `download.php:30`.
- Запрос `SELECT name FROM classes WHERE id = :id` дублируется в `dashboard.php:61` и `profile.php:72`.
- `require_once __DIR__ . '/includes/view.php'; $view = new View();` повторён дважды в `login.php:32-33` и `67-68`.
- `getStudentFiles()` (`includes/functions.php:124-127`) — пустой алиас `getUserFiles()` без какой-либо проверки прав.

### A-04. Глобальное состояние и проектирование
- Все функции работают через `global $pdo`, нет DI/контейнера, классов-сервисов или репозиториев; `$pdo` подключается при каждом `require` `functions.php`, включая анонимную главную страницу (`index.php:6`), которой БД вообще не нужна.
- `View::render()` мутирует состояние объекта (`$this->data`, `$this->layout`), поэтому повторный вызов с одним объектом наследует предыдущий layout (`includes/view.php:23-38`).
- `extract($this->data)` и `extract($data)` без `EXTR_SKIP` (`includes/view.php:29,45`) позволяют перезаписать `$view`, `$content`, `$this` данными извне.
- Нет обработки исключений и `ob_end_clean()` при ошибке в шаблоне → «залипший» буфер вывода.
- `isLoggedIn()` → `initSession()` вызывается многократно на один запрос.

### A-05. Две расходящиеся SQL-схемы и нет миграций
`sql/schema.sql` и `docker/init.sql` поддерживаются вручную и уже различаются: порядок таблиц, наличие админа. Нет версионирования миграций, нет механизма обновления существующей БД.

### A-06. Отсутствие тестов, линтера и CI
**Закрыто в P5:** добавлены `composer.json` (только dev-зависимости), PHPUnit 10 (unit-, интеграционные и security-тесты), PHPStan (уровень 6), конфигурация `phpunit.xml`/`phpstan.neon` и CI `.github/workflows/ci.yml` (`php -l`, PHPStan, тесты с MySQL, сборка Docker-образа). Ранее не было ни `composer.json`, ни `php -l` в CI, ни статического анализа — любая регрессия обнаруживалась только вручную в браузере.

### A-07. Мелкие дефекты типизации и стиля
- `formatFileSize(int $bytes)` (`includes/functions.php:259-268`) делит `int` на `1024` → float, при этом параметр объявлен `int`, а `SUM(file_size)` из PDO приходит строкой (в нестрогом режиме приводится, но при больших объёмах возможна потеря точности/переполнение).
- `formatDateTime()` (`includes/functions.php:270-273`) при некорректной дате возвращает `01.01.1970`.
- `env()` (`config/config.php:7-10`) при пустой строке в переменной окружения возвращает `''`, а не `$default`; поиск в `$_SERVER` может подхватить заголовки запроса.
- `admin.php:99` `$tab` не валидируется; `admin.php:42,84` игнорируют результат `deleteClass()` / `deleteStudent()` и всегда показывают «Удалён».
- `getAllClasses()` (`includes/functions.php:16-21`) делает `SELECT *`, хотя используются только `id`, `name`, `teacher_name` и (в админке) количество учеников.

---

## 5. Производительность и целостность данных

### P-01. N+1 запросов в админ-панели
`admin.php:285-290`: на каждую строку таблицы классов выполняется отдельный `SELECT COUNT(*)`. При 30 классах — 31 запрос вместо одного. **Решение:** один запрос `SELECT c.*, COUNT(u.id) AS students_count FROM classes c LEFT JOIN users u ON ... GROUP BY c.id` в `getAllClassesWithStats()`.

### P-02. Нарушение атомарности при удалении файла
`includes/functions.php:244-250`: сначала `unlink($fullPath)`, затем `DELETE FROM uploads`. При сбое/блокировке БД запись остаётся, а файл уже исчез (и наоборот: при неудачном `unlink()` возвращается `true`, остаётся физический мусор). Нет транзакции, результат `unlink()` игнорируется.

### P-03. Утечка дискового пространства при удалении ученика и при сбое загрузки
- `users` → `uploads` имеет `ON DELETE CASCADE` (`sql/schema.sql:46`), поэтому `deleteStudent()` (`includes/auth.php:172-179`) удаляет записи о файлах, но **не удаляет физические файлы** из `uploads/<user_id>/`. Каталоги остаются на диске навсегда.
- `uploadFile()` (`includes/functions.php:174-191`) сначала делает `move_uploaded_file()`, а затем `INSERT`. При ошибке INSERT физический файл остаётся сиротой.
- Нет сверки/очистки расхождений между БД и файловой системой.

### P-04. Неоптимальные индексы
`sql/schema.sql:22` `INDEX idx_username (username)` избыточен из-за `UNIQUE` на том же поле; `idx_role` на низкокардинальном ENUM малоэффективен; для `getUserFiles()` (`ORDER BY created_at DESC` при `user_id = :user_id`) нет составного индекса `(user_id, created_at DESC)`. `file_path VARCHAR(500)` и `stored_name VARCHAR(255)` дублируют информацию.

### P-05. Ненужное подключение к БД на главной странице
`index.php:6` подключает `includes/functions.php` → `auth.php` → `db.php` → PDO, хотя страница не делает ни одного запроса; при недоступной MySQL падает даже лендинг (`die()` в `db.php:17`).

---

## 6. Инфраструктура (Docker / Apache)

| ID | Уровень | Проблема | Детали |
|----|---------|----------|--------|
| D-01 | Критический | Нет прав на запись в `uploads` | `docker-compose.yml:9` монтирует весь проект `.:/var/www/html`; каталог `uploads/` на хосте принадлежит пользователю хоста (`niknibud`, `755`), а Apache работает под `www-data` (uid 33) → `mkdir()`/`move_uploaded_file()` падают с `Permission denied`. `Dockerfile:28` `chown` перекрывается bind-mount'ом. Решение: отдельный именованный volume `uploads_data:/var/www/html/uploads`. |
| D-02 | Высокий | Лимиты PHP не согласованы | См. F-08: нужно задать `upload_max_filesize=100M`, `post_max_size=105M`, `memory_limit`, `max_execution_time` в `php.ini`/Apache. |
| D-03 | Высокий | Секреты захардкожены и открыты | `docker-compose.yml:23-27,50-51`: `root/root`, `fileuser/filepass`, порт `3306` проброшен наружу, phpMyAdmin с root-доступом на `8081`. Нет `.env.example`, секреты не переопределяются через переменные окружения. |
| D-04 | Средний | Лишние зависимости и модули | `Dockerfile:4-10` ставит `libpng-dev`, `libjpeg-dev`, `libfreetype6-dev`, но GD не устанавливается (`docker-php-ext-install pdo_mysql mbstring`) — пакеты не нужны. `a2enmod rewrite` + `AllowOverride All` не используются ни одним `.htaccess` и ослабляют конфигурацию. |
| D-05 | Средний | Незакреплённые образы | `phpmyadmin:latest` (недетерминированная сборка); `mysql:8.0` и `php:8.2-apache` без `digest`/patch-версии; нет `restart` у сервиса `app`. |
| D-06 | Низкий | `APACHE_DOCUMENT_ROOT` — no-op | `docker-compose.yml:14` передаёт переменную, которую официальный entrypoint `php:8.2-apache` не использует; DocumentRoot задан в `apache.conf`. |
| D-07 | Низкий | `variables_order = "EGPCS"` | `Dockerfile:16` включает регистра Register-порядок с приоритетом GET/POST над SERVER; при этом `env()` уже использует `getenv()` как fallback. Достаточно `$_ENV` или `getenv()`. |

---

## 7. UX, документация и мелочи

- `README.md` не описывает переменные окружения, структуру `templates/*.php`-заглушек, requirements к PHP/расширениям, процедуру смены пароля админа, запуск тестов. Инструкция «admin / admin» неверна (F-05).
- Сообщения об ошибках/успехе передаются через query string без кодирования (F-07) и не являются одноразовыми (flash).
- `admin.php:227` поле пароля `type="text"` (S-09).
- `dashboard.php:93` отображает «Максимум: 100 МБ», хотя реально сервер примет 2 МБ (F-08).
- `download.php` не поддерживает `Cache-Control`, `ETag`/`Accept-Ranges` и не логирует ошибки чтения; `readfile()` при отсутствии прав на файл выдаёт warning и пустой ответ с уже отправленными заголовками `Content-Length`.
- `login.php` не показывает сообщение о выходе и не сохраняет целевой URL (после входа всегда редирект на admin.php/dashboard.php).

---

## 8. Приоритетный список исправлений (быстрый чек-лист)

1. `includes/functions.php:91` — `query()` → `prepare()` + `execute()`.
2. `admin.php:57` — привести `class_id` к `?int` (`''` → `null`).
3. `includes/functions.php:284` — отвергать пустой CSRF-токен; перевести `delete.php` и действия `admin.php` на `POST` + CSRF.
4. `docker/apache.conf` — закрыть доступ к `config/`, `includes/`, `sql/`, `docker/`, `.env`, `.htaccess`; `AllowOverride None`.
5. `docker/init.sql` + `sql/schema.sql` — единая схема (сначала `classes`), корректный админ с **новым** паролем, синхронизация пароля с README; при необходимости параметризация через переменные окружения и принудительная смена при первом входе.
6. `docker-compose.yml` — именованный volume для `uploads`, убрать публикацию 3306 и root-доступ к phpMyAdmin, вынести секреты в `.env`.
7. `includes/auth.php` — `session_regenerate_id(true)`, `SameSite=Lax`, `Secure` (по HTTPS), `use_strict_mode`, использовать `SESSION_LIFETIME`, загружать пользователя из БД.
8. `includes/functions.php` / `download.php` — санитизация и RFC 5987 кодирование имени файла, проверка `finfo`/сигнатур, убрать `svg`, `realpath`-проверка, транзакция и очистка файлов.
9. `Dockerfile` — лимиты загрузки PHP, убрать неиспользуемые lib*-пакеты и `mod_rewrite`.
10. `admin.php` — один агрегированный запрос для_counts классов, валидация `$_POST['action']`, `type="password"` для сброса.

Подробный пошаговый план с критериями приёмки и целевой архитектурой — в [`refactoring_plan.md`](refactoring_plan.md).

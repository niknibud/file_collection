# 03. Безопасность

Безопасность в проекте — набор обязательных правил для каждой задачи. Этот документ объясняет,
как устроена защита, где она реализована и что проверять при изменениях. Полный список
запретов и требований — в [`AGENTS.md`](../AGENTS.md).

## 1. Аутентификация и сессии

### Вход (`AuthController::login` + `AuthService::login`)

1. Форма `login.php` отправляет `POST` с `csrf_token`, `username`, `password`.
2. `AuthController::login()` проверяет CSRF, читает `username`/`password`, запоминает
   `intended_url` (безопасный внутренний путь, см. `Util\Url`), вызывает
   `AuthService::login()`.
3. `AuthService::login()`:
   - проверяет блокировку в `login_attempts` по паре `(username, ip)`; если заблокировано —
     возвращает сообщение «Слишком много неудачных попыток…» и пишет `auth.locked`;
   - ищет пользователя по логину (`UserRepository::findByUsername()`);
   - **выравнивает время ответа**: если пользователя нет, всё равно выполняет
     `password_verify()` против фиктивного bcrypt-хэша (`$this->dummyHash`), чтобы по времени
     нельзя было определить существование логина;
   - при неверном входе записывает неудачную попытку (`recordFailedLogin`) и лог
     `auth.login_failed` (логин обрезается до 50 символов, пароль не логируется);
   - при успехе очищает неудачные попытки, полностью очищает `$_SESSION`, вызывает
     `session_regenerate_id(true)` (защита от session fixation), записывает данные
     пользователя в сессию и генерирует новый CSRF-токен, пишет `auth.login`.
4. При успехе:
   - если `must_change_password = 1`, flash-сообщение и редирект на `profile.php`
     (принудительная смена пароля);
   - иначе — на сохранённый `intended_url` или на `admin.php`/`dashboard.php` в зависимости
     от роли.

### Сессия

Параметры задаются в `Bootstrap::initSession()`:

- cookie: `lifetime = SESSION_LIFETIME` (по умолчанию 3600 с), `path=/`,
  `HttpOnly`, `SameSite=Lax`, `Secure` — если запрос по HTTPS **или**
  `SESSION_COOKIE_SECURE=1`;
- `session.use_only_cookies = 1` (ID сессии не принимается из URL);
- `session.use_strict_mode = 1` (сервер не принимает неинициализированные ID);
- `session.gc_maxlifetime = SESSION_LIFETIME`.

`AuthService::currentUser()` при каждом запросе:

1. Берёт `$_SESSION['user_id']`, читает пользователя из БД (`findById()`).
2. Сверяет `$_SESSION['auth_fingerprint']` с SHA-256 от
   `password_hash | role | class_id | full_name | must_change_password`.
3. При несовпадении или отсутствии пользователя вызывает `logout()` и возвращает `null`.
4. Обновляет данные в сессии (`syncSessionUser()`), удаляет `password_hash` из массива
   пользователя, приводит `must_change_password` к `bool`.

**Практические следствия:**

- изменение роли, класса, ФИО, пароля или сброс пароля ученика администратором **сразу
  инвалидирует остальные сессии** этого пользователя (у них меняется отпечаток);
- после смены своего пароля текущая сессия продолжает работать (её отпечаток обновляется),
  остальные — нет;
- устаревшие данные в `$_SESSION['role']`/`class_id` не используются для решений о доступе:
  контроллеры получают пользователя через `currentUser()`.

### Смена пароля и принудительная смена

- `AuthService::changePassword()`: минимальная длина — **8** символов при
  `must_change_password = 1` (временный пароль), иначе **6**; пароль и подтверждение должны
  совпадать; сохраняется bcrypt-хэш; флаг `must_change_password` сбрасывается; текущая сессия
  синхронизируется; лог `auth.password_changed` (без пароля).
- `mustRedirectToPasswordChange()` в `index.php` не пускает пользователя с
  `must_change_password = 1` никуда, кроме `profile`, `logout`, `login`, `install`.
- `StudentService::resetPassword()` (сброс пароля ученика админом): минимум 6 символов,
  только для роли `student`, обновляет хэш и сбрасывает флаг принудительной смены, пишет
  предупреждение `student.password_reset` (без пароля).
- `bin/create-admin.php` создаёт админа с `must_change_password = 1` (обязательная смена при
  первом входе). Веб-установка `install.php` сейчас вызывает `insertAdmin(..., false)`, то есть
  создаёт админа **без** принудительной смены — учитывайте это при изменении логики установки.

### Защита от перебора (`login_attempts`)

- Ключ — пара `(username, ip)`; IP берётся из `REMOTE_ADDR` (`Request::ip()`), без доверия
  заголовкам прокси.
- Каждая неудачная попытка увеличивает `attempts`; на 5-й попытке `locked_until` ставится
  на 15 минут вперёд.
- Пока блокировка активна, вход не проверяется и счётчик не растёт; после истечения
  блокировки следующая неудачная попытка снова приводит к блокировке.
- Успешный вход удаляет запись `(username, ip)`.
- События `auth.locked` / `auth.login_failed` пишутся в лог.

### Выход

`logout.php` → `AuthService::logout()`: логирует `auth.logout`, очищает `$_SESSION`,
удаляет cookie сессии, вызывает `session_destroy()`; затем `AuthController::logout()`
регенерирует CSRF-токен, ставит flash «Вы вышли из системы» и редиректит на `login.php`.

### Веб-установка первого админа (`install.php`)

- Если `SETUP_TOKEN` пуст → 404 («Установка отключена»).
- Если админ уже существует (`UserRepository::hasAdmin()`) → 403.
- Форма требует CSRF, `setup_token` (сравнение через `hash_equals`), валидные логин/ФИО/пароль
  (минимум 8) и совпадение паролей.
- После создания админа логируется `install.admin_created`; рекомендуется сразу очистить
  `SETUP_TOKEN` в конфиге (тогда страница станет 404).

### Политика паролей

- Логин: 3–50 символов, `[a-zA-Z0-9_.-]`.
- Пароль ученика/обычная смена: минимум 6 символов; временный пароль админа и установка: 8.
- Пароли хранятся только как bcrypt-хэш (`password_hash(PASSWORD_DEFAULT)`); сравнение —
  `password_verify()`.
- Пароль никогда не выводится в HTML (включая предпросмотр импорта) и не пишется в логи.
- В `Content-Type`/JSON ответах пароль не возвращается.

## 2. Авторизация и права доступа

- Роли: `admin` (учитель) и `student` (ученик). Роль хранится в БД.
- `AbstractController::requireLogin()` — требует вход, иначе запоминает `intended_url` (только
  для GET; `login.php`/`logout.php` не запоминаются) и редиректит на `login.php`.
  Логирует `access.redirect_to_login`.
- `AbstractController::requireAdmin()` — вызывает `requireLogin()`, затем проверяет
  `role === 'admin'`; иначе пишет `access.denied` и редиректит на `dashboard.php`.
- `DashboardController::handle()` пускает только `student` (админа редиректит на `admin.php`).
- **Доступ к файлам проверяется в репозитории на каждом запросе**:
  `UploadRepository::findForUser($fileId, $userId, $role)`:
  - для `admin` — `WHERE up.id = :id` (любой файл);
  - для остальных — `WHERE up.id = :id AND up.user_id = :user_id`.
  Скачивание и удаление используют этот метод; подмена `id` в URL не даёт доступа к чужому
  файлу.
- `UploadRepository::getForUser()`/`countForUser()` для ученика всегда добавляют
  `up.user_id = :user_id`; админ может фильтровать по `student_id`.
- UI-ссылки и скрытые поля — только удобство; решение о доступе принимается на сервере.
- Импорт учеников доступен только через `AdminController` (после `requireAdmin()`).

## 3. CSRF

- Токен хранится в `$_SESSION['csrf_token']` (64 hex-символа, `random_bytes(32)`).
- В `AbstractController::requireCsrf()`:
  - токен берётся из `POST`-поля `csrf_token`;
  - `Csrf::verify()` отклоняет пустой токен, отсутствующий токен в сессии и несовпадение
    (`hash_equals`);
  - при ошибке пишется `csrf.rejected` и отдаётся страница **403** «Запрос отклонён».
- Токен регенерируется после входа (`AuthService::login()`) и выхода
  (`AuthController::logout()`).
- Все мутирующие операции — только `POST` с `csrf_token`:
  - `AuthController::login()`, `AuthController::profile()`;
  - `DashboardController::handle()` (загрузка файлов, в т.ч. XHR);
  - `AdminController::handleAction()` (все действия админки: классы, ученики, импорт);
  - `FileController::delete()` (сначала проверяется `isPost()`, затем CSRF; GET на
    `delete.php` ничего не удаляет, а ставит flash-ошибку);
  - `InstallController::handle()`.
- Формы содержат `<input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">`.
- Дополнительно подтверждение импорта проверяет `import_token` из предпросмотра через
  `hash_equals` — он привязан к сессии администратора и имеет TTL (см. ниже).
- Никаких изменений состояния через GET. Исключение — `logout.php` (выход по GET-ссылке не
  является критичной мутацией, но при развитии лучше не добавлять новых GET-мутаций).

## 4. XSS и экранирование вывода

- В шаблонах всё, что может содержать пользовательские данные, выводится через
  `$e(...)` (`View::e()` = `htmlspecialchars((string)($value ?? ''),
  ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`). Это касается и текста, и значений атрибутов
  (`value="..."`, `data-confirm="..."`, `href="..."` с числовыми ID и т.п.).
- Не используйте `<?= $var ?>` без `$e()` и не собирайте HTML конкатенацией в контроллерах.
- JSON-ответы (XHR-загрузка) формируются `Response::json()` с `json_encode(...,
  JSON_UNESCAPED_UNICODE)`, а JS выводит ошибки через `alert()`/текст, не вставляя HTML.
- **CSP** в `Bootstrap::init()`:
  `default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self'
  'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data:; object-src 'none';
  base-uri 'self'; frame-ancestors 'none'`.
  Скрипты только внешние (`assets/app.js`, Bootstrap с CDN), **без inline-скриптов и
  inline-обработчиков** (`onclick`, `onchange` и т.п.). Поведение подключается через
  `data-confirm` (подтверждение удаления) и `data-upload` (XHR-загрузка с прогрессом) в
  `assets/app.js`. `'unsafe-inline'` в `style-src` допущен из-за inline-стилей Bootstrap/
  прогресс-бара.
- При добавлении новой страницы/формы проверьте, что введённые пользователем значения
  экранируются при повторном показе (в т.ч. после ошибки валидации — `$old`).

## 5. Загружаемые файлы

### Валидация (`Validator::uploadedFile`)

Проверяется **по содержимому**, а не только по имени:

1. Структура элемента `$_FILES` (`error`, `name`, `size`, `tmp_name`) и код ошибки PHP
   (`UPLOAD_ERR_*`) с понятным сообщением.
2. Размер: `0 < size <= MAX_FILE_SIZE` (100 МБ); лимиты PHP (`upload_max_filesize`,
   `post_max_size`) должны быть согласованы (`.user.ini`/Dockerfile).
3. Имя: `Validator::sanitizeOriginalName()` — нормализация слэшей, `basename()`, удаление
   управляющих символов, `trim`, запрет пустого/`.`/`..`, обрезка до 200 символов.
4. Расширение (в нижнем регистре) должно входить в `ALLOWED_EXTENSIONS` (`config/config.php`).
   **SVG запрещён.** Список разрешённых типов: `pdf, doc, docx, xls, xlsx, ppt, pptx, txt,
   csv, zip, rar, 7z, jpg, jpeg, png, gif, bmp, mp3, mp4, avi, mov, wmv`.
5. MIME определяется `finfo(FILEINFO_MIME_TYPE)` по `tmp_name` и должен входить в
   `ALLOWED_MIME_TYPES[$extension]`. Клиентскому `$_FILES['type']` не доверяем; в БД
   сохраняется определённый `finfo` MIME.
6. Для изображений (`jpg/jpeg/png/gif/bmp`) дополнительно `getimagesize()` — повреждённые
   изображения отклоняются.

### Хранение

- `FileStorage::moveUploadedFile()` сохраняет файл под случайным именем
  `<32 hex>.<extension>` в `UPLOAD_DIR/<user_id>/`; исходное имя остаётся только в БД
  (`original_name`) и в `Content-Disposition` при скачивании.
- Каталог `uploads/` закрыт от прямого веб-доступа: в Docker — `docker/apache.conf`
  (`<Directory /var/www/html/uploads> Require all denied`), на хостинге — `.htaccess` в
  корне и `uploads/.htaccess`. Отдавать файлы можно только через `download.php`.
- На хостинге рекомендуется вынести `UPLOAD_DIR` за пределы `public_html` (см. `DEPLOY.md`).
- `FileStorage::resolve($relativePath)` проверяет, что `realpath()` результата находится
  строго внутри `UPLOAD_DIR` и это файл — защита от `../` и подмены пути.

### Скачивание (`Response::download` и `FileController::download`)

1. `FileController::download()` требует вход, берёт `id` из GET, вызывает
   `FileService::forDownload()` (проверка прав + `realpath`). При отказе пишет
   `file.download_denied` и редиректит в личный кабинет/админку.
2. Заголовки:
   - `Content-Type: application/octet-stream` (браузер не интерпретирует файл);
   - `Content-Disposition: attachment; filename="<ASCII>"; filename*=UTF-8''<rawurlencode>`
     — безопасное ASCII-имя (кавычки, `\`, `;`, CR/LF заменяются на `_`) + RFC 5987 для
     кириллицы;
   - `X-Content-Type-Options: nosniff`, `Cache-Control: private, max-age=0, must-revalidate`,
     `Referrer-Policy: no-referrer`, `Accept-Ranges: bytes`.
3. Условные запросы: отдаются `ETag` (MD5 от размера и mtime) и `Last-Modified`; при
   совпадении `If-None-Match` с ETag (или `*`) возвращается `304`. `If-Modified-Since` не
   обрабатывается — это известное ограничение.
4. `Range`: поддерживается одиночный диапазон `bytes=start-end`, `bytes=start-`,
   `bytes=-suffix`; ответ `206` с `Content-Range`/`Content-Length` и потоковой отдачей
   чанками по 8 КБ; неудовлетворимый диапазон — `416` с `Content-Range: bytes */total`;
   multipart-диапазоны не поддерживаются (игнорируются — файл отдаётся целиком).
5. Ошибки чтения/`fseek` логируются (`file.read_failed`, `file.seek_failed`).

### Дубликаты и аудит

- При загрузке считается SHA-256 содержимого; повторная загрузка файла с тем же хэшем тем же
  учеником отклоняется (`uploads.checksum`, лог `upload.duplicate`).
- Отклонённые загрузки логируются `upload.rejected` (имя, ошибки; содержимое не пишется).
- При сбое удаления физического файла или расхождении БД/диск используйте
  `bin/storage-audit.php` (см. [07-operations.md](07-operations.md)).

## 6. Безопасность импорта CSV/XLSX

Импорт — операция, разбирающая недоверенный файл, поэтому в нём несколько уровней защиты:

- **Доступ**: только `AdminController` (роль `admin`), CSRF на обеих формах.
- **Файл** (`Validator::importFile`): размер `0 < size <= IMPORT_MAX_FILE_SIZE` (2 МБ),
  только расширения `csv`/`xlsx`, проверка MIME через `finfo` (для xlsx допускаются
  `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, `application/zip`,
  `application/x-zip-compressed`), сигнатура ZIP `PK\x03\x04` для `.xlsx`, запрет NUL-байтов
  в CSV (кроме UTF-16 с BOM).
- **Ограничение объёма**: не более `IMPORT_MAX_ROWS` (1000) строк данных; при превышении —
  `ImportException`.
- **ZIP/XLSX** (`ZipReader` работает без `ext-zip`, на `zlib`):
  - только методы хранения (0) и deflate (8); ZIP64 и шифрование не поддерживаются;
  - лимиты: не более 2000 записей, 10 МБ на распакованную запись, 30 МБ суммарно — защита
    от zip-бомб;
  - проверка границ смещений/размеров, CRC32 после распаковки;
  - имена с `\0` пропускаются;
  - XML читается `DOMDocument` с `LIBXML_NONET | LIBXML_COMPACT`; документы с `<!DOCTYPE`
    отклоняются до парсинга (защита от XXE/расширений); ошибки libxml подавляются локально.
- **Пароли**:
  - берутся только из файла (колонка «Пароль» обязательна); строки без пароля/с коротким
    паролем отклоняются;
  - **сразу** преобразуются в bcrypt-хэш в `StudentImportService::preview()`;
  - открытый пароль не сохраняется в сессии, не возвращается в представление, не пишется в
    логи (в `ImportSession` хранятся только `password_hash` строк предпросмотра; отчёт их не
    содержит);
  - в HTML предпросмотра/отчёта пароль не выводится (проверяется security-тестом).
- **Предпросмотр** (`ImportSession`):
  - хранится в сессии администратора под ключом `student_import_preview` вместе со случайным
    `token` (64 hex), `user_id` владельца и `created_at`;
  - TTL — `IMPORT_PREVIEW_TTL` (900 секунд = 15 минут); просроченный или чужой предпросмотр
    удаляется и не возвращается;
  - подтверждение требует CSRF + `import_token`, сравниваемый с токеном предпросмотра через
    `hash_equals`; одноразовость обеспечивается очисткой предпросмотра после импорта/отмены;
  - при подтверждении заново проверяются класс, структура предпросмотра, наличие хэша пароля
    и дубликаты логинов в БД — защита от изменений между шагами.
- **Транзакция**: валидные строки вставляются одной транзакцией; неожиданная ошибка БД
  откатывает весь импорт; конфликтные строки (дубликаты) пропускаются и попадают в отчёт.
- **Логи**: пишутся только `students.imported` (class_id, counts), `students.import_rejected`
  (class_id, имя файла, причина) и `students.import_failed`; содержимое строк и пароли не
  логируются.

## 7. Веб-сервер, секреты и релиз

- В Docker запреты заданы в `docker/apache.conf`: закрыты `.git`, `config/`, `includes/`,
  `sql/`, `docker/`, `templates/`, `bin/`, `src/`, `logs/`, `vendor/`, `tests/`, `uploads/`,
  `docs/`; скрытые файлы (`.env`, `.htaccess` и т.п.) запрещены `<FilesMatch "^\.">`.
- На виртуальном хостинге:
  - корневой `.htaccess` запрещает скрытые файлы/каталоги и внутренние каталоги (через
    `mod_rewrite`, если он включён) и файлы разработки/документацию через `<FilesMatch>`;
  - в каждом служебном каталоге (`config/`, `src/`, `sql/`, `bin/`, `templates/`, `logs/`,
    `uploads/`, `docs/`) лежит собственный `.htaccess` с `Require all denied` — работает даже
    при отключённом `mod_rewrite`;
  - помните: `.git` защищён только правилом `RewriteRule`, поэтому **не заливайте `.git`** на
    сервер (релизная сборка `git archive` его не содержит).
- Секреты:
  - Docker: `.env` (не коммитится), значения прокидываются в контейнер через
    `docker-compose.yml`;
  - хостинг: `config/config.local.php` (не коммитится, права `600`, создаётся только на
    сервере); его значения имеют приоритет над ENV и дефолтами `config/config.php`;
  - в репозитории только `.env.example` и `config/config.local.php.example` с заглушками;
  - `SETUP_TOKEN` по умолчанию пустой — веб-установка отключена; после установки админа
    токен нужно очистить;
  - дефолтного пароля администратора в репозитории нет.
- Релизная сборка для хостинга: `git archive HEAD` с правилами `.gitattributes`
  (`export-ignore` исключает `tests/`, `vendor/`, `docker/`, `Dockerfile`,
  `docker-compose.yml`, `composer.*`, конфиги тестов/анализа, документацию и `docs/`).
  Подробности — в [`DEPLOY.md`](../DEPLOY.md).
- Заголовки безопасности и сокрытие ошибок:
  - `Bootstrap::init()` выставляет `X-Content-Type-Options: nosniff`,
    `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`,
    `Permissions-Policy`, CSP и `Cache-Control: private, no-store, max-age=0`;
  - `display_errors=0`, `log_errors=1` в вебе; пользователю не показываются сообщения PDO,
    пути и стек вызовов;
  - `Response::errorPage()` экранирует заголовок и текст.

## 8. Логи и персональные данные

- Логи пишутся через `App\Log` в `logs/app.log` (каталог закрыт от веба и не коммитится).
- В лог попадают: IP, метод, URI, ID пользователя из сессии, имя логина при неудачном входе,
  имена файлов, ID, размеры, классы, причины отказов. **Не попадают**: пароли (открытые и
  хэши), CSRF-токены, `import_token`, содержимое файлов, персональные данные сверх
  необходимого (ФИО в логах импорта/учеников не пишется, логин при входе обрезается).
- Если добавляете логирование, проверяйте, что в контекст не попадут секреты/токены/пароли.
- При недоступности каталога логов логгер откатывается в `error_log()` (stderr в Docker,
  журнал ошибок хостинга); подробности — в [07-operations.md](07-operations.md).

## 9. Чек-лист безопасности для любой задачи

Перед коммитом изменений с новым функционалом или исправлением проверьте:

- [ ] Новый маршрут/действие требует вход и, если нужно, роль (`requireLogin()`/
      `requireAdmin()`); проверка прав выполняется на сервере.
- [ ] Любая мутирующая операция — `POST`, вызывает `requireCsrf()`, есть скрытое поле
      `csrf_token` в форме; GET ничего не меняет.
- [ ] Доступ к файлам/объектам проверяет владельца (для ученика) или роль (админ) на каждом
      запросе, а не только в UI.
- [ ] Весь вывод в шаблонах идёт через `$e()`; новые JS-обработчики не inline, а в
      `assets/app.js` через `data-*`; CSP не ослаблен.
- [ ] SQL — только prepared statements; пользовательский ввод не конкатенируется; `LIMIT`/
      `OFFSET` привязаны как `PDO::PARAM_INT`; `LIKE` экранирует `%`, `_`, `\`.
- [ ] Загружаемые файлы проверяются по размеру, расширению, MIME (`finfo`) и сигнатурам;
      имя санитизируется; путь проверяется через `realpath()` внутри `UPLOAD_DIR`.
- [ ] Новые файлы/данные не отдаются напрямую веб-сервером; секреты не попадают в код, Git,
      HTML, логи и сообщения об ошибках.
- [ ] Пароли хешируются (`password_hash`/`password_verify`); в сессии/логах/HTML нет открытых
      паролей и токенов.
- [ ] Ожидаемые ошибки показываются пользователю по-русски без деталей БД/стека; неожиданные
      логируются через `Log::exception`/`Log::error`.
- [ ] Добавлен/обновлён тест (для исправления безопасности — в `tests/Security/`).
- [ ] Обновлены `docs/` и при необходимости `README.md`/`DEPLOY.md`.

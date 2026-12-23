<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Repository\ClassRepository;
use App\Repository\UploadRepository;
use App\Repository\UserRepository;
use App\Service\ClassService;
use App\Service\StudentService;
use Tests\AppTestCase;
use Tests\Support\HttpClient;

/**
 * Тесты через реальный веб-сервер (php -S) и ext-curl (P5.4):
 * регрессии на уязвимости и сквозные проверки обычных сценариев.
 *
 * @phpstan-type Client HttpClient
 */
final class HttpSecurityTest extends AppTestCase
{
    private static ?string $baseUrl = null;
    /** @var resource|null */
    private static $server = null;

    public static function setUpBeforeClass(): void
    {
        $port = self::freePort();
        self::$baseUrl = 'http://127.0.0.1:' . $port;
        $logFile = sys_get_temp_dir() . '/fc_php_server.log';

        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', BASE_DIR],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $logFile, 'a'],
                2 => ['file', $logFile, 'a'],
            ],
            $pipes,
            BASE_DIR
        );
        if (!is_resource($process)) {
            self::fail('Не удалось запустить встроенный сервер PHP');
        }
        self::$server = $process;
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        self::waitForServer(self::$baseUrl . '/index.php');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        self::$server = null;
        self::$baseUrl = null;
    }

    protected function setUp(): void
    {
        $this->requireDatabase();
    }

    public function testPublicPageSendsSecurityHeaders(): void
    {
        $response = (new HttpClient(self::$baseUrl))->get('/index.php');

        self::assertSame(200, $response->status);
        self::assertSame('nosniff', $response->header('x-content-type-options'));
        self::assertSame('DENY', $response->header('x-frame-options'));

        $csp = (string) $response->header('content-security-policy');
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertSame(1, preg_match('/script-src([^;]*)/', $csp, $matches));
        self::assertStringNotContainsString("'unsafe-inline'", $matches[1]);
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $client = new HttpClient(self::$baseUrl);
        self::assertSame(200, $client->get('/login.php')->status);

        $missing = $client->post('/login.php', ['username' => 'teacher', 'password' => 'Password1']);
        self::assertSame(403, $missing->status);

        $tampered = $client->post('/login.php', [
            'csrf_token' => str_repeat('0', 64),
            'username'   => 'teacher',
            'password'   => 'Password1',
        ]);
        self::assertSame(403, $tampered->status);
    }

    public function testSessionIdRegeneratesOnLogin(): void
    {
        $this->seedAdmin();

        $client = new HttpClient(self::$baseUrl);
        self::assertSame(200, $client->get('/login.php')->status);
        $before = $client->sessionId();
        self::assertNotNull($before);

        $this->login($client, 'teacher', 'Password1');

        $after = $client->sessionId();
        self::assertNotNull($after);
        self::assertNotSame($before, $after, 'ID сессии должен меняться при входе');
    }

    public function testGetRequestCannotDeleteFile(): void
    {
        $studentId = $this->seedStudent('student1');
        $file = $this->seedFile($studentId, 'note.txt', 'hello');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'student1', 'Password1');

        $response = $client->get('/delete.php?id=' . $file['id']);

        self::assertSame(302, $response->status);
        self::assertNotNull($this->uploads()->findForUser($file['id'], $studentId, 'student'));
        self::assertFileExists($file['absolute']);
    }

    public function testStudentCannotDownloadForeignFile(): void
    {
        $ownerId = $this->seedStudent('owner');
        $this->seedStudent('other');
        $file = $this->seedFile($ownerId, 'secret.txt', 'top secret');

        $other = new HttpClient(self::$baseUrl);
        $this->login($other, 'other', 'Password1');
        $denied = $other->get('/download.php?id=' . $file['id']);

        self::assertSame(302, $denied->status);
        self::assertStringNotContainsString('top secret', $denied->body);

        $owner = new HttpClient(self::$baseUrl);
        $this->login($owner, 'owner', 'Password1');
        $allowed = $owner->get('/download.php?id=' . $file['id']);

        self::assertSame(200, $allowed->status);
        self::assertSame('top secret', $allowed->body);
    }

    public function testDownloadHeadersAreHardened(): void
    {
        $studentId = $this->seedStudent('student1');
        $file = $this->seedFile($studentId, "weird\";name.txt", 'data');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'student1', 'Password1');
        $response = $client->get('/download.php?id=' . $file['id']);

        self::assertSame(200, $response->status);
        $disposition = (string) $response->header('content-disposition');
        self::assertStringContainsString('attachment', $disposition);
        self::assertStringContainsString("filename*=UTF-8''", $disposition);
        self::assertStringNotContainsString("\r", $disposition);
        self::assertStringNotContainsString("\n", $disposition);
        self::assertSame('nosniff', $response->header('x-content-type-options'));
    }

    public function testUploadRejectsPhpDisguisedAsJpgOverHttp(): void
    {
        $studentId = $this->seedStudent('student1');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'student1', 'Password1');
        $token = $client->csrfToken('/dashboard.php');

        $path = sys_get_temp_dir() . '/note_' . bin2hex(random_bytes(4)) . '.jpg';
        file_put_contents($path, "<?php echo 'pwned'; ?>");

        $response = $client->postMultipart('/dashboard.php', ['csrf_token' => $token], ['file' => $path]);
        unlink($path);

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Содержимое файла не соответствует', $response->body);
        self::assertSame(0, $this->uploads()->getStats($studentId)['file_count']);
    }

    public function testAdminPageRequiresAuthentication(): void
    {
        $anonymous = (new HttpClient(self::$baseUrl))->get('/admin.php');
        self::assertSame(302, $anonymous->status);
        self::assertStringContainsString('login.php', (string) $anonymous->header('location'));

        $this->seedAdmin();
        $studentId = $this->seedStudent('student1');
        self::assertGreaterThan(0, $studentId);

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'student1', 'Password1');
        $forbidden = $client->get('/admin.php');

        self::assertSame(302, $forbidden->status);
        self::assertStringContainsString('dashboard.php', (string) $forbidden->header('location'));
    }

    public function testInstallPageIsDisabledWithoutToken(): void
    {
        $response = (new HttpClient(self::$baseUrl))->get('/install.php');

        self::assertSame(404, $response->status);
    }

    public function testDashboardUploadWithoutCsrfIsRejected(): void
    {
        $this->seedStudent('student1');

        $client = new HttpClient(self::$baseUrl);
        $token = $client->csrfToken('/login.php');
        self::assertSame(302, $client->post('/login.php', [
            'csrf_token' => $token,
            'username'   => 'student1',
            'password'   => 'Password1',
        ])->status);

        $path = sys_get_temp_dir() . '/note_' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($path, "data\n");
        $response = $client->postMultipart('/dashboard.php', [], ['file' => $path]);
        unlink($path);

        self::assertSame(403, $response->status);
    }

    public function testAdminCreatesClassAndStudentOverHttp(): void
    {
        $this->seedAdmin();

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'teacher', 'Password1');

        $classToken = $client->csrfToken('/admin.php?tab=classes');
        $created = $client->post('/admin.php?tab=classes', [
            'csrf_token'   => $classToken,
            'action'       => 'create_class',
            'class_name'   => '9В',
            'teacher_name' => 'Петрова А. И.',
        ]);
        self::assertSame(302, $created->status);
        self::assertStringContainsString('tab=classes', (string) $created->header('location'));

        $classes = $this->classes()->getAll();
        self::assertCount(1, $classes);
        $classId = (int) $classes[0]['id'];

        $studentToken = $client->csrfToken('/admin.php?tab=students');
        $student = $client->post('/admin.php?tab=students', [
            'csrf_token' => $studentToken,
            'action'     => 'create_student',
            'username'   => 'http_student',
            'password'   => 'Password1',
            'full_name'  => 'HTTP Ученик',
            'class_id'   => (string) $classId,
        ]);
        self::assertSame(302, $student->status);
        self::assertStringContainsString('tab=students', (string) $student->header('location'));

        $createdStudent = $this->users()->findByUsername('http_student');
        self::assertNotNull($createdStudent);
        self::assertSame('student', $createdStudent['role']);
        self::assertSame($classId, (int) $createdStudent['class_id']);
    }

    public function testStudentUploadsDownloadsAndDeletesOwnFileOverHttp(): void
    {
        $studentId = $this->seedStudent('http_stu');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'http_stu', 'Password1');

        $token = $client->csrfToken('/dashboard.php');
        $path = sys_get_temp_dir() . '/http_note_' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($path, "hello from http\n");

        $upload = $client->postMultipart('/dashboard.php', ['csrf_token' => $token], ['file' => $path]);
        unlink($path);
        self::assertSame(302, $upload->status, 'Успешная загрузка должна редиректить на dashboard.php');
        self::assertSame(1, $this->uploads()->getStats($studentId)['file_count']);

        $files = $this->uploads()->getForUser($studentId, 'student');
        self::assertCount(1, $files);
        $fileId = (int) $files[0]['id'];

        $download = $client->get('/download.php?id=' . $fileId);
        self::assertSame(200, $download->status);
        self::assertSame("hello from http\n", $download->body);

        $delete = $client->post('/delete.php', [
            'csrf_token' => $client->csrfToken('/dashboard.php'),
            'id'         => (string) $fileId,
        ]);
        self::assertSame(302, $delete->status);
        self::assertSame(0, $this->uploads()->getStats($studentId)['file_count']);
    }

    public function testLoginRedirectsBackToIntendedPage(): void
    {
        $this->seedAdmin();

        $client = new HttpClient(self::$baseUrl);
        // Доступ к защищённой странице без входа запоминает целевой URL
        $guard = $client->get('/admin.php?tab=classes');
        self::assertSame(302, $guard->status);
        self::assertStringContainsString('login.php', (string) $guard->header('location'));

        $token = $client->csrfToken('/login.php');
        $login = $client->post('/login.php', [
            'csrf_token' => $token,
            'username'   => 'teacher',
            'password'   => 'Password1',
        ]);

        self::assertSame(302, $login->status);
        self::assertSame('/admin.php?tab=classes', $login->header('location'));
    }

    public function testDownloadSupportsConditionalRequest(): void
    {
        $studentId = $this->seedStudent('etag_student');
        $file = $this->seedFile($studentId, 'doc.txt', 'body');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'etag_student', 'Password1');

        $first = $client->get('/download.php?id=' . $file['id']);
        self::assertSame(200, $first->status);
        $etag = $first->header('etag');
        self::assertNotNull($etag, 'Ответ должен содержать ETag');
        self::assertSame('body', $first->body);

        $second = $client->get('/download.php?id=' . $file['id'], ['If-None-Match' => $etag]);
        self::assertSame(304, $second->status);
        self::assertSame('', $second->body);
    }

    public function testUploadsMultipleFilesAtOnce(): void
    {
        $studentId = $this->seedStudent('multi_stu');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'multi_stu', 'Password1');

        $first = self::tempFile("alpha\n");
        $second = self::tempFile("beta\n");
        $response = $client->postMultipart('/dashboard.php', ['csrf_token' => $client->csrfToken('/dashboard.php')], [
            'files[0]' => $first,
            'files[1]' => $second,
        ]);
        unlink($first);
        unlink($second);

        self::assertSame(302, $response->status);
        self::assertSame(2, $this->uploads()->getStats($studentId)['file_count']);
    }

    public function testDuplicateUploadIsSkipped(): void
    {
        $studentId = $this->seedStudent('dup_stu');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'dup_stu', 'Password1');

        $path = self::tempFile("same content\n");
        $first = $client->postMultipart('/dashboard.php', ['csrf_token' => $client->csrfToken('/dashboard.php')], ['file' => $path]);
        self::assertSame(302, $first->status);

        $second = $client->postMultipart('/dashboard.php', ['csrf_token' => $client->csrfToken('/dashboard.php')], ['file' => $path]);
        unlink($path);

        self::assertSame(200, $second->status);
        self::assertStringContainsString('дубликат', $second->body);
        self::assertSame(1, $this->uploads()->getStats($studentId)['file_count']);
    }

    public function testUploadReturnsJsonForXhr(): void
    {
        $studentId = $this->seedStudent('xhr_stu');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'xhr_stu', 'Password1');

        $path = self::tempFile("xhr body\n");
        $response = $client->postMultipart(
            '/dashboard.php',
            ['csrf_token' => $client->csrfToken('/dashboard.php')],
            ['file' => $path],
            ['X-Requested-With' => 'XMLHttpRequest']
        );
        unlink($path);

        self::assertSame(200, $response->status);
        self::assertStringContainsString('application/json', (string) $response->header('content-type'));
        $data = json_decode($response->body, true);
        self::assertIsArray($data);
        self::assertTrue($data['success']);
        self::assertSame(1, $data['uploaded']);
        self::assertSame(1, $this->uploads()->getStats($studentId)['file_count']);
    }

    public function testAdminImportsStudentsFromCsvWithPreviewOverHttp(): void
    {
        $this->seedAdmin();
        $classId = $this->seedClass('7А');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'teacher', 'Password1');

        $path = sys_get_temp_dir() . '/fc_import_' . bin2hex(random_bytes(4)) . '.csv';
        file_put_contents($path, "Логин;ФИО;Пароль\nivan;Иванов Иван;SecretPass1\nab;;bad\n");
        $preview = $client->postMultipart('/admin.php?tab=students', [
            'csrf_token'      => $client->csrfToken('/admin.php?tab=students'),
            'action'          => 'import_preview',
            'import_class_id' => (string) $classId,
        ], ['import_file' => $path]);
        unlink($path);

        self::assertSame(302, $preview->status);
        self::assertStringContainsString('admin.php?tab=students', (string) $preview->header('location'));

        $page = $client->get('/admin.php?tab=students');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Предпросмотр импорта', $page->body);
        self::assertStringContainsString('ivan', $page->body);
        self::assertStringContainsString('Иванов Иван', $page->body);
        self::assertStringContainsString('Готов', $page->body);
        self::assertStringContainsString('Пропуск', $page->body);
        self::assertStringNotContainsString('SecretPass1', $page->body);
        self::assertSame(1, preg_match('/name="import_token" value="([0-9a-f]+)"/', $page->body, $matches));
        $importToken = $matches[1];

        $confirm = $client->post('/admin.php?tab=students', [
            'csrf_token'   => $client->csrfToken('/admin.php?tab=students'),
            'action'       => 'import_confirm',
            'import_token' => $importToken,
        ]);
        self::assertSame(302, $confirm->status);

        $reportPage = $client->get('/admin.php?tab=students');
        self::assertStringContainsString('Результат импорта', $reportPage->body);
        self::assertStringContainsString('Импорт завершён: добавлено 1, пропущено 1.', $reportPage->body);
        self::assertStringContainsString('Пароль: минимум 6 символов.', $reportPage->body);
        self::assertStringNotContainsString('SecretPass1', $reportPage->body);

        // Отчёт одноразовый и не показывается повторно
        $after = $client->get('/admin.php?tab=students');
        self::assertStringNotContainsString('Результат импорта', $after->body);

        $student = $this->users()->findByUsername('ivan');
        self::assertNotNull($student);
        self::assertSame('student', $student['role']);
        self::assertSame($classId, (int) $student['class_id']);
        self::assertTrue(password_verify('SecretPass1', (string) $student['password_hash']));
        self::assertNull($this->users()->findByUsername('ab'));
    }

    public function testImportRequiresCsrfAndValidPreviewToken(): void
    {
        $this->seedAdmin();
        $classId = $this->seedClass('7А');

        $client = new HttpClient(self::$baseUrl);
        $this->login($client, 'teacher', 'Password1');

        $path = sys_get_temp_dir() . '/fc_import_' . bin2hex(random_bytes(4)) . '.csv';
        file_put_contents($path, "Логин;ФИО;Пароль\nivan;Иванов;SecretPass1\n");
        $noCsrf = $client->postMultipart('/admin.php?tab=students', [
            'action'          => 'import_preview',
            'import_class_id' => (string) $classId,
        ], ['import_file' => $path]);
        unlink($path);

        self::assertSame(403, $noCsrf->status);
        self::assertSame([], $this->users()->getAllStudents());

        $confirm = $client->post('/admin.php?tab=students', [
            'csrf_token'   => $client->csrfToken('/admin.php?tab=students'),
            'action'       => 'import_confirm',
            'import_token' => str_repeat('0', 64),
        ]);
        self::assertSame(200, $confirm->status);
        self::assertStringContainsString('Предпросмотр импорта устарел', $confirm->body);
        self::assertSame([], $this->users()->getAllStudents());
    }

    private function seedClass(string $name): int
    {
        self::assertTrue($this->container()->get(ClassService::class)->create($name, null)['success']);
        foreach ($this->classes()->getAll() as $class) {
            if ($class['name'] === $name) {
                return (int) $class['id'];
            }
        }
        self::fail('Класс не создан: ' . $name);
    }

    private static function tempFile(string $content): string
    {
        $path = sys_get_temp_dir() . '/fc_uptest_' . bin2hex(random_bytes(4)) . '.txt';
        file_put_contents($path, $content);
        return $path;
    }

    private function login(HttpClient $client, string $username, string $password): void
    {
        $token = $client->csrfToken('/login.php');
        $response = $client->post('/login.php', [
            'csrf_token' => $token,
            'username'   => $username,
            'password'   => $password,
        ]);

        self::assertSame(302, $response->status, 'Вход должен сопровождаться редиректом');
    }

    private function seedAdmin(): int
    {
        return $this->users()->insertAdmin('teacher', password_hash('Password1', PASSWORD_DEFAULT), 'Учитель', false);
    }

    private function seedStudent(string $username): int
    {
        $service = $this->container()->get(StudentService::class);
        self::assertTrue($service->create($username, 'Password1', 'Иванов И.', null)['success']);

        return (int) $this->users()->findByUsername($username)['id'];
    }

    /**
     * @return array{id: int, absolute: string}
     */
    private function seedFile(int $userId, string $name, string $content): array
    {
        $relativePath = $userId . '/' . bin2hex(random_bytes(8)) . '.txt';
        $absolutePath = UPLOAD_DIR . $relativePath;
        if (!is_dir(dirname($absolutePath))) {
            mkdir(dirname($absolutePath), 0777, true);
        }
        file_put_contents($absolutePath, $content);

        $id = $this->uploads()->insert($userId, $name, $relativePath, strlen($content), 'text/plain');

        return ['id' => $id, 'absolute' => $absolutePath];
    }

    private function users(): UserRepository
    {
        return $this->container()->get(UserRepository::class);
    }

    private function classes(): ClassRepository
    {
        return $this->container()->get(ClassRepository::class);
    }

    private function uploads(): UploadRepository
    {
        return $this->container()->get(UploadRepository::class);
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            self::fail('Не удалось найти свободный порт: ' . $error);
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    private static function waitForServer(string $url): void
    {
        $deadline = microtime(true) + 5.0;
        $context = stream_context_create(['http' => ['timeout' => 0.5, 'ignore_errors' => true]]);

        do {
            if (@file_get_contents($url, false, $context) !== false) {
                return;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        self::fail('Встроенный сервер PHP не запустился (см. ' . sys_get_temp_dir() . '/fc_php_server.log)');
    }
}

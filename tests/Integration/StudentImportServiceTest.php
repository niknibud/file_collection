<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repository\ClassRepository;
use App\Repository\UserRepository;
use App\Service\ClassService;
use App\Service\StudentImportService;
use App\Service\StudentService;
use PDOException;
use Tests\AppTestCase;

final class StudentImportServiceTest extends AppTestCase
{
    private StudentImportService $import;
    private UserRepository $users;
    private ClassRepository $classes;
    private StudentService $students;
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->requireDatabase();
        $_SESSION = [];
        $this->import = $this->container()->get(StudentImportService::class);
        $this->users = $this->container()->get(UserRepository::class);
        $this->classes = $this->container()->get(ClassRepository::class);
        $this->students = $this->container()->get(StudentService::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $this->files = [];
        parent::tearDown();
    }

    public function testPreviewValidatesRowsAndHidesPasswords(): void
    {
        $classId = $this->createClass('7А');
        self::assertTrue($this->students->create('existing', 'Password1', 'Существующий', null)['success']);
        self::assertTrue($this->students->create('CaseOwner', 'Password1', 'Регистр', null)['success']);

        $file = $this->upload(
            "Логин;ФИО;Пароль\n"
            . "ivan;Иванов Иван;Secret1\n"
            . "existing;Дубль;Secret2\n"
            . "petr;;123\n"
            . "EXISTING;Дубль В Файле;Secret3\n"
            . "caseowner;Дубль Регистр;Secret4\n"
        );

        $result = $this->import->preview($file, $classId);

        self::assertTrue($result['success']);
        self::assertSame([], $result['errors']);
        $preview = $result['preview'];
        self::assertNotNull($preview);
        self::assertSame($classId, $preview['class_id']);
        self::assertSame('7А', $preview['class_name']);
        self::assertSame('students.csv', $preview['file_name']);
        self::assertCount(5, $preview['rows']);

        $valid = $preview['rows'][0];
        self::assertSame(2, $valid['row']);
        self::assertSame('ivan', $valid['username']);
        self::assertSame([], $valid['errors']);
        self::assertIsString($valid['password_hash']);
        self::assertTrue(password_verify('Secret1', $valid['password_hash']));
        self::assertNotSame('Secret1', $valid['password_hash']);

        self::assertSame(['Пользователь с таким именем уже существует.'], $preview['rows'][1]['errors']);
        self::assertNull($preview['rows'][1]['password_hash']);
        self::assertContains('Пароль: минимум 6 символов.', $preview['rows'][2]['errors']);
        self::assertContains('Укажите ФИО.', $preview['rows'][2]['errors']);
        self::assertNull($preview['rows'][2]['password_hash']);
        self::assertSame(['Логин уже встречается в файле (строка 3).'], $preview['rows'][3]['errors']);
        self::assertSame(['Пользователь с таким именем уже существует.'], $preview['rows'][4]['errors']);

        $encoded = (string) json_encode($result, JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('Secret1', $encoded);
        self::assertStringNotContainsString('Secret2', $encoded);
        self::assertStringNotContainsString('Secret3', $encoded);
        self::assertStringNotContainsString('Secret4', $encoded);
    }

    public function testPreviewAllowsAllInvalidRows(): void
    {
        $classId = $this->createClass('7А');
        $file = $this->upload("Логин;ФИО;Пароль\nab;;123\n");

        $result = $this->import->preview($file, $classId);

        self::assertTrue($result['success']);
        self::assertNotNull($result['preview']);
        self::assertCount(1, $result['preview']['rows']);
        self::assertNotEmpty($result['preview']['rows'][0]['errors']);
        self::assertNull($result['preview']['rows'][0]['password_hash']);
    }

    public function testPreviewRejectsUnknownClassInvalidFileAndBadStructure(): void
    {
        $classId = $this->createClass('7А');
        $file = $this->upload("Логин;ФИО;Пароль\nivan;Иванов;Secret1\n");

        $noClass = $this->import->preview($file, 999);
        self::assertFalse($noClass['success']);
        self::assertSame(['Выберите существующий класс для импорта.'], $noClass['errors']);
        self::assertNull($noClass['preview']);

        $noFile = $this->import->preview(null, $classId);
        self::assertFalse($noFile['success']);
        self::assertContains('Файл не был загружен или превышен лимит запроса.', $noFile['errors']);
        self::assertNull($noFile['preview']);

        $badExtension = $this->upload('some text', 'students.txt');
        $extResult = $this->import->preview($badExtension, $classId);
        self::assertFalse($extResult['success']);
        self::assertSame(['Допустимы только файлы CSV и XLSX.'], $extResult['errors']);

        $missingColumn = $this->upload("Логин;ФИО\nivan;Иванов\n");
        $columnResult = $this->import->preview($missingColumn, $classId);
        self::assertFalse($columnResult['success']);
        self::assertStringContainsString('«Пароль»', $columnResult['errors'][0] ?? '');

        $badXlsx = $this->upload('not a zip', 'students.xlsx');
        $xlsxResult = $this->import->preview($badXlsx, $classId);
        self::assertFalse($xlsxResult['success']);
        self::assertNotEmpty($xlsxResult['errors']);
    }

    public function testPreviewRejectsTooManyRows(): void
    {
        $classId = $this->createClass('7А');
        $lines = "Логин;ФИО;Пароль\n";
        for ($i = 0; $i <= IMPORT_MAX_ROWS; $i++) {
            $lines .= 'user' . $i . ';Ученик;Password1' . "\n";
        }
        $file = $this->upload($lines);

        $result = $this->import->preview($file, $classId);

        self::assertFalse($result['success']);
        self::assertStringContainsString('слишком много строк', $result['errors'][0] ?? '');
    }

    public function testImportCreatesValidStudentsAndReturnsReport(): void
    {
        $classId = $this->createClass('7А');
        $file = $this->upload(
            "Логин;ФИО;Пароль\n"
            . "ivan;Иванов Иван;Secret1\n"
            . "petr;;123\n"
            . "anna;Петрова Анна;Secret2\n"
        );
        $previewResult = $this->import->preview($file, $classId);
        self::assertTrue($previewResult['success']);
        self::assertNotNull($previewResult['preview']);

        $result = $this->import->import($previewResult['preview']);

        self::assertTrue($result['success']);
        self::assertSame([], $result['errors']);
        $report = $result['report'];
        self::assertNotNull($report);
        self::assertSame($classId, $report['class_id']);
        self::assertSame('7А', $report['class_name']);
        self::assertSame('students.csv', $report['file_name']);
        self::assertSame(3, $report['total']);
        self::assertCount(2, $report['imported']);
        self::assertCount(1, $report['skipped']);
        self::assertSame(3, $report['skipped'][0]['row']);

        $ivan = $this->users->findByUsername('ivan');
        self::assertNotNull($ivan);
        self::assertSame('student', $ivan['role']);
        self::assertSame($classId, (int) $ivan['class_id']);
        self::assertTrue(password_verify('Secret1', (string) $ivan['password_hash']));

        $anna = $this->users->findByUsername('anna');
        self::assertNotNull($anna);
        self::assertSame($classId, (int) $anna['class_id']);
        self::assertTrue(password_verify('Secret2', (string) $anna['password_hash']));
        self::assertNull($this->users->findByUsername('petr'));
    }

    public function testImportSkipsUsernameAddedAfterPreview(): void
    {
        $classId = $this->createClass('7А');
        $file = $this->upload(
            "Логин;ФИО;Пароль\n"
            . "first;Первый;Secret1\n"
            . "late;Поздний;Secret2\n"
        );
        $previewResult = $this->import->preview($file, $classId);
        self::assertNotNull($previewResult['preview']);

        self::assertTrue($this->students->create('late', 'OtherPass', 'Другой', null)['success']);

        $result = $this->import->import($previewResult['preview']);

        self::assertTrue($result['success']);
        self::assertNotNull($result['report']);
        self::assertCount(1, $result['report']['imported']);
        self::assertSame('first', $result['report']['imported'][0]['username']);
        self::assertCount(1, $result['report']['skipped']);
        self::assertSame('late', $result['report']['skipped'][0]['username']);
        self::assertSame(['Пользователь с таким именем уже существует.'], $result['report']['skipped'][0]['errors']);
        self::assertNotNull($this->users->findByUsername('first'));
        self::assertTrue(password_verify('OtherPass', (string) $this->users->findByUsername('late')['password_hash']));
    }

    public function testImportRejectsDeletedClassAndCorruptedPreview(): void
    {
        $classId = $this->createClass('7А');
        $file = $this->upload("Логин;ФИО;Пароль\nivan;Иванов;Secret1\n");
        $previewResult = $this->import->preview($file, $classId);
        self::assertNotNull($previewResult['preview']);

        self::assertTrue($this->container()->get(ClassService::class)->delete($classId));
        $deletedClass = $this->import->import($previewResult['preview']);
        self::assertFalse($deletedClass['success']);
        self::assertNull($deletedClass['report']);
        self::assertStringContainsString('не существует', $deletedClass['errors'][0] ?? '');

        $newClassId = $this->createClass('8Б');
        $corrupted = $this->import->import(['class_id' => $newClassId, 'rows' => 'broken']);
        self::assertFalse($corrupted['success']);
        self::assertStringContainsString('повреждён', $corrupted['errors'][0] ?? '');
    }

    public function testImportSkipsRowWithoutPreparedPasswordHash(): void
    {
        $classId = $this->createClass('7А');
        $preview = [
            'class_id'   => $classId,
            'class_name' => '7А',
            'file_name'  => 'students.csv',
            'rows'       => [
                'broken-row',
                ['row' => 2, 'username' => 'nopass', 'full_name' => 'Без Пароля', 'errors' => [], 'password_hash' => ''],
                [
                    'row'           => 3,
                    'username'      => 'okuser',
                    'full_name'     => 'Нормальный',
                    'errors'        => [],
                    'password_hash' => password_hash('Secret1', PASSWORD_DEFAULT),
                ],
            ],
        ];

        $result = $this->import->import($preview);

        self::assertTrue($result['success']);
        self::assertNotNull($result['report']);
        self::assertCount(1, $result['report']['imported']);
        self::assertCount(1, $result['report']['skipped']);
        self::assertContains('Не удалось подготовить пароль. Загрузите файл заново.', $result['report']['skipped'][0]['errors']);
        self::assertNull($this->users->findByUsername('nopass'));
        self::assertNotNull($this->users->findByUsername('okuser'));
    }

    public function testImportRollsBackWholeBatchOnDatabaseError(): void
    {
        $classId = $this->createClass('7А');
        $preview = [
            'class_id'   => $classId,
            'class_name' => '7А',
            'file_name'  => 'students.csv',
            'rows'       => [
                [
                    'row'           => 2,
                    'username'      => 'good_one',
                    'full_name'     => 'Иванов Иван',
                    'errors'        => [],
                    'password_hash' => password_hash('Secret1', PASSWORD_DEFAULT),
                ],
                [
                    'row'           => 3,
                    'username'      => 'too_long',
                    'full_name'     => str_repeat('я', 150),
                    'errors'        => [],
                    'password_hash' => password_hash('Secret2', PASSWORD_DEFAULT),
                ],
            ],
        ];

        try {
            $this->import->import($preview);
            self::fail('Ожидалась ошибка БД из-за слишком длинного ФИО');
        } catch (PDOException) {
            // Ожидаемо: MySQL в strict mode отклоняет значение длиннее VARCHAR(100)
        }

        self::assertNull($this->users->findByUsername('good_one'));
        self::assertSame([], $this->users->getAllStudents());
    }

    private function createClass(string $name): int
    {
        self::assertTrue($this->container()->get(ClassService::class)->create($name, null)['success']);
        foreach ($this->classes->getAll() as $class) {
            if ($class['name'] === $name) {
                return (int) $class['id'];
            }
        }
        self::fail('Класс не создан: ' . $name);
    }

    /**
     * @return array{name: string, tmp_name: string, size: int, error: int}
     */
    private function upload(string $content, string $name = 'students.csv'): array
    {
        $path = tempnam(sys_get_temp_dir(), 'fc_import_test_');
        self::assertIsString($path);
        file_put_contents($path, $content);
        $this->files[] = $path;

        return [
            'name'     => $name,
            'tmp_name' => $path,
            'size'     => strlen($content),
            'error'    => UPLOAD_ERR_OK,
        ];
    }
}

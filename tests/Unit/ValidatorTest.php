<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Validation\Validator;
use PHPUnit\Framework\TestCase;
use Tests\Support\XlsxBuilder;

final class ValidatorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function usernames(): iterable
    {
        yield 'корректный'      => ['student_1', true];
        yield 'с точкой и тире' => ['a.b-c', true];
        yield 'короткий'        => ['ab', false];
        yield 'слишком длинный' => [str_repeat('a', 51), false];
        yield 'пробел'          => ['bad name', false];
        yield 'кириллица'       => ['ученик', false];
        yield 'пустой'          => ['', false];
    }

    /**
     * @dataProvider usernames
     */
    public function testUsername(string $value, bool $valid): void
    {
        self::assertSame($valid, Validator::username($value) === null);
    }

    public function testPasswordRespectsMinimumLength(): void
    {
        self::assertNotNull(Validator::password('12345'));
        self::assertNull(Validator::password('123456'));
        self::assertNotNull(Validator::password('1234567', 8));
        self::assertNull(Validator::password('12345678', 8));
    }

    public function testFullName(): void
    {
        self::assertNotNull(Validator::fullName('   '));
        self::assertNull(Validator::fullName('Иванов Иван'));
        self::assertNotNull(Validator::fullName(str_repeat('я', 101)));
    }

    public function testClassName(): void
    {
        self::assertNotNull(Validator::className('  '));
        self::assertNull(Validator::className('7А'));
        self::assertNotNull(Validator::className(str_repeat('7', 21)));
    }

    public function testTeacherNameAllowsEmpty(): void
    {
        self::assertNull(Validator::teacherName(''));
        self::assertNotNull(Validator::teacherName(str_repeat('а', 101)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function originalNames(): iterable
    {
        yield 'обход каталогов'  => ['../../etc/passwd', 'passwd'];
        yield 'обратные слэши'   => ['..\\..\\win.ini', 'win.ini'];
        yield 'управляющие коды' => ["file\x00name.txt", 'filename.txt'];
        yield 'пустая строка'    => ['', ''];
        yield 'точка'            => ['.', ''];
        yield 'две точки'        => ['..', ''];
        yield 'нормальное имя'   => ['Отчёт 2026.pdf', 'Отчёт 2026.pdf'];
    }

    /**
     * @dataProvider originalNames
     */
    public function testSanitizeOriginalName(string $input, string $expected): void
    {
        self::assertSame($expected, Validator::sanitizeOriginalName($input));
    }

    public function testSanitizeOriginalNameLimitsLength(): void
    {
        self::assertSame(200, mb_strlen(Validator::sanitizeOriginalName(str_repeat('a', 300) . '.txt')));
        // Ограничение посимвольное (mb_substr), а не побайтовое
        self::assertSame(200, mb_strlen(Validator::sanitizeOriginalName(str_repeat('я', 300) . '.txt')));
    }

    public function testSanitizeOriginalNameTrimsSpaces(): void
    {
        self::assertSame('note.txt', Validator::sanitizeOriginalName('  note.txt  '));
    }

    public function testUploadedFileRejectsNonArray(): void
    {
        $result = Validator::uploadedFile(null);
        self::assertSame(['Файл не был загружен или превышен лимит запроса.'], $result);
    }

    public function testUploadedFileRejectsArrayWithoutRequiredKeys(): void
    {
        self::assertSame(
            ['Файл не был загружен или превышен лимит запроса.'],
            Validator::uploadedFile(['error' => UPLOAD_ERR_OK, 'name' => 'a.txt'])
        );
    }

    public function testUploadedFileReportsUploadError(): void
    {
        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_NO_FILE,
            'name' => 'a.txt',
            'size' => 10,
            'tmp_name' => '/tmp/x',
        ]);
        self::assertSame(['Выберите файл для загрузки.'], $result);

        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_NO_TMP_DIR,
            'name' => 'a.txt',
            'size' => 10,
            'tmp_name' => '/tmp/x',
        ]);
        self::assertSame(['Ошибка сервера: отсутствует временная директория.'], $result);
    }

    public function testUploadedFileRejectsEmptyAndTooLarge(): void
    {
        $expected = 'Файл пустой или слишком большой. Максимум: '
            . (int) round(MAX_FILE_SIZE / 1024 / 1024) . ' МБ.';

        $file = ['error' => UPLOAD_ERR_OK, 'name' => 'a.txt', 'size' => 0, 'tmp_name' => '/tmp/x'];
        self::assertSame([$expected], Validator::uploadedFile($file));

        $file['size'] = MAX_FILE_SIZE + 1;
        self::assertSame([$expected], Validator::uploadedFile($file));
    }

    public function testUploadedFileRejectsDisallowedExtension(): void
    {
        $path = $this->tempFile('payload.exe', 'MZ binary');
        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'payload.exe',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);
        self::assertSame(['Недопустимый тип файла.'], $result);
    }

    public function testUploadedFileRejectsSvg(): void
    {
        $path = $this->tempFile('icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'icon.svg',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);
        self::assertSame(['Недопустимый тип файла.'], $result);
    }

    public function testUploadedFileRejectsContentMismatch(): void
    {
        $path = $this->tempFile('note.jpg', "<?php echo 'pwned';");
        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'note.jpg',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);
        self::assertSame(['Содержимое файла не соответствует его расширению.'], $result);
    }

    public function testUploadedFileAcceptsPlainText(): void
    {
        $content = "Привет, мир\n";
        $path = $this->tempFile('note.txt', $content);
        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'note.txt',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);
        self::assertSame(['note.txt', 'txt', strlen($content), 'text/plain'], $result);
    }

    public function testUploadedFileAcceptsValidJpeg(): void
    {
        $path = $this->tempFile('photo.jpg', self::jpegBytes());
        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'photo.jpg',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);
        self::assertIsArray($result);
        self::assertSame('photo.jpg', $result[0]);
        self::assertSame('jpg', $result[1]);
        self::assertSame('image/jpeg', $result[3]);
    }

    public function testUploadedFileAcceptsUppercaseExtension(): void
    {
        $path = $this->tempFile('photo.JPG', self::jpegBytes());
        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'photo.JPG',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);
        self::assertIsArray($result);
        self::assertSame('photo.JPG', $result[0]);
        self::assertSame('jpg', $result[1]);
    }

    public function testUploadedFileRejectsBrokenImage(): void
    {
        // Сигнатура JPEG, но не валидное изображение (getimagesize не справится)
        $path = $this->tempFile('broken.jpg', "\xFF\xD8\xFF\xE0" . str_repeat("\x00", 32));
        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'broken.jpg',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);
        self::assertIsArray($result);
        self::assertContains('Файл изображения повреждён.', $result);
    }

    public function testImportFileRejectsMissingOrErroredUpload(): void
    {
        self::assertSame(['Файл не был загружен или превышен лимит запроса.'], Validator::importFile(null));
        self::assertSame(
            ['Выберите файл для загрузки.'],
            Validator::importFile(['error' => UPLOAD_ERR_NO_FILE, 'name' => 'a.csv', 'size' => 1, 'tmp_name' => '/tmp/x'])
        );
    }

    public function testImportFileRejectsEmptyAndTooLarge(): void
    {
        $expected = 'Файл пустой или слишком большой. Максимум: '
            . (int) round(IMPORT_MAX_FILE_SIZE / 1024 / 1024) . ' МБ.';
        $path = $this->tempFile('a.csv', "a\n");

        $file = ['error' => UPLOAD_ERR_OK, 'name' => 'a.csv', 'size' => 0, 'tmp_name' => $path];
        self::assertSame([$expected], Validator::importFile($file));

        $file['size'] = IMPORT_MAX_FILE_SIZE + 1;
        self::assertSame([$expected], Validator::importFile($file));
    }

    public function testImportFileRejectsWrongExtensionAndMissingTmpFile(): void
    {
        $path = $this->tempFile('a.txt', "a\n");
        $result = Validator::importFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'a.txt',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);
        self::assertSame(['Допустимы только файлы CSV и XLSX.'], $result);

        $missing = Validator::importFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'a.csv',
            'size' => 10,
            'tmp_name' => sys_get_temp_dir() . '/fc_missing_' . bin2hex(random_bytes(4)) . '.csv',
        ]);
        self::assertSame(['Файл не был загружен или превышен лимит запроса.'], $missing);
    }

    public function testImportFileAcceptsCsv(): void
    {
        $content = "Логин;ФИО;Пароль\nivan;Иванов Иван;Pass1\n";
        $path = $this->tempFile('students.csv', $content);
        $result = Validator::importFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'students.CSV',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);

        self::assertSame(['students.CSV', 'csv', $path], $result);
    }

    public function testImportFileRejectsBinaryCsvButAcceptsUtf16Bom(): void
    {
        $binary = $this->tempFile('bad.csv', "abc\0def");
        $result = Validator::importFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'bad.csv',
            'size' => filesize($binary),
            'tmp_name' => $binary,
        ]);
        self::assertSame(['Содержимое файла не соответствует его расширению.'], $result);

        $utf16 = $this->tempFile('utf16.csv', "\xFF\xFE" . mb_convert_encoding("a;b\n1;2\n", 'UTF-16LE', 'UTF-8'));
        $ok = Validator::importFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'utf16.csv',
            'size' => filesize($utf16),
            'tmp_name' => $utf16,
        ]);
        self::assertIsArray($ok);
        self::assertSame('csv', $ok[1]);
    }

    public function testImportFileRejectsContentMismatch(): void
    {
        $csvWithJpeg = $this->tempFile('fake.csv', self::jpegBytes());
        $result = Validator::importFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'fake.csv',
            'size' => filesize($csvWithJpeg),
            'tmp_name' => $csvWithJpeg,
        ]);
        self::assertSame(['Содержимое файла не соответствует его расширению.'], $result);

        $xlsxWithText = $this->tempFile('fake.xlsx', 'plain text');
        $result = Validator::importFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'fake.xlsx',
            'size' => filesize($xlsxWithText),
            'tmp_name' => $xlsxWithText,
        ]);
        self::assertSame(['Содержимое файла не соответствует его расширению.'], $result);
    }

    public function testImportFileAcceptsXlsx(): void
    {
        $content = XlsxBuilder::build([['Логин', 'ФИО', 'Пароль'], ['ivan', 'Иванов', 'Pass1']]);
        $path = $this->tempFile('students.xlsx', $content);
        $result = Validator::importFile([
            'error' => UPLOAD_ERR_OK,
            'name' => 'students.xlsx',
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);

        self::assertSame(['students.xlsx', 'xlsx', $path], $result);
    }

    private function tempFile(string $name, string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fc_test_');
        self::assertIsString($path);
        file_put_contents($path, $content);
        return $path;
    }

    private static function jpegBytes(): string
    {
        return (string) base64_decode(
            '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0a'
            . 'HBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAA'
            . 'AAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==',
            true
        );
    }
}

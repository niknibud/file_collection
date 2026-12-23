<?php

declare(strict_types=1);

namespace Tests\Security;

use App\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Регрессионные тесты на обход проверок загружаемых файлов (P5.4).
 */
final class UploadSecurityTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function maliciousUploads(): iterable
    {
        yield 'php под именем jpg'      => ['note.jpg', "<?php system(\$_GET['cmd']); ?>"];
        yield 'двойное расширение'      => ['shell.php.jpg', "<?php echo 1; ?>"];
        yield 'php-расширение'          => ['shell.php', "<?php echo 1; ?>"];
        yield 'phtml-расширение'        => ['shell.phtml', "<?php echo 1; ?>"];
        yield 'svg с javascript'        => ['icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'];
        yield 'html под именем txt'     => ['page.txt', "<!DOCTYPE html>\n<html><body><script>alert(1)</script></body></html>"];
        yield 'pdf под именем jpg'      => ['scan.jpg', "%PDF-1.4\n%fake"];
        yield 'исполняемый файл'        => ['run.exe', "MZ\x90\x00"];
    }

    /**
     * @dataProvider maliciousUploads
     */
    public function testDangerousUploadsAreRejected(string $name, string $content): void
    {
        $path = tempnam(sys_get_temp_dir(), 'fc_sec_');
        self::assertIsString($path);
        file_put_contents($path, $content);

        $result = Validator::uploadedFile([
            'error' => UPLOAD_ERR_OK,
            'name' => $name,
            'size' => filesize($path),
            'tmp_name' => $path,
        ]);

        self::assertIsArray($result);
        self::assertNotCount(4, $result, "Файл {$name} не должен проходить валидацию");
    }

    public function testPathTraversalInNameIsStripped(): void
    {
        self::assertSame('passwd', Validator::sanitizeOriginalName('../../etc/passwd'));
        self::assertSame('photo.txt', Validator::sanitizeOriginalName('..\\..\\photo.txt'));
    }

    public function testControlCharactersAndQuotesAreRemovedFromName(): void
    {
        $name = Validator::sanitizeOriginalName("report\r\nContent-Type: text/html.txt");

        self::assertStringNotContainsString("\r", $name);
        self::assertStringNotContainsString("\n", $name);
    }

    public function testDangerousExtensionsAreNotAllowed(): void
    {
        foreach (['php', 'php5', 'phtml', 'phar', 'svg', 'js', 'html', 'htm', 'exe', 'sh'] as $extension) {
            self::assertNotContains($extension, ALLOWED_EXTENSIONS, "Расширение .{$extension} не должно быть разрешено");
        }
    }
}

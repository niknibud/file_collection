<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Import\ImportException;
use App\Import\ZipReader;
use PHPUnit\Framework\TestCase;
use Tests\Support\ZipBuilder;

final class ZipReaderTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $this->files = [];
    }

    public function testReadsStoredAndDeflatedEntries(): void
    {
        $path = $this->write(
            (new ZipBuilder())
                ->add('stored.txt', 'hello', 0)
                ->add('deflated.txt', str_repeat('данные ', 100), 8)
                ->add('empty.txt', '', 0)
                ->build()
        );

        $zip = ZipReader::open($path);

        self::assertTrue($zip->has('stored.txt'));
        self::assertTrue($zip->has('deflated.txt'));
        self::assertFalse($zip->has('missing.txt'));
        self::assertSame('hello', $zip->read('stored.txt'));
        self::assertSame(str_repeat('данные ', 100), $zip->read('deflated.txt'));
        self::assertSame('', $zip->read('empty.txt'));
        self::assertNull($zip->read('missing.txt'));
    }

    public function testFirstDuplicateEntryWins(): void
    {
        $path = $this->write(
            (new ZipBuilder())
                ->add('file.txt', 'first', 0)
                ->add('file.txt', 'second', 0)
                ->build()
        );

        self::assertSame('first', ZipReader::open($path)->read('file.txt'));
    }

    public function testRejectsEmptyAndNonZipFiles(): void
    {
        $cases = [
            $this->write(''),
            $this->write('not a zip file at all'),
            $this->write(str_repeat('x', 100)),
        ];

        foreach ($cases as $path) {
            try {
                ZipReader::open($path);
                self::fail('Ожидалось исключение для некорректного архива');
            } catch (ImportException $e) {
                self::assertStringContainsString('XLSX', $e->getMessage());
            }
        }
    }

    public function testRejectsMissingFile(): void
    {
        $this->expectException(ImportException::class);
        ZipReader::open(sys_get_temp_dir() . '/fc_missing_' . bin2hex(random_bytes(4)) . '.zip');
    }

    public function testRejectsEncryptedAndUnsupportedMethods(): void
    {
        $encrypted = $this->write((new ZipBuilder())->add('a.txt', 'data', 8, 1)->build());
        try {
            ZipReader::open($encrypted);
            self::fail('Зашифрованный архив должен отклоняться');
        } catch (ImportException $e) {
            self::assertStringContainsString('Зашифрованные', $e->getMessage());
        }

        $unsupported = $this->write((new ZipBuilder())->add('a.txt', 'data', 12)->build());
        try {
            ZipReader::open($unsupported);
            self::fail('Неподдерживаемый метод сжатия должен отклоняться');
        } catch (ImportException $e) {
            self::assertStringContainsString('метод сжатия', $e->getMessage());
        }
    }

    public function testRejectsTooManyEntries(): void
    {
        $builder = new ZipBuilder();
        for ($i = 0; $i < 2001; $i++) {
            $builder->add('f' . $i, '', 0);
        }
        $path = $this->write($builder->build());

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('слишком много внутренних файлов');
        ZipReader::open($path);
    }

    public function testRejectsTooLargeEntry(): void
    {
        $path = $this->write((new ZipBuilder())->add('big.bin', str_repeat('0', 10 * 1024 * 1024 + 1), 0)->build());

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('слишком большой после распаковки');
        ZipReader::open($path);
    }

    public function testRejectsCorruptStoredData(): void
    {
        $data = (new ZipBuilder())->add('a.txt', 'hello', 0)->build();
        // Данные начинаются после локального заголовка (30 байт) и имени (5 байт)
        $data[35] = chr(ord($data[35]) ^ 0xFF);
        $path = $this->write($data);
        $zip = ZipReader::open($path);

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('повреждён');
        $zip->read('a.txt');
    }

    public function testRejectsCorruptDeflateData(): void
    {
        $data = (new ZipBuilder())->add('a.txt', str_repeat('abcdef', 100), 8)->build();
        $data[35] = chr(ord($data[35]) ^ 0xFF);
        $path = $this->write($data);
        $zip = ZipReader::open($path);

        $this->expectException(ImportException::class);
        $zip->read('a.txt');
    }

    public function testRejectsCorruptLocalHeader(): void
    {
        $data = (new ZipBuilder())->add('a.txt', 'hello', 0)->build();
        $data[0] = 'X';
        $path = $this->write($data);
        $zip = ZipReader::open($path);

        $this->expectException(ImportException::class);
        $zip->read('a.txt');
    }

    public function testRejectsCorruptCentralDirectory(): void
    {
        // EOCD с одним файлом, но по смещению 0 лежит не сигнатура центрального каталога
        $payload = str_repeat("\0", 60);
        $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, 1, 1, 46, 0, 0);
        $path = $this->write($payload . $eocd);

        $this->expectException(ImportException::class);
        ZipReader::open($path);
    }

    private function write(string $data): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fc_zip_');
        self::assertIsString($path);
        file_put_contents($path, $data);
        $this->files[] = $path;
        return $path;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Import\CsvReader;
use App\Import\ImportException;
use PHPUnit\Framework\TestCase;

final class CsvReaderTest extends TestCase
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

    public function testReadsUtf8WithQuotedCellsAndSkipsEmptyRows(): void
    {
        $path = $this->write("Логин;ФИО;Пароль\n\nivan;\"Иванов; Иван\";Pass1\n");

        $rows = (new CsvReader())->read($path, 100);

        self::assertCount(2, $rows);
        self::assertSame(1, $rows[0]['number']);
        self::assertSame(['Логин', 'ФИО', 'Пароль'], $rows[0]['cells']);
        self::assertSame(3, $rows[1]['number']);
        self::assertSame(['ivan', 'Иванов; Иван', 'Pass1'], $rows[1]['cells']);
    }

    public function testDetectsCommaAndTabDelimiters(): void
    {
        $comma = $this->write("a,b,c\n1,2,3\n");
        $tab = $this->write("a\tb\tc\n1\t2\t3\n");

        self::assertSame(['1', '2', '3'], (new CsvReader())->read($comma, 10)[1]['cells']);
        self::assertSame(['1', '2', '3'], (new CsvReader())->read($tab, 10)[1]['cells']);
    }

    public function testDetectsSingleColumnDelimitersAndTiePriority(): void
    {
        $semicolon = $this->write("a;b\n1;2\n");
        $tab = $this->write("a\tb\n1\t2\n");
        self::assertSame(['a', 'b'], (new CsvReader())->read($semicolon, 10)[0]['cells']);
        self::assertSame(['a', 'b'], (new CsvReader())->read($tab, 10)[0]['cells']);

        // При равенстве голосов приоритет у ';', затем ',', затем табуляции.
        $semicolonVsComma = $this->write("a;b,c\n1;2,3\n");
        self::assertSame(['a', 'b,c'], (new CsvReader())->read($semicolonVsComma, 10)[0]['cells']);

        $commaOnly = $this->write("a,b\n1,2\n");
        self::assertSame(['a', 'b'], (new CsvReader())->read($commaOnly, 10)[0]['cells']);

        $tabVsComma = $this->write("a\tb,c\n1\t2,3\n");
        self::assertSame(['a' . "\t" . 'b', 'c'], (new CsvReader())->read($tabVsComma, 10)[0]['cells']);

        $tabVsSemicolon = $this->write("a\tb;c\n1\t2;3\n");
        self::assertSame(['a' . "\t" . 'b', 'c'], (new CsvReader())->read($tabVsSemicolon, 10)[0]['cells']);
    }

    public function testDelimiterDetectionSkipsBlankLinesAndUsesFirstNonEmpty(): void
    {
        $path = $this->write("  \n\t\nЛогин;ФИО;Пароль\n1,2,3,4\n");

        $rows = (new CsvReader())->read($path, 10);

        self::assertSame(['Логин', 'ФИО', 'Пароль'], $rows[0]['cells']);
        self::assertSame(['1,2,3,4'], $rows[1]['cells']);
    }

    public function testSingleColumnWithoutDelimiter(): void
    {
        $path = $this->write("Логин\nivan\n");
        $rows = (new CsvReader())->read($path, 10);

        self::assertSame(['Логин'], $rows[0]['cells']);
        self::assertSame(['ivan'], $rows[1]['cells']);
    }

    public function testStripsBomAndConvertsCp1251AndUtf16(): void
    {
        $utf8Bom = $this->write("\xEF\xBB\xBFЛогин;ФИО;Пароль\nivan;Иванов Иван;Pass1\n");
        $cp1251 = $this->write(mb_convert_encoding("Логин;ФИО;Пароль\nivan;Иванов Иван;Pass1\n", 'Windows-1251', 'UTF-8'));
        $utf16le = $this->write("\xFF\xFE" . mb_convert_encoding("Логин;ФИО;Пароль\nivan;Иванов Иван;Pass1\n", 'UTF-16LE', 'UTF-8'));
        $utf16be = $this->write("\xFE\xFF" . mb_convert_encoding("Логин;ФИО;Пароль\nivan;Иванов Иван;Pass1\n", 'UTF-16BE', 'UTF-8'));

        foreach ([$utf8Bom, $cp1251, $utf16le, $utf16be] as $path) {
            $rows = (new CsvReader())->read($path, 10);
            self::assertSame(['Логин', 'ФИО', 'Пароль'], $rows[0]['cells']);
            self::assertSame(['ivan', 'Иванов Иван', 'Pass1'], $rows[1]['cells']);
        }
    }

    public function testRejectsBinaryData(): void
    {
        $path = $this->write("abc\0def");

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('двоичные данные');
        (new CsvReader())->read($path, 10);
    }

    public function testAllowsHeaderAndExactRowLimit(): void
    {
        $path = $this->write("Логин;ФИО;Пароль\nivan;Иванов;Pass1\n");

        self::assertCount(2, (new CsvReader())->read($path, 1));
    }

    public function testEnforcesRowLimit(): void
    {
        $path = $this->write("Логин;ФИО;Пароль\nivan;Иванов;Pass1\npetr;Петров;Pass2\n");

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('Файл содержит слишком много строк. Максимум: 1.');
        (new CsvReader())->read($path, 1);
    }

    public function testReturnsEmptyArrayForEmptyOrBlankFile(): void
    {
        self::assertSame([], (new CsvReader())->read($this->write(''), 10));
        self::assertSame([], (new CsvReader())->read($this->write("\n\n  \n"), 10));
    }

    public function testMissingFileThrows(): void
    {
        $this->expectException(ImportException::class);
        (new CsvReader())->read(sys_get_temp_dir() . '/fc_missing_' . bin2hex(random_bytes(4)) . '.csv', 10);
    }

    private function write(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fc_csv_');
        self::assertIsString($path);
        file_put_contents($path, $content);
        $this->files[] = $path;
        return $path;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Import\ImportException;
use App\Import\StudentImportParser;
use PHPUnit\Framework\TestCase;
use Tests\Support\XlsxBuilder;

final class StudentImportParserTest extends TestCase
{
    private StudentImportParser $parser;
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->parser = new StudentImportParser();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $this->files = [];
    }

    public function testParsesCsvWithReorderedColumnsAndAliases(): void
    {
        $path = $this->csv("Пароль;Ф. И. О.;Логин;Класс\nSecret1;Иванов Иван;ivan;7А\nPass2;Петров Пётр; petrov ;7А\n");

        $rows = $this->parser->parse($path, 'csv', 100);

        self::assertCount(2, $rows);
        self::assertSame([
            'row'       => 2,
            'username'  => 'ivan',
            'full_name' => 'Иванов Иван',
            'password'  => 'Secret1',
            'errors'    => [],
        ], $rows[0]);
        self::assertSame('petrov', $rows[1]['username']);
        self::assertSame('Петров Пётр', $rows[1]['full_name']);
        self::assertSame('Pass2', $rows[1]['password']);
    }

    public function testCollectsValidationErrorsAndDetectsDuplicates(): void
    {
        $path = $this->csv(
            "Логин;ФИО;Пароль\n"
            . "ab;Без Ошибки;Password1\n"
            . "valid1;;123\n"
            . "dup;Первый;Password1\n"
            . "DUP;Второй;Password2\n"
            . "freeuser;Ошибочный;123\n"
            . "freeuser;Нормальный;Password3\n"
            . "ivan;Иванов;Password1;лишнее\n"
            . "petr;Петров\n"
        );

        $rows = $this->parser->parse($path, 'csv', 100);

        self::assertCount(8, $rows);
        self::assertContains('Имя пользователя: от 3 до 50 символов.', $rows[0]['errors']);
        self::assertContains('Пароль: минимум 6 символов.', $rows[1]['errors']);
        self::assertContains('Укажите ФИО.', $rows[1]['errors']);
        self::assertSame([], $rows[2]['errors']);
        self::assertContains('Логин уже встречается в файле (строка 4).', $rows[3]['errors']);
        self::assertContains('Пароль: минимум 6 символов.', $rows[4]['errors']);
        self::assertSame([], $rows[5]['errors'], 'Строка с ошибкой не должна резервировать логин');
        self::assertSame([], $rows[6]['errors'], 'Лишние колонки игнорируются');
        self::assertContains('Пароль: минимум 6 символов.', $rows[7]['errors']);
    }

    public function testShortRowGetsPasswordError(): void
    {
        $path = $this->csv("Логин;ФИО;Пароль\npetr;Петров\n");

        $rows = $this->parser->parse($path, 'csv', 100);

        self::assertSame('', $rows[0]['password'] ?? '');
        self::assertContains('Пароль: минимум 6 символов.', $rows[0]['errors']);
    }

    public function testParsesXlsx(): void
    {
        $path = $this->newPath();
        XlsxBuilder::write($path, [
            ['Логин', 'ФИО', 'Пароль'],
            ['ivan', 'Иванов Иван', 'Secret1'],
        ]);

        $rows = $this->parser->parse($path, 'xlsx', 100);

        self::assertCount(1, $rows);
        self::assertSame('ivan', $rows[0]['username']);
        self::assertSame([], $rows[0]['errors']);
    }

    public function testNormalizesHeaderWhitespaceBomAndColonsAndTrimsValues(): void
    {
        $path = $this->csv(
            "Логин;\xEF\xBB\xBF Ф. И. О. :\t; Пароль:\n"
            . "  ivan  ;  Иванов Иван  ;Secret1\n"
        );

        $rows = $this->parser->parse($path, 'CSV', 100);

        self::assertCount(1, $rows);
        self::assertSame('ivan', $rows[0]['username']);
        self::assertSame('Иванов Иван', $rows[0]['full_name']);
        self::assertSame('Secret1', $rows[0]['password']);
        self::assertSame([], $rows[0]['errors']);
    }

    public function testRejectsMissingColumns(): void
    {
        $path = $this->csv("Логин;ФИО\nivan;Иванов\n");

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('«Пароль»');
        $this->parser->parse($path, 'csv', 100);
    }

    public function testRejectsMissingColumnsWithExactMessage(): void
    {
        $path = $this->csv("Неизвестно\nivan\n");

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage(
            'В файле не найдены обязательные колонки: «Логин», «ФИО», «Пароль». '
            . 'Ожидаются колонки «Логин», «ФИО», «Пароль» в первой строке.'
        );
        $this->parser->parse($path, 'csv', 100);
    }

    public function testRejectsEmptyFileAndHeaderOnly(): void
    {
        try {
            $this->parser->parse($this->csv(''), 'csv', 100);
            self::fail('Пустой файл должен отклоняться');
        } catch (ImportException $e) {
            self::assertSame('Файл пуст.', $e->getMessage());
        }

        try {
            $this->parser->parse($this->csv("Логин;ФИО;Пароль\n"), 'csv', 100);
            self::fail('Файл без данных должен отклоняться');
        } catch (ImportException $e) {
            self::assertStringContainsString('не содержит строк', $e->getMessage());
        }
    }

    public function testRejectsUnsupportedExtension(): void
    {
        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('Допустимы только файлы CSV и XLSX.');
        $this->parser->parse($this->csv('x'), 'txt', 100);
    }

    private function csv(string $content): string
    {
        $path = $this->newPath();
        file_put_contents($path, $content);
        return $path;
    }

    private function newPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fc_import_');
        self::assertIsString($path);
        $this->files[] = $path;
        return $path;
    }
}

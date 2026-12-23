<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Util\Format;
use PHPUnit\Framework\TestCase;

final class FormatTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function sizes(): iterable
    {
        yield 'ноль'     => [0, '0 Б'];
        yield 'байты'    => [1023, '1023 Б'];
        yield 'килобайт' => [1024, '1 КБ'];
        yield 'дробный'  => [1536, '1.5 КБ'];
        yield 'мегабайт' => [1048576, '1 МБ'];
        yield 'гигабайт' => [1073741824, '1 ГБ'];
        yield 'два знака после запятой' => [1234567, '1.18 МБ'];
        yield 'деление именно на 1024'  => [1046529, '1022 КБ'];
        yield 'за пределами единиц'     => [2199023255552, '2048 ГБ'];
    }

    /**
     * @dataProvider sizes
     */
    public function testFileSize(int $bytes, string $expected): void
    {
        self::assertSame($expected, Format::fileSize($bytes));
    }

    public function testFileSizeAcceptsString(): void
    {
        self::assertSame('2 МБ', Format::fileSize('2097152'));
    }

    public function testDateTime(): void
    {
        self::assertSame('—', Format::dateTime(null));
        self::assertSame('—', Format::dateTime(''));
        self::assertSame('—', Format::dateTime('not a date'));
        self::assertSame('23.12.2026 09:05', Format::dateTime('2026-12-23 09:05:00'));
    }
}

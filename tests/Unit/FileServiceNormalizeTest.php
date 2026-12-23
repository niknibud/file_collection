<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Service\FileService;
use PHPUnit\Framework\TestCase;

final class FileServiceNormalizeTest extends TestCase
{
    public function testNullBecomesEmptyList(): void
    {
        self::assertSame([], FileService::normalizeFiles(null));
    }

    public function testSingleFileIsKept(): void
    {
        $file = ['name' => 'a.txt', 'type' => 'text/plain', 'tmp_name' => '/tmp/a', 'error' => UPLOAD_ERR_OK, 'size' => 3];

        self::assertSame([$file], FileService::normalizeFiles($file));
    }

    public function testSingleMissingFileIsDropped(): void
    {
        $file = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0];

        self::assertSame([], FileService::normalizeFiles($file));
    }

    public function testArrayOfFilesIsTransposedAndFiltered(): void
    {
        $field = [
            'name'     => ['a.txt', 'b.txt', 'c.txt'],
            'type'     => ['text/plain', 'text/plain', 'text/plain'],
            'tmp_name' => ['/tmp/a', '/tmp/b', '/tmp/c'],
            'error'    => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK],
            'size'     => [3, 0, 5],
        ];

        $files = FileService::normalizeFiles($field);

        self::assertCount(2, $files);
        self::assertSame('a.txt', $files[0]['name']);
        self::assertSame('/tmp/a', $files[0]['tmp_name']);
        self::assertSame('c.txt', $files[1]['name']);
        self::assertSame(5, $files[1]['size']);
    }
}

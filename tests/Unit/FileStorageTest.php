<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Storage\FileStorage;
use PHPUnit\Framework\TestCase;

final class FileStorageTest extends TestCase
{
    private FileStorage $storage;

    protected function setUp(): void
    {
        $this->storage = new FileStorage();
        $this->clearUploads();
        mkdir(UPLOAD_DIR . '1', 0777, true);
        file_put_contents(UPLOAD_DIR . '1/note.txt', 'hello');
    }

    protected function tearDown(): void
    {
        $this->clearUploads();
    }

    public function testResolveReturnsRealPathInsideUploads(): void
    {
        $expected = realpath(UPLOAD_DIR . '1/note.txt');
        self::assertSame($expected, $this->storage->resolve('1/note.txt'));
    }

    public function testResolveRejectsPathTraversal(): void
    {
        self::assertNull($this->storage->resolve('../config/config.php'));
        self::assertNull($this->storage->resolve('1/../../composer.json'));
        self::assertNull($this->storage->resolve('/etc/passwd'));
    }

    public function testResolveRejectsMissingFile(): void
    {
        self::assertNull($this->storage->resolve('1/missing.txt'));
    }

    public function testDeleteRemovesFile(): void
    {
        self::assertTrue($this->storage->delete('1/note.txt'));
        self::assertFileDoesNotExist(UPLOAD_DIR . '1/note.txt');
        self::assertFalse($this->storage->delete('1/note.txt'));
        self::assertFalse($this->storage->delete('../config/config.php'));
    }

    public function testDeleteUserDirRemovesEmptyDirectoryOnly(): void
    {
        mkdir(UPLOAD_DIR . '2', 0777, true);
        $this->storage->deleteUserDir(2);
        self::assertDirectoryDoesNotExist(UPLOAD_DIR . '2');

        // Каталог с файлами не удаляется
        $this->storage->deleteUserDir(1);
        self::assertDirectoryExists(UPLOAD_DIR . '1');
    }

    public function testAllFilesListsRelativePaths(): void
    {
        file_put_contents(UPLOAD_DIR . '1/second.txt', 'x');
        $files = $this->storage->allFiles();

        self::assertContains('1/note.txt', $files);
        self::assertContains('1/second.txt', $files);
    }

    private function clearUploads(): void
    {
        if (!is_dir(UPLOAD_DIR)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(UPLOAD_DIR, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repository\UploadRepository;
use App\Repository\UserRepository;
use App\Service\FileService;
use App\Service\StudentService;
use Tests\AppTestCase;

final class FileServiceTest extends AppTestCase
{
    private FileService $files;
    private UploadRepository $uploads;
    private UserRepository $users;

    protected function setUp(): void
    {
        $this->requireDatabase();
        $_SESSION = [];
        $this->files = $this->container()->get(FileService::class);
        $this->uploads = $this->container()->get(UploadRepository::class);
        $this->users = $this->container()->get(UserRepository::class);
    }

    public function testUploadRejectsInvalidFile(): void
    {
        $studentId = $this->createStudent('student1');

        $result = $this->files->upload($studentId, null);

        self::assertFalse($result['success']);
        self::assertNotEmpty($result['errors']);
        self::assertSame(0, $this->uploads->getStats($studentId)['file_count']);
    }

    public function testOwnerCanDownloadOwnFile(): void
    {
        $studentId = $this->createStudent('student1');
        $file = $this->seedFile($studentId, 'note.txt', 'hello');

        $found = $this->files->forDownload($file['id'], $studentId, 'student');

        self::assertNotNull($found);
        self::assertSame('note.txt', $found['original_name']);
        self::assertSame(realpath($file['absolute']), $found['full_path']);
    }

    public function testOtherStudentCannotDownloadOrSeeFile(): void
    {
        $ownerId = $this->createStudent('owner');
        $otherId = $this->createStudent('other');
        $file = $this->seedFile($ownerId, 'secret.txt', 'top secret');

        self::assertNull($this->files->forDownload($file['id'], $otherId, 'student'));
        self::assertSame([], $this->uploads->getForUser($otherId, 'student'));
    }

    public function testAdminCanDownloadAnyFile(): void
    {
        $studentId = $this->createStudent('student1');
        $adminId = (int) $this->users->insertAdmin('teacher', password_hash('Password1', PASSWORD_DEFAULT), 'Учитель', false);
        $file = $this->seedFile($studentId, 'note.txt', 'hello');

        $found = $this->files->forDownload($file['id'], $adminId, 'admin');

        self::assertNotNull($found);
        self::assertSame('Иванов И.', $found['owner_name']);
    }

    public function testDownloadFailsWhenFileMissingOnDisk(): void
    {
        $studentId = $this->createStudent('student1');
        $file = $this->seedFile($studentId, 'note.txt', 'hello');
        unlink($file['absolute']);

        self::assertNull($this->files->forDownload($file['id'], $studentId, 'student'));
    }

    public function testOwnerDeletesOwnFile(): void
    {
        $studentId = $this->createStudent('student1');
        $file = $this->seedFile($studentId, 'note.txt', 'hello');

        self::assertTrue($this->files->delete($file['id'], $studentId, 'student'));
        self::assertNull($this->uploads->findForUser($file['id'], $studentId, 'student'));
        self::assertFileDoesNotExist($file['absolute']);
    }

    public function testOtherStudentCannotDeleteFile(): void
    {
        $ownerId = $this->createStudent('owner');
        $otherId = $this->createStudent('other');
        $file = $this->seedFile($ownerId, 'note.txt', 'hello');

        self::assertFalse($this->files->delete($file['id'], $otherId, 'student'));
        self::assertNotNull($this->uploads->findForUser($file['id'], $ownerId, 'student'));
        self::assertFileExists($file['absolute']);
    }

    public function testAdminDeletesStudentFile(): void
    {
        $studentId = $this->createStudent('student1');
        $adminId = (int) $this->users->insertAdmin('teacher', password_hash('Password1', PASSWORD_DEFAULT), 'Учитель', false);
        $file = $this->seedFile($studentId, 'note.txt', 'hello');

        self::assertTrue($this->files->delete($file['id'], $adminId, 'admin'));
        self::assertFileDoesNotExist($file['absolute']);
    }

    public function testDeleteUnknownFileReturnsFalse(): void
    {
        $studentId = $this->createStudent('student1');

        self::assertFalse($this->files->delete(999, $studentId, 'student'));
    }

    public function testRepositoryStatsAndFiltering(): void
    {
        $ownerId = $this->createStudent('owner');
        $otherId = $this->createStudent('other');
        $this->seedFile($ownerId, 'a.txt', 'aaaa');
        $this->seedFile($ownerId, 'b.txt', 'bb');
        $this->seedFile($otherId, 'c.txt', 'c');

        $stats = $this->uploads->getStats($ownerId);
        self::assertSame(2, $stats['file_count']);
        self::assertSame(6, $stats['total_size']);

        $filtered = $this->uploads->getForUser($otherId, 'admin', $ownerId);
        self::assertCount(2, $filtered);
        self::assertSame('owner', $filtered[0]['owner_username']);
    }

    private function createStudent(string $username): int
    {
        $service = $this->container()->get(StudentService::class);
        self::assertTrue($service->create($username, 'Password1', 'Иванов И.', null)['success']);

        return (int) $this->users->findByUsername($username)['id'];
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

        $id = $this->uploads->insert($userId, $name, $relativePath, strlen($content), 'text/plain');

        return ['id' => $id, 'absolute' => $absolutePath];
    }
}

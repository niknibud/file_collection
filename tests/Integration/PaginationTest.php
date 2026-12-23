<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repository\ClassRepository;
use App\Repository\UploadRepository;
use App\Repository\UserRepository;
use App\Service\ClassService;
use App\Service\StudentService;
use Tests\AppTestCase;

final class PaginationTest extends AppTestCase
{
    private UserRepository $users;
    private UploadRepository $uploads;
    private StudentService $students;

    protected function setUp(): void
    {
        $this->requireDatabase();
        $this->users = $this->container()->get(UserRepository::class);
        $this->uploads = $this->container()->get(UploadRepository::class);
        $this->students = $this->container()->get(StudentService::class);
    }

    public function testSlicesStudentsByPage(): void
    {
        $this->seedStudents(['ivanov', 'petrov', 'sidorov', 'kuznetsov', 'smirnov']);

        $first = $this->users->getStudentsPage('', 2, 0);
        $second = $this->users->getStudentsPage('', 2, 2);
        $third = $this->users->getStudentsPage('', 2, 4);

        self::assertCount(2, $first);
        self::assertCount(2, $second);
        self::assertCount(1, $third);
        self::assertSame(5, $this->users->countStudents(''));

        // Без пересечений между страницами (сортировка по id DESC)
        $ids = array_merge(
            array_column($first, 'id'),
            array_column($second, 'id'),
            array_column($third, 'id')
        );
        self::assertCount(5, array_unique($ids));
    }

    public function testSearchesStudentsByUsernameFullNameAndClass(): void
    {
        $this->container()->get(ClassService::class)->create('7А', null);
        $classId = (int) $this->container()->get(ClassRepository::class)->getAll()[0]['id'];

        self::assertTrue($this->students->create('ivanov', 'Password1', 'Иванов Иван', $classId)['success']);
        self::assertTrue($this->students->create('petrov', 'Password1', 'Петров Пётр', null)['success']);

        self::assertSame(1, $this->users->countStudents('ivan'));
        self::assertSame(1, $this->users->countStudents('Пётр'));
        self::assertSame(1, $this->users->countStudents('7А'));

        $found = $this->users->getStudentsPage('Иванов', 10, 0);
        self::assertCount(1, $found);
        self::assertSame('ivanov', $found[0]['username']);
    }

    public function testSearchesUploadsAndSlicesByPage(): void
    {
        $firstId = $this->seedStudent('owner1');
        $secondId = $this->seedStudent('owner2');

        for ($i = 1; $i <= 3; $i++) {
            $this->uploads->insert($firstId, "homework_{$i}.txt", "{$firstId}/a{$i}.txt", 10, 'text/plain');
        }
        $this->uploads->insert($secondId, 'photo.jpg', "{$secondId}/b.jpg", 20, 'image/jpeg');

        // Ученик видит только свои файлы
        self::assertSame(3, $this->uploads->countForUser($firstId, 'student'));
        self::assertCount(2, $this->uploads->getForUser($firstId, 'student', null, '', 2, 0));
        self::assertSame(1, $this->uploads->countForUser($firstId, 'student', null, 'homework_1'));

        // Админ с фильтром по ученику и поиском по имени владельца
        self::assertSame(3, $this->uploads->countForUser(0, 'admin', $firstId));
        self::assertSame(1, $this->uploads->countForUser(0, 'admin', null, 'owner2'));
        self::assertSame(4, $this->uploads->countForUser(0, 'admin', null));
    }

    /**
     * @param list<string> $usernames
     */
    private function seedStudents(array $usernames): void
    {
        foreach ($usernames as $username) {
            self::assertTrue($this->students->create($username, 'Password1', 'Ученик ' . $username, null)['success']);
        }
    }

    private function seedStudent(string $username): int
    {
        self::assertTrue($this->students->create($username, 'Password1', 'Ученик', null)['success']);
        return (int) $this->users->findByUsername($username)['id'];
    }
}

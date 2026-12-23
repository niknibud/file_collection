<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repository\ClassRepository;
use App\Service\ClassService;
use Tests\AppTestCase;

final class ClassServiceTest extends AppTestCase
{
    private ClassService $classes;
    private ClassRepository $repository;

    protected function setUp(): void
    {
        $this->requireDatabase();
        $this->classes = $this->container()->get(ClassService::class);
        $this->repository = $this->container()->get(ClassRepository::class);
    }

    public function testCreatesClassWithTeacher(): void
    {
        $result = $this->classes->create('9Б', 'Петрова А. И.');

        self::assertSame(['success' => true, 'errors' => []], $result);
        $all = $this->repository->getAll();
        self::assertCount(1, $all);
        self::assertSame('9Б', $all[0]['name']);
        self::assertSame('Петрова А. И.', $all[0]['teacher_name']);
    }

    public function testRejectsEmptyName(): void
    {
        $result = $this->classes->create('   ', null);

        self::assertFalse($result['success']);
        self::assertContains('Название класса: от 1 до 20 символов.', $result['errors']);
        self::assertSame([], $this->repository->getAll());
    }

    public function testRejectsDuplicateName(): void
    {
        self::assertTrue($this->classes->create('7А', null)['success']);
        $duplicate = $this->classes->create('7А', null);

        self::assertFalse($duplicate['success']);
        self::assertContains('Класс с таким названием уже существует.', $duplicate['errors']);
    }

    public function testStudentCountIsComputedInSingleQuery(): void
    {
        $this->classes->create('7А', null);
        $classId = (int) $this->repository->getAll()[0]['id'];
        $this->container()->get(\App\Service\StudentService::class)->create('student1', 'Password1', 'Иванов И.', $classId);

        $rows = $this->repository->getAllWithStudentCount();
        self::assertSame(1, (int) $rows[0]['student_count']);
    }

    public function testDelete(): void
    {
        $this->classes->create('7А', null);
        $classId = (int) $this->repository->getAll()[0]['id'];

        self::assertTrue($this->classes->delete($classId));
        self::assertFalse($this->classes->delete($classId));
        self::assertSame([], $this->repository->getAll());
    }
}

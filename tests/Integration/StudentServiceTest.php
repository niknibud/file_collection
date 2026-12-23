<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repository\ClassRepository;
use App\Repository\UploadRepository;
use App\Repository\UserRepository;
use App\Service\ClassService;
use App\Service\StudentService;
use Tests\AppTestCase;

final class StudentServiceTest extends AppTestCase
{
    private StudentService $students;
    private UserRepository $users;
    private ClassRepository $classes;
    private UploadRepository $uploads;

    protected function setUp(): void
    {
        $this->requireDatabase();
        $this->students = $this->container()->get(StudentService::class);
        $this->users = $this->container()->get(UserRepository::class);
        $this->classes = $this->container()->get(ClassRepository::class);
        $this->uploads = $this->container()->get(UploadRepository::class);
    }

    public function testCreatesStudentWithoutClass(): void
    {
        $result = $this->students->create('student1', 'Password1', 'Иванов Иван', null);

        self::assertSame(['success' => true, 'errors' => []], $result);
        $student = $this->users->findByUsername('student1');
        self::assertNotNull($student);
        self::assertSame('student', $student['role']);
        self::assertNull($student['class_id']);
    }

    public function testCreatesStudentWithClass(): void
    {
        $this->container()->get(ClassService::class)->create('7А', null);
        $classId = (int) $this->classes->getAll()[0]['id'];

        self::assertTrue($this->students->create('student1', 'Password1', 'Иванов И.', $classId)['success']);
        self::assertSame($classId, (int) $this->users->findByUsername('student1')['class_id']);
    }

    public function testCollectsAllValidationErrors(): void
    {
        $result = $this->students->create('ab', '123', '', null);

        self::assertFalse($result['success']);
        self::assertContains('Имя пользователя: от 3 до 50 символов.', $result['errors']);
        self::assertContains('Пароль: минимум 6 символов.', $result['errors']);
        self::assertContains('Укажите ФИО.', $result['errors']);
    }

    public function testRejectsUnknownClass(): void
    {
        $result = $this->students->create('student1', 'Password1', 'Иванов И.', 999);

        self::assertFalse($result['success']);
        self::assertContains('Указанный класс не существует.', $result['errors']);
    }

    public function testNonPositiveClassIsTreatedAsAbsent(): void
    {
        $result = $this->students->create('student1', 'Password1', 'Иванов И.', 0);

        self::assertTrue($result['success']);
        self::assertNull($this->users->findByUsername('student1')['class_id']);
    }

    public function testRejectsDuplicateUsername(): void
    {
        self::assertTrue($this->students->create('student1', 'Password1', 'Иванов И.', null)['success']);
        $duplicate = $this->students->create('student1', 'Password1', 'Петров П.', null);

        self::assertFalse($duplicate['success']);
        self::assertContains('Пользователь с таким именем уже существует.', $duplicate['errors']);
    }

    public function testResetPassword(): void
    {
        $this->students->create('student1', 'Password1', 'Иванов И.', null);
        $studentId = (int) $this->users->findByUsername('student1')['id'];

        self::assertFalse($this->students->resetPassword($studentId, 'short'));
        self::assertTrue($this->students->resetPassword($studentId, 'NewPassword1'));

        $hash = (string) $this->users->findById($studentId)['password_hash'];
        self::assertTrue(password_verify('NewPassword1', $hash));
    }

    public function testResetPasswordIgnoresAdmins(): void
    {
        $adminId = $this->users->insertAdmin('teacher', password_hash('Password1', PASSWORD_DEFAULT), 'Учитель', false);

        self::assertFalse($this->students->resetPassword($adminId, 'NewPassword1'));
    }

    public function testResetPasswordRejectsUnknownUser(): void
    {
        self::assertFalse($this->students->resetPassword(999, 'NewPassword1'));
    }

    public function testDeleteRemovesStudentAndFiles(): void
    {
        $this->students->create('student1', 'Password1', 'Иванов И.', null);
        $studentId = (int) $this->users->findByUsername('student1')['id'];

        $relativePath = $studentId . '/stored.txt';
        $absolutePath = UPLOAD_DIR . $relativePath;
        if (!is_dir(dirname($absolutePath))) {
            mkdir(dirname($absolutePath), 0777, true);
        }
        file_put_contents($absolutePath, 'data');
        $this->uploads->insert($studentId, 'note.txt', $relativePath, 4, 'text/plain');

        self::assertTrue($this->students->delete($studentId));
        self::assertNull($this->users->findById($studentId));
        self::assertSame([], $this->uploads->getFilePathsByUser($studentId));
        self::assertFileDoesNotExist($absolutePath);
    }

    public function testDeleteReturnsFalseForUnknownOrAdmin(): void
    {
        self::assertFalse($this->students->delete(999));

        $adminId = $this->users->insertAdmin('teacher', password_hash('Password1', PASSWORD_DEFAULT), 'Учитель', false);
        self::assertFalse($this->students->delete($adminId));
        self::assertNotNull($this->users->findById($adminId));
    }
}

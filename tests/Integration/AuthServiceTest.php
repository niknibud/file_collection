<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Repository\UserRepository;
use App\Service\AuthService;
use App\Service\StudentService;
use Tests\AppTestCase;

final class AuthServiceTest extends AppTestCase
{
    private AuthService $auth;
    private UserRepository $users;
    private int $adminId;

    protected function setUp(): void
    {
        $this->requireDatabase();
        $_SESSION = [];
        $this->auth = $this->container()->get(AuthService::class);
        $this->users = $this->container()->get(UserRepository::class);
        $this->adminId = $this->users->insertAdmin(
            'teacher',
            password_hash('Password1', PASSWORD_DEFAULT),
            'Учитель',
            false
        );
    }

    public function testLoginSuccessFillsSession(): void
    {
        $result = $this->auth->login('teacher', 'Password1');

        self::assertSame(['success' => true, 'errors' => []], $result);
        self::assertSame($this->adminId, $_SESSION['user_id']);
        self::assertSame('admin', $_SESSION['role']);
        self::assertNotEmpty($_SESSION['auth_fingerprint']);
        self::assertTrue($this->auth->isAdmin());
    }

    public function testLoginFailureDoesNotFillSession(): void
    {
        $result = $this->auth->login('teacher', 'wrong-password');

        self::assertFalse($result['success']);
        self::assertSame(['Неверное имя пользователя или пароль.'], $result['errors']);
        self::assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function testLoginLocksAfterRepeatedFailures(): void
    {
        $locked = false;
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $result = $this->auth->login('teacher', 'wrong-password');
            if (str_contains($result['errors'][0], 'Слишком много неудачных попыток')) {
                $locked = true;
                break;
            }
        }

        self::assertTrue($locked, 'После 5 неудачных попыток вход должен блокироваться');
    }

    public function testLoginResetsFailedAttempts(): void
    {
        $this->auth->login('teacher', 'wrong-password');
        self::assertTrue($this->auth->login('teacher', 'Password1')['success']);
        self::assertNull($this->users->getLoginLockError('teacher', ''));
    }

    public function testCurrentUserInvalidatedWhenPasswordChanges(): void
    {
        $this->auth->login('teacher', 'Password1');
        self::assertNotNull($this->auth->currentUser());

        // Пароль изменён в другом месте — отпечаток сессии устарел
        $this->users->updatePassword($this->adminId, password_hash('OtherPassword1', PASSWORD_DEFAULT));
        self::assertNull($this->auth->currentUser());
        self::assertArrayNotHasKey('user_id', $_SESSION);
    }

    public function testChangePasswordForcedMinimum(): void
    {
        $forcedId = $this->users->insertAdmin(
            'forced',
            password_hash('Password1', PASSWORD_DEFAULT),
            'Временный',
            true
        );
        $this->auth->login('forced', 'Password1');

        $short = $this->auth->changePassword($forcedId, '1234567', '1234567');
        self::assertContains('Пароль: минимум 8 символов.', $short['errors']);

        $mismatch = $this->auth->changePassword($forcedId, '12345678', '87654321');
        self::assertContains('Пароли не совпадают.', $mismatch['errors']);

        $ok = $this->auth->changePassword($forcedId, '12345678', '12345678');
        self::assertSame(['success' => true, 'errors' => []], $ok);
        self::assertFalse((bool) $this->users->findById($forcedId)['must_change_password']);
        self::assertTrue(password_verify('12345678', (string) $this->users->findById($forcedId)['password_hash']));
    }

    public function testChangePasswordRejectsUnknownUser(): void
    {
        $result = $this->auth->changePassword(999, '12345678', '12345678');

        self::assertContains('Пользователь не найден.', $result['errors']);
    }

    public function testMustRedirectToPasswordChange(): void
    {
        $forcedId = $this->users->insertAdmin(
            'temp',
            password_hash('Password1', PASSWORD_DEFAULT),
            'Временный',
            true
        );
        self::assertGreaterThan(0, $forcedId);

        $this->auth->login('temp', 'Password1');
        self::assertTrue($this->auth->mustRedirectToPasswordChange('dashboard'));
        self::assertFalse($this->auth->mustRedirectToPasswordChange('profile'));
        self::assertFalse($this->auth->mustRedirectToPasswordChange('logout'));

        unset($_SESSION['user_id']);
        self::assertFalse($this->auth->mustRedirectToPasswordChange('dashboard'));
    }

    public function testPasswordChangeTarget(): void
    {
        $student = ['role' => 'student', 'must_change_password' => false];
        $admin = ['role' => 'admin', 'must_change_password' => false];
        $forced = ['role' => 'student', 'must_change_password' => true];

        self::assertSame('dashboard.php', $this->auth->passwordChangeTarget($student));
        self::assertSame('admin.php', $this->auth->passwordChangeTarget($admin));
        self::assertSame('profile.php', $this->auth->passwordChangeTarget($forced));
    }

    public function testLogoutClearsSession(): void
    {
        $this->auth->login('teacher', 'Password1');
        $this->assertNotNull($_SESSION['user_id'] ?? null);

        $this->auth->logout();
        self::assertArrayNotHasKey('user_id', $_SESSION);
        self::assertFalse($this->auth->isLoggedIn());
    }

    public function testStudentLogin(): void
    {
        $this->container()->get(StudentService::class)->create('student1', 'Password1', 'Иванов И.', null);

        self::assertTrue($this->auth->login('student1', 'Password1')['success']);
        self::assertSame('student', $_SESSION['role']);
        self::assertFalse($this->auth->isAdmin());
    }
}

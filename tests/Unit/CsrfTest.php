<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testTokenIsGeneratedAndStable(): void
    {
        $csrf = new Csrf();
        $token = $csrf->token();

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame($token, $csrf->token());
        self::assertSame($token, $_SESSION['csrf_token']);
    }

    public function testVerifyRejectsEmptyAndMissing(): void
    {
        $csrf = new Csrf();
        self::assertFalse($csrf->verify(''));
        self::assertFalse($csrf->verify(null));
        self::assertFalse($csrf->verify([]));
        self::assertFalse($csrf->verify('anything'));
    }

    public function testVerifyRejectsWrongToken(): void
    {
        $csrf = new Csrf();
        $token = $csrf->token();

        self::assertFalse($csrf->verify(str_repeat('0', 64)));
        self::assertFalse($csrf->verify($token . 'x'));
        self::assertTrue($csrf->verify($token));
    }

    public function testRegenerateInvalidatesOldToken(): void
    {
        $csrf = new Csrf();
        $old = $csrf->token();

        $csrf->regenerate();
        $new = $csrf->token();

        self::assertNotSame($old, $new);
        self::assertFalse($csrf->verify($old));
        self::assertTrue($csrf->verify($new));
    }
}

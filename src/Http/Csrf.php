<?php

declare(strict_types=1);

namespace App\Http;

/**
 * CSRF-токен в сессии.
 */
final class Csrf
{
    public function token(): string
    {
        $token = $_SESSION['csrf_token'] ?? '';
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION['csrf_token'] = $token;
        }
        return $token;
    }

    public function verify(mixed $token): bool
    {
        $expected = $_SESSION['csrf_token'] ?? '';
        if (!is_string($token) || $token === '' || !is_string($expected) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $token);
    }

    public function regenerate(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

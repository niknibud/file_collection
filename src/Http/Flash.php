<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Одноразовые уведомления в сессии.
 */
final class Flash
{
    public function set(string $type, string $message): void
    {
        $_SESSION['flash'][$type] = $message;
    }

    /**
     * @return array{message: ?string, error: ?string}
     */
    public function take(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return [
            'message' => isset($flash['message']) ? (string) $flash['message'] : null,
            'error'   => isset($flash['error']) ? (string) $flash['error'] : null,
        ];
    }
}

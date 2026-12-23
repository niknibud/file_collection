<?php

declare(strict_types=1);

namespace App\Import;

/**
 * Хранит предпросмотр импорта и его итоговый отчёт в сессии администратора.
 * Пароли в открытом виде в сессии не хранятся — только bcrypt-хэши.
 */
final class ImportSession
{
    private const PREVIEW_KEY = 'student_import_preview';
    private const REPORT_KEY = 'student_import_report';

    /**
     * @param array<string, mixed> $data
     */
    public function savePreview(int $userId, array $data): void
    {
        $_SESSION[self::PREVIEW_KEY] = [
            'token'      => bin2hex(random_bytes(32)),
            'user_id'    => $userId,
            'created_at' => time(),
            'data'       => $data,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPreview(int $userId): ?array
    {
        $stored = $_SESSION[self::PREVIEW_KEY] ?? null;
        if (!is_array($stored)) {
            return null;
        }

        $token = $stored['token'] ?? null;
        $owner = $stored['user_id'] ?? null;
        $createdAt = $stored['created_at'] ?? null;
        $data = $stored['data'] ?? null;
        if (!is_string($token) || $token === '' || !is_int($owner) || !is_int($createdAt) || !is_array($data)) {
            unset($_SESSION[self::PREVIEW_KEY]);
            return null;
        }
        if ($owner !== $userId || $createdAt + IMPORT_PREVIEW_TTL < time()) {
            unset($_SESSION[self::PREVIEW_KEY]);
            return null;
        }

        return ['token' => $token] + $data;
    }

    public function clearPreview(): void
    {
        unset($_SESSION[self::PREVIEW_KEY]);
    }

    /**
     * @param array<string, mixed> $report
     */
    public function saveReport(int $userId, array $report): void
    {
        $_SESSION[self::REPORT_KEY] = [
            'user_id' => $userId,
            'data'    => $report,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function takeReport(int $userId): ?array
    {
        $stored = $_SESSION[self::REPORT_KEY] ?? null;
        unset($_SESSION[self::REPORT_KEY]);
        if (!is_array($stored) || ($stored['user_id'] ?? null) !== $userId || !is_array($stored['data'] ?? null)) {
            return null;
        }
        /** @var array<string, mixed> $data */
        $data = $stored['data'];
        return $data;
    }
}

<?php

declare(strict_types=1);

namespace App;

use Throwable;

/**
 * Минимальный логгер без внешних зависимостей (P4, задача 4.4).
 *
 * Пишет строки в logs/app.log (каталог исключён из Git и закрыт от веба).
 * Если файл недоступен для записи, используется error_log() — на виртуальном
 * хостинге это журнал ошибок сайта, в Docker — stderr контейнера.
 *
 * Формат строки: [2026-12-22 21:00:00] [error] db.connect {"error":"..."}
 */
final class Log
{
    public const ERROR = 'error';
    public const WARNING = 'warning';
    public const INFO = 'info';

    private const MAX_LOG_SIZE = 5 * 1024 * 1024; // 5 МБ, затем ротация в app.log.1

    private static ?bool $fileUsable = null;

    /**
     * @param array<string, mixed> $context
     */
    public static function error(string $event, array $context = []): void
    {
        self::write(self::ERROR, $event, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function warning(string $event, array $context = []): void
    {
        self::write(self::WARNING, $event, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function info(string $event, array $context = []): void
    {
        self::write(self::INFO, $event, $context);
    }

    /**
     * Каталог для логов; вынесено отдельным методом, чтобы тесты/CLI могли его переопределить.
     */
    public static function directory(): string
    {
        return defined('LOG_DIR') ? LOG_DIR : BASE_DIR . '/logs';
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function write(string $level, string $event, array $context = []): void
    {
        $context = self::withRequestContext($context);
        $line = sprintf(
            '[%s] [%s] %s %s',
            date('Y-m-d H:i:s'),
            $level,
            $event,
            $context === [] ? '{}' : (json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}')
        );

        if (self::canWriteToFile()) {
            $file = self::directory() . '/app.log';
            self::rotateIfNeeded($file);
            if (@file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX) !== false) {
                return;
            }
            self::$fileUsable = false;
        }

        error_log($line);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private static function withRequestContext(array $context): array
    {
        if (PHP_SAPI === 'cli') {
            $context['cli'] = true;
            return $context;
        }
        $context += [
            'ip'     => self::serverValue('REMOTE_ADDR'),
            'method' => self::serverValue('REQUEST_METHOD'),
            'uri'    => self::serverValue('REQUEST_URI'),
            'user'   => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        ];
        return $context;
    }

    private static function serverValue(string $key): ?string
    {
        $value = $_SERVER[$key] ?? null;
        return is_string($value) && $value !== '' ? mb_substr($value, 0, 255) : null;
    }

    private static function canWriteToFile(): bool
    {
        if (self::$fileUsable !== null) {
            return self::$fileUsable;
        }

        $dir = self::directory();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            self::$fileUsable = false;
            return false;
        }
        self::$fileUsable = is_writable($dir);
        return self::$fileUsable;
    }

    private static function rotateIfNeeded(string $file): void
    {
        $size = @filesize($file);
        if ($size !== false && $size > self::MAX_LOG_SIZE) {
            @rename($file, $file . '.1');
        }
    }

    /**
     * Сброс кэша доступности каталога (используется в CLI-скриптах после смены прав).
     */
    public static function reset(): void
    {
        self::$fileUsable = null;
    }

    public static function exception(Throwable $e, string $event = 'exception'): void
    {
        self::error($event, [
            'class'   => get_class($e),
            'message' => $e->getMessage(),
            'file'    => $e->getFile(),
            'line'    => $e->getLine(),
        ]);
    }
}

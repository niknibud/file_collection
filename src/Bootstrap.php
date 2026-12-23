<?php

declare(strict_types=1);

namespace App;

use App\Http\Request;
use Throwable;

/**
 * Глобальные настройки: автозагрузка, безопасные заголовки, обработчик исключений, сессия.
 */
final class Bootstrap
{
    public static function registerAutoloader(): void
    {
        static $registered = false;
        if ($registered) {
            return;
        }
        $registered = true;

        spl_autoload_register(static function (string $class): void {
            if (!str_starts_with($class, 'App\\')) {
                return;
            }
            $relative = str_replace('\\', '/', substr($class, 4));
            $path = BASE_DIR . '/src/' . $relative . '.php';
            if (is_file($path)) {
                require $path;
            }
        });
    }

    public static function init(): void
    {
        self::registerAutoloader();

        date_default_timezone_set(APP_TIMEZONE);

        $cli = PHP_SAPI === 'cli';
        if (!$cli) {
            ini_set('display_errors', '0');
            ini_set('log_errors', '1');

            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
            // Внешний JS из layouts/static/app.js не требует inline-разрешений
            header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'");
            header('Cache-Control: private, no-store, max-age=0');
        }

        set_exception_handler(static function (Throwable $e) use ($cli): void {
            Log::exception($e, 'uncaught');
            $message = sprintf(
                'Uncaught %s: %s in %s:%d',
                get_class($e),
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            );

            if ($cli) {
                fwrite(STDERR, $message . PHP_EOL);
                exit(1);
            }

            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=utf-8');
            }
            echo '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><title>Ошибка сервера</title></head>'
                . '<body><h1>Внутренняя ошибка сервера</h1><p>Попробуйте позже.</p></body></html>';
            exit;
        });

        self::initSession();
    }

    public static function initSession(): void
    {
        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $https = Request::isHttps();
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'secure'   => $https || SESSION_COOKIE_SECURE,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
        session_start();
    }
}

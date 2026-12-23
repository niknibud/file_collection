<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Обёртка над superglobals: доступ к параметрам, файлам, методу и маршруту.
 */
final class Request
{
    public function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $_GET[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        $file = $_FILES[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    public function intParam(string $key, string $source = 'post'): int
    {
        $value = $source === 'get' ? $this->get($key) : $this->post($key);
        return is_numeric($value) ? (int) $value : 0;
    }

    public function route(): string
    {
        $forced = (string) ($_SERVER['FC_ROUTE'] ?? '');
        if ($forced !== '') {
            return $forced;
        }
        $route = (string) ($_GET['route'] ?? '');
        if ($route !== '') {
            return preg_replace('/[^a-z0-9_-]/i', '', $route) ?? 'index';
        }
        $path = (string) ($_SERVER['PATH_INFO'] ?? '');
        if ($path !== '') {
            return trim(parse_url($path, PHP_URL_PATH) ?? '', '/');
        }
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
        return $script === 'index.php' ? 'index' : preg_replace('/\.php$/', '', $script) ?? 'index';
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    public static function isHttps(): bool
    {
        return (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }
}

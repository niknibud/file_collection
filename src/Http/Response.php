<?php

declare(strict_types=1);

namespace App\Http;

use App\View;

/**
 * Формирование HTTP-ответов: редирект, рендер шаблона, скачивание файла.
 */
final class Response
{
    public function redirect(string $location, int $status = 302): void
    {
        header('Location: ' . $location, true, $status);
        exit;
    }

    public function status(int $code): void
    {
        http_response_code($code);
    }

    public function render(View $view, string $template, array $data = []): void
    {
        echo $view->render($template, $data);
    }

    public function errorPage(int $status, string $title, string $message): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
        }
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE);
        echo '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><title>' . $e($title) . '</title></head>'
            . '<body><h1>' . $e($title) . '</h1><p>' . $e($message) . '</p></body></html>';
        exit;
    }

    public function download(string $fullPath, string $originalName, int|string|null $size = null): void
    {
        $safeAscii = preg_replace('/[^\x20-\x7E]/', '_', $originalName) ?? 'file';
        $safeAscii = str_replace(['"', '\\', ';', "\r", "\n"], '_', $safeAscii);
        $actualSize = filesize($fullPath);

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safeAscii . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
        header('Content-Length: ' . ($actualSize !== false ? $actualSize : ($size ?? 0)));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');

        if (readfile($fullPath) === false) {
            error_log('Ошибка чтения файла при скачивании: ' . $fullPath);
        }
        exit;
    }
}

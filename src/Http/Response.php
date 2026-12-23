<?php

declare(strict_types=1);

namespace App\Http;

use App\Log;
use App\View;

/**
 * Формирование HTTP-ответов: редирект, рендер шаблона, скачивание файла.
 */
final class Response
{
    public function redirect(string $location, int $status = 302): never
    {
        header('Location: ' . $location, true, $status);
        exit;
    }

    public function status(int $code): void
    {
        http_response_code($code);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(View $view, string $template, array $data = []): void
    {
        echo $view->render($template, $data);
    }

    /**
     * JSON-ответ (для XHR-загрузки с прогрессом).
     *
     * @param array<string, mixed> $data
     */
    public function json(array $data, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo (string) json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function errorPage(int $status, string $title, string $message): never
    {        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
        }
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE);
        echo '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><title>' . $e($title) . '</title></head>'
            . '<body><h1>' . $e($title) . '</h1><p>' . $e($message) . '</p></body></html>';
        exit;
    }

    public function download(string $fullPath, string $originalName, int|string|null $size = null): never
    {
        $safeAscii = preg_replace('/[^\x20-\x7E]/', '_', $originalName) ?? 'file';
        $safeAscii = str_replace(['"', '\\', ';', "\r", "\n"], '_', $safeAscii);
        $actualSize = filesize($fullPath);
        $total = $actualSize !== false ? $actualSize : (int) ($size ?? 0);
        $mtime = @filemtime($fullPath);
        $etag = '"' . md5($total . ':' . ($mtime !== false ? $mtime : 0)) . '"';

        if ($mtime !== false) {
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        }
        header('ETag: ' . $etag);

        // Повторный запрос неизменённого файла — пустой ответ 304
        $ifNoneMatch = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        if ($ifNoneMatch === $etag || $ifNoneMatch === '*') {
            http_response_code(304);
            exit;
        }

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safeAscii . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Referrer-Policy: no-referrer');
        header('Accept-Ranges: bytes');

        // P4, задача 4.6: докачка/перемотка больших файлов через Range (206 / 416)
        $range = self::parseRange($_SERVER['HTTP_RANGE'] ?? null, $actualSize !== false ? $total : null);

        if ($range === false) {
            http_response_code(416);
            header('Content-Range: bytes */' . $total);
            exit;
        }

        if ($range !== null) {
            [$start, $end] = $range;
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $total);
            header('Content-Length: ' . ($end - $start + 1));
            self::streamPartial($fullPath, $start, $end - $start + 1);
            exit;
        }

        header('Content-Length: ' . $total);

        if (readfile($fullPath) === false) {
            Log::error('file.read_failed', ['path' => $fullPath]);
        }
        exit;
    }

    /**
     * Разбор заголовка Range для одиночного диапазона (multipart-диапазоны не поддерживаются).
     *
     * @return array{0:int,1:int}|false|null  [start, end]; false — диапазон неудовлетворим (416);
     *                                        null — отдавать файл целиком
     */
    private static function parseRange(?string $header, ?int $total): array|false|null
    {
        if ($header === null || $total === null || $total <= 0) {
            return null;
        }
        // Обрабатываем только простой одиночный диапазон, остальное игнорируем
        if (!preg_match('/^bytes=(\d*)-(\d*)$/i', trim($header), $m)) {
            return null;
        }

        [$startRaw, $endRaw] = [$m[1], $m[2]];
        if ($startRaw === '' && $endRaw === '') {
            return null;
        }

        if ($startRaw === '') {
            // Суффиксный диапазон: последние N байт
            $suffix = (int) $endRaw;
            if ($suffix === 0) {
                return false;
            }
            $start = max(0, $total - $suffix);
            $end = $total - 1;
        } else {
            $start = (int) $startRaw;
            $end = $endRaw === '' ? $total - 1 : min((int) $endRaw, $total - 1);
        }

        if ($start >= $total || $start > $end) {
            return false;
        }

        return [$start, $end];
    }

    private static function streamPartial(string $fullPath, int $start, int $length): void
    {
        $handle = @fopen($fullPath, 'rb');
        if ($handle === false) {
            Log::error('file.read_failed', ['path' => $fullPath, 'offset' => $start]);
            return;
        }
        if (fseek($handle, $start) !== 0) {
            fclose($handle);
            Log::error('file.seek_failed', ['path' => $fullPath, 'offset' => $start]);
            return;
        }
        $remaining = $length;
        while ($remaining > 0 && !feof($handle)) {
            $chunk = fread($handle, (int) min(8192, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
        fclose($handle);
    }
}

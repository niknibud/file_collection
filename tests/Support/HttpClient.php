<?php

declare(strict_types=1);

namespace Tests\Support;

use CURLFile;
use RuntimeException;

/**
 * Мини-клиент на ext-curl с поддержкой cookie-jar (для тестов через php -S).
 */
final class HttpClient
{
    private string $cookieFile;

    public function __construct(private readonly string $baseUrl)
    {
        $file = tempnam(sys_get_temp_dir(), 'fc_http_');
        $this->cookieFile = $file !== false ? $file : sys_get_temp_dir() . '/fc_http.cookies';
    }

    public function get(string $path, array $headers = []): HttpResponse
    {
        return $this->send('GET', $path, null, $headers);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    public function post(string $path, array $fields, array $headers = []): HttpResponse
    {
        return $this->send('POST', $path, $fields, $headers);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $files ключ поля => путь к файлу
     * @param array<string, string> $headers
     */
    public function postMultipart(string $path, array $fields, array $files, array $headers = []): HttpResponse
    {
        foreach ($files as $field => $file) {
            $fields[$field] = new CURLFile($file);
        }

        return $this->send('POST', $path, $fields, $headers);
    }

    public function sessionId(): ?string
    {
        $lines = @file($this->cookieFile) ?: [];
        foreach ($lines as $rawLine) {
            $line = rtrim($rawLine, "\r\n");
            if ($line === '') {
                continue;
            }
            // curl помечает HttpOnly-cookie префиксом #HttpOnly_
            if (str_starts_with($line, '#HttpOnly_')) {
                $line = substr($line, strlen('#HttpOnly_'));
            } elseif (str_starts_with($line, '#')) {
                continue;
            }
            $parts = explode("\t", $line);
            if (count($parts) >= 7 && $parts[5] === 'PHPSESSID') {
                return $parts[6];
            }
        }

        return null;
    }

    public function csrfToken(string $path = '/login.php'): string
    {
        $body = $this->get($path)->body;
        if (preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $body, $matches) === 1) {
            return $matches[1];
        }

        throw new RuntimeException('CSRF-токен не найден на странице ' . $path);
    }

    /**
     * @param array<string, string>|null $fields
     * @param array<string, string> $headers
     */
    private function send(string $method, string $path, ?array $fields = null, array $headers = []): HttpResponse
    {
        $responseHeaders = [];
        $status = 0;

        $handle = curl_init($this->baseUrl . $path);
        if ($handle === false) {
            throw new RuntimeException('Не удалось инициализировать curl');
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders, &$status): int {
                $trimmed = trim($line);
                if ($trimmed === '') {
                    return strlen($line);
                }
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $trimmed, $matches) === 1) {
                    $status = (int) $matches[1];
                    return strlen($line);
                }
                $separator = strpos($line, ':');
                if ($separator !== false) {
                    $name = strtolower(trim(substr($line, 0, $separator)));
                    $responseHeaders[$name][] = trim(substr($line, $separator + 1));
                }
                return strlen($line);
            },
        ]);

        if ($headers !== []) {
            $prepared = [];
            foreach ($headers as $name => $value) {
                $prepared[] = $name . ': ' . $value;
            }
            curl_setopt($handle, CURLOPT_HTTPHEADER, $prepared);
        }

        if ($method === 'POST') {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, $fields ?? []);
        }

        $body = curl_exec($handle);
        if ($body === false) {
            $error = curl_error($handle);
            curl_close($handle);
            throw new RuntimeException('HTTP-запрос не удался: ' . $error);
        }
        curl_close($handle);

        return new HttpResponse($status, $responseHeaders, (string) $body);
    }
}

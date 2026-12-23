<?php

declare(strict_types=1);

namespace App;

use Throwable;

/**
 * Простой рендерер PHP-шаблонов с экранированием и общим layout.
 */
final class View
{
    public function __construct(private readonly string $baseDir)
    {
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $content = $this->capture($this->baseDir . '/' . $template . '.php', $data);
        $data['content'] = $content;
        return $this->capture($this->baseDir . '/layout.php', $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function partial(string $name, array $data = []): string
    {
        return $this->capture($this->baseDir . '/partials/' . $name . '.php', $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function capture(string $path, array $data): string
    {
        if (!is_file($path)) {
            throw new \RuntimeException('Шаблон не найден: ' . $path);
        }
        extract($data, EXTR_SKIP);
        $e = self::e(...);
        ob_start();
        try {
            require $path;
        } catch (Throwable $t) {
            ob_end_clean();
            throw $t;
        }
        return ob_get_clean();
    }
}

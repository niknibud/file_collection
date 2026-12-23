<?php

declare(strict_types=1);

namespace App\Util;

/**
 * Безопасная работа с URL (защита от open redirect).
 */
final class Url
{
    /**
     * Проверяет, что путь можно безопасно использовать для внутреннего редиректа.
     * Разрешены только относительные пути внутри сайта: начинаются с одного "/",
     * без схемы, без "//" (protocol-relative), без обратных слэшей и переводов строк.
     */
    public static function safeRedirectTarget(?string $uri): ?string
    {
        if (!is_string($uri) || $uri === '') {
            return null;
        }
        // Только внутренние пути: один ведущий "/", без схемы и protocol-relative "//"
        if (!str_starts_with($uri, '/') || str_starts_with($uri, '//')) {
            return null;
        }
        // Без обратных слэшей и управляющих символов (защита от инъекции в заголовок Location)
        if (str_contains($uri, '\\') || preg_match('/[\x00-\x1F\x7F]/', $uri) === 1) {
            return null;
        }
        return $uri;
    }
}

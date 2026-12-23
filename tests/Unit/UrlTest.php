<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Util\Url;
use PHPUnit\Framework\TestCase;

final class UrlTest extends TestCase
{
    /**
     * @return iterable<string, array{?string}>
     */
    public static function unsafeTargets(): iterable
    {
        yield 'пусто'                 => [''];
        yield 'null'                  => [null];
        yield 'абсолютный URL'        => ['https://evil.example/'];
        yield 'protocol-relative'     => ['//evil.example/'];
        yield 'без слэша'             => ['admin.php'];
        yield 'обратный слэш'         => ['/\\evil'];
        yield 'перевод строки'        => ["/login\r\nSet-Cookie: x=1"];
        yield 'схема javascript'      => ['javascript:alert(1)'];
        yield 'пробел в начале'       => [' /admin.php'];
    }

    /**
     * @dataProvider unsafeTargets
     */
    public function testRejectsUnsafeTargets(?string $uri): void
    {
        self::assertNull(Url::safeRedirectTarget($uri));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeTargets(): iterable
    {
        yield 'корень'          => ['/'];
        yield 'страница'        => ['/admin.php?tab=students'];
        yield 'с query'         => ['/admin.php?tab=files&student_id=7&q=Иванов'];
        yield 'вложенный путь'  => ['/download.php?id=3'];
    }

    /**
     * @dataProvider safeTargets
     */
    public function testAcceptsInternalPaths(string $uri): void
    {
        self::assertSame($uri, Url::safeRedirectTarget($uri));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Util\Paginator;
use PHPUnit\Framework\TestCase;

final class PaginatorTest extends TestCase
{
    public function testComputesPagesAndOffset(): void
    {
        $paginator = new Paginator(45, 20, 2);

        self::assertSame(45, $paginator->total);
        self::assertSame(3, $paginator->pages);
        self::assertSame(2, $paginator->page);
        self::assertSame(20, $paginator->offset);
        self::assertTrue($paginator->hasPrev());
        self::assertTrue($paginator->hasNext());
    }

    public function testClampsPageIntoRange(): void
    {
        self::assertSame(1, (new Paginator(45, 20, 0))->page);
        self::assertSame(3, (new Paginator(45, 20, 99))->page);
        self::assertSame(40, (new Paginator(45, 20, 99))->offset);
    }

    public function testEmptyResultAlwaysHasSinglePage(): void
    {
        $paginator = new Paginator(0, 20, 5);

        self::assertSame(1, $paginator->pages);
        self::assertSame(1, $paginator->page);
        self::assertSame(0, $paginator->offset);
        self::assertFalse($paginator->hasPrev());
        self::assertFalse($paginator->hasNext());
    }

    public function testWindowAroundCurrentPage(): void
    {
        self::assertSame([1, 2, 3], (new Paginator(45, 20, 2))->window());
        self::assertSame([1], (new Paginator(10, 20, 1))->window());
        self::assertSame([1, 2, 3, 4, 5], (new Paginator(100, 20, 3))->window());
        // Радиус по умолчанию — 2 (окно из пяти страниц)
        self::assertSame([48, 49, 50, 51, 52], (new Paginator(1000, 10, 50))->window());
    }

    public function testNonPositivePerPageFallsBackToOne(): void
    {
        $paginator = new Paginator(45, 0, 2);

        self::assertSame(45, $paginator->pages);
        self::assertSame(2, $paginator->page);
        self::assertSame(1, $paginator->offset);
    }
}

<?php

declare(strict_types=1);

namespace App\Util;

/**
 * Постраничная навигация: вычисляет число страниц, смещение и границы.
 */
final class Paginator
{
    public readonly int $page;
    public readonly int $pages;
    public readonly int $offset;

    public function __construct(
        public readonly int $total,
        public readonly int $perPage,
        int $page,
    ) {
        $perPage = max(1, $perPage);
        $this->pages = max(1, (int) ceil($total / $perPage));
        $this->page = min(max(1, $page), $this->pages);
        $this->offset = ($this->page - 1) * $perPage;
    }

    public function hasPrev(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pages;
    }

    /**
     * Номера страниц для панели навигации (окно вокруг текущей).
     *
     * @return list<int>
     */
    public function window(int $radius = 2): array
    {
        $start = max(1, $this->page - $radius);
        $end = min($this->pages, $this->page + $radius);
        return range($start, $end);
    }
}

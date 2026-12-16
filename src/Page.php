<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer;

use InvalidArgumentException;

/**
 * @template TItem of array<string, mixed>
 */
final class Page
{
    /**
     * @param list<TItem> $items
     */
    public function __construct(
        public readonly array $items,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
    ) {
        if ($total < 0 || $page < 1 || $perPage < 1) {
            throw new InvalidArgumentException('Page totals must be non-negative and page sizes must be positive.');
        }
    }

    public function totalPages(): int
    {
        return intdiv($this->total, $this->perPage) + ($this->total % $this->perPage === 0 ? 0 : 1);
    }

    public function hasPreviousPage(): bool
    {
        return $this->page > 1;
    }

    public function hasNextPage(): bool
    {
        return $this->page < $this->totalPages();
    }
}

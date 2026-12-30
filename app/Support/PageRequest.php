<?php

declare(strict_types=1);

namespace App\Support;

final class PageRequest
{
    public function __construct(
        public readonly int $page,
        public readonly int $perPage,
        public readonly string $sortColumn,
        public readonly string $sortDirection,
        public readonly int $offset
    ) {
    }
}

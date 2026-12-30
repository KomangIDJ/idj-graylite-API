<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\HttpException;

final class Paginator
{
    public const DEFAULT_PAGE = 1;
    public const DEFAULT_PER_PAGE = 25;
    public const MAX_PER_PAGE = 100;
    public const DEFAULT_SORT = '-id';

    /**
     * @param array<string, mixed> $query
     * @param list<string> $sortableColumns logical column names allowed for sorting
     */
    public function parse(array $query, array $sortableColumns): PageRequest
    {
        $page = $this->parsePositiveInt($query['page'] ?? null, self::DEFAULT_PAGE, 'page must be a positive integer');
        $perPage = $this->parsePositiveInt(
            $query['per_page'] ?? null,
            self::DEFAULT_PER_PAGE,
            'per_page must be 1-100'
        );

        if ($perPage > self::MAX_PER_PAGE) {
            throw HttpException::badRequest('validation_failed', 'per_page must be 1-100');
        }

        $sort = $query['sort'] ?? self::DEFAULT_SORT;
        if (!is_string($sort) || $sort === '') {
            throw HttpException::badRequest('validation_failed', 'sort is not allowed');
        }

        $direction = 'ASC';
        $column = $sort;
        if (str_starts_with($sort, '-')) {
            $direction = 'DESC';
            $column = substr($sort, 1);
        }

        if ($column === '' || !in_array($column, $sortableColumns, true)) {
            throw HttpException::badRequest('validation_failed', 'sort is not allowed');
        }

        return new PageRequest($page, $perPage, $column, $direction, ($page - 1) * $perPage);
    }

    /**
     * @return array{page: int, per_page: int, total: int, total_pages: int}
     */
    public function meta(PageRequest $pageRequest, int $total): array
    {
        $totalPages = $total === 0 ? 0 : (int) ceil($total / $pageRequest->perPage);

        return [
            'page' => $pageRequest->page,
            'per_page' => $pageRequest->perPage,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    private function parsePositiveInt(mixed $value, int $default, string $message): int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        if (!is_string($value) || preg_match('/^[0-9]+$/', $value) !== 1) {
            throw HttpException::badRequest('validation_failed', $message);
        }

        if (strlen($value) > 9 || (int) $value < 1) {
            throw HttpException::badRequest('validation_failed', $message);
        }

        return (int) $value;
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SalesRepository;
use InvalidArgumentException;

class SalesService
{
    public function __construct(private SalesRepository $salesRepository)
    {
    }

    /**
     * @param array<string, mixed> $params
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, limit: int, total_pages: int}
     */
    public function getReport(array $params): array
    {
        if (empty($params['start_date']) || empty($params['end_date'])) {
            throw new InvalidArgumentException(
                'start_date and end_date are required parameters.'
            );
        }

        // Validate date format YYYY-MM-DD
        if (
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$params['start_date']) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$params['end_date'])
        ) {
            throw new InvalidArgumentException(
                'start_date and end_date must be in YYYY-MM-DD format.'
            );
        }

        $result = $this->salesRepository->getReport($params);

        $page = max(1, (int)($params['page'] ?? 1));
        $limit = min(100, max(1, (int)($params['limit'] ?? 25)));
        $totalPages = $result['total'] > 0 ? (int)ceil($result['total'] / $limit) : 1;

        return [
            'data' => $result['data'],
            'total' => $result['total'],
            'page' => $page,
            'limit' => $limit,
            'total_pages' => $totalPages,
        ];
    }
}

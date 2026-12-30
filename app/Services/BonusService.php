<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BonusRepository;
use InvalidArgumentException;

class BonusService
{
    private const DOC_TYPE_MAP = [
        'blackbonus' => 2,
        'cashback' => 4,
    ];

    private const SELISIH_COLUMNS = [
        'selisih_year',
        'selisih_q1',
        'selisih_q2',
        'selisih_q3',
        'selisih_q4',
    ];

    public function __construct(private BonusRepository $bonusRepository)
    {
    }

    /**
     * @param array<string, mixed> $params
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, limit: int, total_pages: int}
     */
    public function getReport(array $params): array
    {
        $rawYear = isset($params['year']) ? trim((string) $params['year']) : '';
        if ($rawYear === '' || !preg_match('/^\d{4}$/', $rawYear)) {
            throw new InvalidArgumentException(
                'year is required and must be a 4-digit integer.'
            );
        }

        $year = (int) $rawYear;
        if ($year < 1900 || $year > 2100) {
            throw new InvalidArgumentException(
                'year must be between 1900 and 2100.'
            );
        }

        $rawDocType = isset($params['doc_type'])
            ? strtolower(trim((string) $params['doc_type']))
            : '';
        if ($rawDocType === '' || !isset(self::DOC_TYPE_MAP[$rawDocType])) {
            throw new InvalidArgumentException(
                'doc_type is required and must be one of: blackbonus, cashback.'
            );
        }

        $repoParams = $params;
        $repoParams['year'] = $year;
        $repoParams['doc_type'] = self::DOC_TYPE_MAP[$rawDocType];

        $result = $this->bonusRepository->getReport($repoParams);
        $data = $this->formatRows($result['data']);

        $page = max(1, (int) ($params['page'] ?? 1));
        $limit = min(100, max(1, (int) ($params['limit'] ?? 25)));
        $totalPages = $result['total'] > 0 ? (int) ceil($result['total'] / $limit) : 1;

        return [
            'data' => $data,
            'total' => $result['total'],
            'page' => $page,
            'limit' => $limit,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function formatRows(array $rows): array
    {
        $displayMap = array_flip(self::DOC_TYPE_MAP);
        $cashbackType = self::DOC_TYPE_MAP['cashback'];

        return array_map(static function (array $row) use ($displayMap, $cashbackType): array {
            $bonusType = isset($row['bonus_type']) ? (int) $row['bonus_type'] : null;
            $bonusDisplay = $bonusType !== null ? ($displayMap[$bonusType] ?? null) : null;
            $isCashback = $bonusType === $cashbackType;

            $ordered = [];
            $inserted = false;
            foreach ($row as $key => $value) {
                $ordered[$key] = ($isCashback && in_array($key, self::SELISIH_COLUMNS, true))
                    ? null
                    : $value;

                if ($key === 'bonus_type') {
                    $ordered['bonus_display'] = $bonusDisplay;
                    $inserted = true;
                }
            }

            if (!$inserted) {
                $ordered = ['bonus_display' => $bonusDisplay] + $ordered;
            }

            return $ordered;
        }, $rows);
    }
}

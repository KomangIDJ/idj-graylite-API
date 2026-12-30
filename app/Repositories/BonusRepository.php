<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use PDOStatement;

class BonusRepository
{
    private const FUNCTION_NAME = 'Sales.[fnGetBonusSummary]';

    private const ALLOWED_SORT_COLUMNS = [
        'cust_id',
        'cust_no',
        'cust_name',
        'target_year',
        'actual_year',
        'selisih_year',
        'actual_q1',
        'actual_q2',
        'actual_q3',
        'actual_q4',
    ];

    public function __construct(private PDO $db)
    {
    }

    /**
     * @param array<string, mixed> $params
     * @return array{data: array<int, array<string, mixed>>, total: int}
     */
    public function getReport(array $params): array
    {
        $year = (int) $params['year'];
        $docType = (int) $params['doc_type'];
        $custNo = isset($params['cust_no']) ? trim((string) $params['cust_no']) : null;
        $custName = isset($params['cust_name']) ? trim((string) $params['cust_name']) : null;

        $page = max(1, (int) ($params['page'] ?? 1));
        $limit = min(100, max(1, (int) ($params['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;

        $sortBy = $params['sort'] ?? 'cust_id';
        if (!in_array($sortBy, self::ALLOWED_SORT_COLUMNS, true)) {
            $sortBy = 'cust_id';
        }
        $sortDir = strtoupper((string) ($params['direction'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

        $whereClauses = [];
        $bindings = [$year, $docType];

        if ($custNo !== null && $custNo !== '') {
            $whereClauses[] = '[cust_no] LIKE ?';
            $bindings[] = '%' . $custNo . '%';
        }

        if ($custName !== null && $custName !== '') {
            $whereClauses[] = '[cust_name] LIKE ?';
            $bindings[] = '%' . $custName . '%';
        }

        $whereSql = $whereClauses !== [] ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

        $countSql = sprintf(
            'SELECT COUNT(*) AS [total] FROM %s(?, ?)%s',
            self::FUNCTION_NAME,
            $whereSql
        );
        $countStmt = $this->prepareAndExecute($countSql, $bindings);
        $total = (int) $countStmt->fetchColumn();

        $columnsList = '[bonus_type], [cust_id], [cust_no], [cust_name], '
            . '[target_year], [actual_year], '
            . '[tareget_q1], [actual_q1], [tareget_q2], [actual_q2], '
            . '[tareget_q3], [actual_q3], [tareget_q4], [actual_q4], '
            . 'ISNULL([actual_year], 0) - ISNULL([target_year], 0) AS [selisih_year], '
            . 'ISNULL([actual_q1], 0) - ISNULL([tareget_q1], 0) AS [selisih_q1], '
            . 'ISNULL([actual_q2], 0) - ISNULL([tareget_q2], 0) AS [selisih_q2], '
            . 'ISNULL([actual_q3], 0) - ISNULL([tareget_q3], 0) AS [selisih_q3], '
            . 'ISNULL([actual_q4], 0) - ISNULL([tareget_q4], 0) AS [selisih_q4]';

        $orderBySql = $sortBy === 'cust_id'
            ? sprintf('[cust_id] %s', $sortDir)
            : sprintf('[%s] %s, [cust_id] ASC', $sortBy, $sortDir);

        $dataSql = sprintf(
            'SELECT %s FROM %s(?, ?)%s ORDER BY %s OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',
            $columnsList,
            self::FUNCTION_NAME,
            $whereSql,
            $orderBySql
        );

        $dataBindings = array_merge($bindings, [$offset, $limit]);
        $dataStmt = $this->prepareAndExecute($dataSql, $dataBindings);
        $data = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'data' => $data,
            'total' => $total,
        ];
    }

    /**
     * @param list<int|string> $bindings
     */
    private function prepareAndExecute(string $sql, array $bindings): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        foreach ($bindings as $index => $value) {
            $stmt->bindValue(
                $index + 1,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }
        $stmt->execute();

        return $stmt;
    }
}

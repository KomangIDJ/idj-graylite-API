<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

class SalesRepository
{
    private const FUNCTION_NAME = 'sales.[fn_getreport]';

    private const ALLOWED_SORT_COLUMNS = [
        'so_id',
        'tanggal_so',
        'tanggal_si',
        'nomor_so',
        'nomor_si',
        'pelanggan',
        'kode_barang',
        'nama_barang',
        'revenue_netto',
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
        $startDate = $params['start_date'];
        $endDate = $params['end_date'];
        $nomorSo = $params['nomor_so'] ?? null;
        $nomorSi = $params['nomor_si'] ?? null;
        $pelanggan = $params['pelanggan'] ?? null;

        $page = max(1, (int)($params['page'] ?? 1));
        $limit = min(100, max(1, (int)($params['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;

        $sortBy = $params['sort'] ?? 'so_id';
        if (!in_array($sortBy, self::ALLOWED_SORT_COLUMNS, true)) {
            $sortBy = 'so_id';
        }
        $sortDir = strtoupper($params['direction'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';

        // Build WHERE clause over the function call
        $whereClauses = [];
        $bindings = [$startDate, $endDate];

        if ($nomorSo !== null && $nomorSo !== '') {
            $whereClauses[] = '[nomor_so] LIKE ?';
            $bindings[] = '%' . $nomorSo . '%';
        }

        if ($nomorSi !== null && $nomorSi !== '') {
            $whereClauses[] = '[nomor_si] LIKE ?';
            $bindings[] = '%' . $nomorSi . '%';
        }

        if ($pelanggan !== null && $pelanggan !== '') {
            $whereClauses[] = '[pelanggan] LIKE ?';
            $bindings[] = '%' . $pelanggan . '%';
        }

        $whereSql = '';
        if (!empty($whereClauses)) {
            $whereSql = ' WHERE ' . implode(' AND ', $whereClauses);
        }

        // Count query
        $countSql = sprintf(
            'SELECT COUNT(*) AS [total] FROM %s(?, ?)%s',
            self::FUNCTION_NAME,
            $whereSql
        );

        $stmt = $this->db->prepare($countSql);
        $stmt->execute($bindings);
        $total = (int)$stmt->fetchColumn();

        // Data query with columns list (No SELECT *)
        $columnsList = '[so_id], [so_state], [pl_id], [tipe_so], [tanggal_so], '
            . '[tanggal_si], [bulan_so], [tahun_so], [nomor_so], [nomor_si], '
            . '[si_state], [sales_no], [salesman], [cust_no], [pelanggan], '
            . '[dropship], [dropship2], [direct_dropship], [alamat], '
            . '[kota_kabupaten], [provinsi], [kategori], [keterangan_faktur], '
            . '[trans_idx], [item_id], [kode_barang], [sub_grp], [brand], '
            . '[series], [flavour], [pack], [ml], [nic], [nama_barang], '
            . '[kuantitas], [revenue_bruto], [diskon], [revenue_netto], '
            . '[cust_id], [cust_id2], [cust_id3]';

        $orderBySql = $sortBy === 'so_id'
            ? sprintf('[so_id] %s', $sortDir)
            : sprintf('[%s] %s, [so_id] ASC', $sortBy, $sortDir);

        $dataSql = sprintf(
            'SELECT %s FROM %s(?, ?)%s ORDER BY %s OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',
            $columnsList,
            self::FUNCTION_NAME,
            $whereSql,
            $orderBySql
        );

        $dataBindings = $bindings;
        $dataBindings[] = $offset;
        $dataBindings[] = $limit;

        $stmt = $this->db->prepare($dataSql);
        foreach ($dataBindings as $index => $value) {
            $paramType = (is_int($value) || $index >= count($bindings))
                ? PDO::PARAM_INT
                : PDO::PARAM_STR;
            $stmt->bindValue($index + 1, $value, $paramType);
        }
        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'data' => $data,
            'total' => $total,
        ];
    }
}

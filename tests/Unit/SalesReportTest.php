<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\SalesController;
use App\Repositories\SalesRepository;
use App\Services\SalesService;
use InvalidArgumentException;
use Nyholm\Psr7\ServerRequest;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class SalesReportTest extends TestCase
{
    public function testSalesControllerValidatesRequiredDates(): void
    {
        $service = new class extends SalesService {
            public function __construct()
            {
            }
            public function getReport(array $params): array
            {
                if (empty($params['start_date']) || empty($params['end_date'])) {
                    throw new InvalidArgumentException(
                        'start_date and end_date are required parameters.'
                    );
                }
                return [
                    'data' => [],
                    'total' => 0,
                    'page' => 1,
                    'limit' => 25,
                    'total_pages' => 1,
                ];
            }
        };

        $controller = new SalesController($service);
        $request = new ServerRequest('GET', 'http://localhost/api/v1/reports/sales');

        $response = $controller->index($request);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('error', $body['status']);
        self::assertSame('start_date and end_date are required parameters.', $body['message']);
    }

    public function testSalesControllerReturnsReportSuccessfully(): void
    {
        $service = new class extends SalesService {
            public function __construct()
            {
            }
            public function getReport(array $params): array
            {
                return [
                    'data' => [['so_id' => 1, 'nomor_so' => 'SO-001']],
                    'total' => 1,
                    'page' => 1,
                    'limit' => 25,
                    'total_pages' => 1,
                ];
            }
        };

        $controller = new SalesController($service);
        $request = (new ServerRequest('GET', 'http://localhost/api/v1/reports/sales'))
            ->withQueryParams([
                'start_date' => '2026-01-01',
                'end_date' => '2026-01-31',
            ]);

        $response = $controller->index($request);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('success', $body['status']);
        self::assertCount(1, $body['data']);
        self::assertSame('SO-001', $body['data'][0]['nomor_so']);
        self::assertSame(1, $body['pagination']['total']);
    }

    public function testSalesRepositoryDoesNotDuplicateTiebreakerColumnInOrderBy(): void
    {
        $pdo = new class extends PDO {
            /** @var list<string> */
            public array $preparedSql = [];

            public function __construct()
            {
            }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->preparedSql[] = $query;

                return new class extends PDOStatement {
                    public function __construct()
                    {
                    }

                    public function execute(?array $params = null): bool
                    {
                        return true;
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        return 0;
                    }

                    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
                    {
                        return true;
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return [];
                    }
                };
            }
        };

        $repository = new SalesRepository($pdo);
        $repository->getReport([
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ]);
        $repository->getReport([
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
            'sort' => 'tanggal_so',
            'direction' => 'DESC',
        ]);

        self::assertStringContainsString('ORDER BY [so_id] ASC OFFSET ? ROWS', $pdo->preparedSql[1]);
        self::assertStringNotContainsString('[so_id] ASC, [so_id] ASC', $pdo->preparedSql[1]);
        self::assertStringContainsString('ORDER BY [tanggal_so] DESC, [so_id] ASC OFFSET ? ROWS', $pdo->preparedSql[3]);
    }
}

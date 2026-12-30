<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\BonusController;
use App\Repositories\BonusRepository;
use App\Services\BonusService;
use InvalidArgumentException;
use Nyholm\Psr7\ServerRequest;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class BonusReportTest extends TestCase
{
    public function testBonusControllerReturns400OnValidationError(): void
    {
        $service = new class extends BonusService {
            public function __construct()
            {
            }

            public function getReport(array $params): array
            {
                throw new InvalidArgumentException(
                    'year is required and must be a 4-digit integer.'
                );
            }
        };

        $controller = new BonusController($service);
        $request = new ServerRequest('GET', 'http://localhost/api/v1/reports/bonus');

        $response = $controller->index($request);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('error', $body['status']);
        self::assertSame('year is required and must be a 4-digit integer.', $body['message']);
    }

    public function testBonusControllerReturnsReportSuccessfully(): void
    {
        $service = new class extends BonusService {
            public function __construct()
            {
            }

            public function getReport(array $params): array
            {
                return [
                    'data' => [
                        [
                            'bonus_type' => 2,
                            'bonus_display' => 'blackbonus',
                            'cust_id' => 101,
                            'cust_no' => 'C-001',
                            'cust_name' => 'PT Contoh',
                            'selisih_year' => 500000,
                        ],
                    ],
                    'total' => 1,
                    'page' => 1,
                    'limit' => 25,
                    'total_pages' => 1,
                ];
            }
        };

        $controller = new BonusController($service);
        $request = (new ServerRequest('GET', 'http://localhost/api/v1/reports/bonus'))
            ->withQueryParams([
                'year' => '2026',
                'doc_type' => 'blackbonus',
            ]);

        $response = $controller->index($request);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('success', $body['status']);
        self::assertCount(1, $body['data']);
        self::assertSame('C-001', $body['data'][0]['cust_no']);
        self::assertSame(1, $body['pagination']['total']);
    }

    public function testBonusServiceConvertsDisplayDocTypeToInteger(): void
    {
        $capturedParams = [];
        $repository = new class ($capturedParams) extends BonusRepository {
            /** @var array<int, array<string, mixed>> */
            private array $captured;

            /** @param array<int, array<string, mixed>> $captured */
            public function __construct(array &$captured)
            {
                $this->captured = &$captured;
            }

            public function getReport(array $params): array
            {
                $this->captured[] = $params;

                return [
                    'data' => [
                        [
                            'bonus_type' => (string) $params['doc_type'],
                            'cust_id' => 101,
                            'selisih_year' => 100.0,
                            'selisih_q1' => 25.0,
                            'selisih_q2' => 25.0,
                            'selisih_q3' => 25.0,
                            'selisih_q4' => 25.0,
                        ],
                    ],
                    'total' => 30,
                ];
            }
        };

        $service = new BonusService($repository);

        $blackbonusResult = $service->getReport([
            'year' => '2026',
            'doc_type' => 'BlackBonus',
            'page' => '2',
            'limit' => '10',
        ]);
        $cashbackResult = $service->getReport([
            'year' => '2026',
            'doc_type' => 'cashback',
        ]);

        self::assertSame(2026, $capturedParams[0]['year']);
        self::assertSame(2, $capturedParams[0]['doc_type']);
        self::assertSame(
            [
                'bonus_type',
                'bonus_display',
                'cust_id',
                'selisih_year',
                'selisih_q1',
                'selisih_q2',
                'selisih_q3',
                'selisih_q4',
            ],
            array_keys($blackbonusResult['data'][0])
        );
        self::assertSame('blackbonus', $blackbonusResult['data'][0]['bonus_display']);
        self::assertSame(100.0, $blackbonusResult['data'][0]['selisih_year']);
        self::assertSame(25.0, $blackbonusResult['data'][0]['selisih_q1']);
        self::assertSame(2, $blackbonusResult['page']);
        self::assertSame(10, $blackbonusResult['limit']);
        self::assertSame(3, $blackbonusResult['total_pages']);

        self::assertSame(2026, $capturedParams[1]['year']);
        self::assertSame(4, $capturedParams[1]['doc_type']);
        self::assertSame('cashback', $cashbackResult['data'][0]['bonus_display']);
        self::assertNull($cashbackResult['data'][0]['selisih_year']);
        self::assertNull($cashbackResult['data'][0]['selisih_q1']);
        self::assertNull($cashbackResult['data'][0]['selisih_q2']);
        self::assertNull($cashbackResult['data'][0]['selisih_q3']);
        self::assertNull($cashbackResult['data'][0]['selisih_q4']);
    }

    public function testBonusServiceRejectsInvalidYearAndDocType(): void
    {
        $repository = new class extends BonusRepository {
            public function __construct()
            {
            }
        };
        $service = new BonusService($repository);

        $this->expectException(InvalidArgumentException::class);
        $service->getReport(['year' => '26', 'doc_type' => 'blackbonus']);
    }

    public function testBonusServiceRejectsNumericOrUnknownDocType(): void
    {
        $repository = new class extends BonusRepository {
            public function __construct()
            {
            }
        };
        $service = new BonusService($repository);

        $this->expectException(InvalidArgumentException::class);
        $service->getReport(['year' => '2026', 'doc_type' => '2']);
    }

    public function testBonusRepositoryBuildsExplicitSqlWithFiltersAndUniqueOrderBy(): void
    {
        $pdo = new class extends PDO {
            /** @var list<string> */
            public array $preparedSql = [];

            /** @var list<list<array{param: string|int, value: mixed, type: int}>> */
            public array $boundParams = [];

            public function __construct()
            {
            }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->preparedSql[] = $query;
                $index = count($this->preparedSql) - 1;
                $this->boundParams[$index] = [];
                $boundRef = &$this->boundParams[$index];

                return new class ($boundRef) extends PDOStatement {
                    /** @var list<array{param: string|int, value: mixed, type: int}> */
                    private array $bound;

                    /** @param list<array{param: string|int, value: mixed, type: int}> $bound */
                    public function __construct(array &$bound)
                    {
                        $this->bound = &$bound;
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
                        $this->bound[] = ['param' => $param, 'value' => $value, 'type' => $type];

                        return true;
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return [];
                    }
                };
            }
        };

        $repository = new BonusRepository($pdo);
        $repository->getReport([
            'year' => 2026,
            'doc_type' => 2,
            'cust_no' => 'C-01',
            'cust_name' => 'Alpha',
            'limit' => 500,
        ]);
        $repository->getReport([
            'year' => 2026,
            'doc_type' => 4,
            'sort' => 'selisih_year',
            'direction' => 'DESC',
        ]);

        self::assertStringNotContainsString('SELECT *', $pdo->preparedSql[1]);
        self::assertStringContainsString('[cust_no] LIKE ?', $pdo->preparedSql[1]);
        self::assertStringContainsString('[cust_name] LIKE ?', $pdo->preparedSql[1]);
        self::assertStringContainsString(
            'ISNULL([actual_q1], 0) - ISNULL([tareget_q1], 0) AS [selisih_q1]',
            $pdo->preparedSql[1]
        );
        self::assertStringContainsString('ORDER BY [cust_id] ASC OFFSET ? ROWS', $pdo->preparedSql[1]);
        self::assertStringNotContainsString('[cust_id] ASC, [cust_id] ASC', $pdo->preparedSql[1]);

        // Verify int bindings for year, doc_type, offset, limit (limit clamped to 100)
        self::assertSame(PDO::PARAM_INT, $pdo->boundParams[1][0]['type']);
        self::assertSame(2026, $pdo->boundParams[1][0]['value']);
        self::assertSame(PDO::PARAM_INT, $pdo->boundParams[1][1]['type']);
        self::assertSame(2, $pdo->boundParams[1][1]['value']);
        self::assertSame('%C-01%', $pdo->boundParams[1][2]['value']);
        self::assertSame('%Alpha%', $pdo->boundParams[1][3]['value']);
        self::assertSame(PDO::PARAM_INT, $pdo->boundParams[1][4]['type']);
        self::assertSame(0, $pdo->boundParams[1][4]['value']);
        self::assertSame(PDO::PARAM_INT, $pdo->boundParams[1][5]['type']);
        self::assertSame(100, $pdo->boundParams[1][5]['value']);

        self::assertStringContainsString(
            'ORDER BY [selisih_year] DESC, [cust_id] ASC OFFSET ? ROWS',
            $pdo->preparedSql[3]
        );
    }
}

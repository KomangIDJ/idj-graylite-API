<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\HttpException;
use App\Support\Paginator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaginatorTest extends TestCase
{
    private Paginator $paginator;

    protected function setUp(): void
    {
        $this->paginator = new Paginator();
    }

    public function testDefaults(): void
    {
        $page = $this->paginator->parse([], ['id', 'username']);

        self::assertSame(1, $page->page);
        self::assertSame(25, $page->perPage);
        self::assertSame('id', $page->sortColumn);
        self::assertSame('DESC', $page->sortDirection);
        self::assertSame(0, $page->offset);
        self::assertSame(
            ['page' => 1, 'per_page' => 25, 'total' => 0, 'total_pages' => 0],
            $this->paginator->meta($page, 0)
        );
    }

    public function testCustomPaginationAndAscendingSort(): void
    {
        $page = $this->paginator->parse([
            'page' => '2',
            'per_page' => '10',
            'sort' => 'username',
        ], ['id', 'username']);

        self::assertSame(2, $page->page);
        self::assertSame(10, $page->perPage);
        self::assertSame('username', $page->sortColumn);
        self::assertSame('ASC', $page->sortDirection);
        self::assertSame(10, $page->offset);
        self::assertSame(
            ['page' => 2, 'per_page' => 10, 'total' => 21, 'total_pages' => 3],
            $this->paginator->meta($page, 21)
        );
    }

    public function testDescendingSort(): void
    {
        $page = $this->paginator->parse(['sort' => '-id'], ['id', 'username']);

        self::assertSame('id', $page->sortColumn);
        self::assertSame('DESC', $page->sortDirection);
    }

    public function testMaximumPerPageIsAllowed(): void
    {
        $page = $this->paginator->parse(['per_page' => '100'], ['id']);

        self::assertSame(100, $page->perPage);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidQueryProvider(): iterable
    {
        yield 'per_page too high' => [['per_page' => '101'], 'per_page must be 1-100'];
        yield 'per_page zero' => [['per_page' => '0'], 'per_page must be 1-100'];
        yield 'per_page negative' => [['per_page' => '-5'], 'per_page must be 1-100'];
        yield 'per_page text' => [['per_page' => 'abc'], 'per_page must be 1-100'];
        yield 'per_page array' => [['per_page' => ['10']], 'per_page must be 1-100'];
        yield 'page zero' => [['page' => '0'], 'page must be a positive integer'];
        yield 'page text' => [['page' => 'one'], 'page must be a positive integer'];
        yield 'page huge' => [['page' => '999999999999'], 'page must be a positive integer'];
        yield 'unknown sort' => [['sort' => 'password'], 'sort is not allowed'];
        yield 'injection sort' => [['sort' => 'id; DROP TABLE [System].[user.management]'], 'sort is not allowed'];
        yield 'empty minus sort' => [['sort' => '-'], 'sort is not allowed'];
        yield 'array sort' => [['sort' => ['id']], 'sort is not allowed'];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('invalidQueryProvider')]
    public function testInvalidInputIsRejected(array $query, string $expectedMessage): void
    {
        try {
            $this->paginator->parse($query, ['id', 'username']);
            self::fail('Expected validation exception was not thrown.');
        } catch (HttpException $exception) {
            self::assertSame(400, $exception->getStatus());
            self::assertSame('validation_failed', $exception->getErrorCode());
            self::assertSame($expectedMessage, $exception->getMessage());
        }
    }
}

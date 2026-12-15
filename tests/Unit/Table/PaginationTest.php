<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Table;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Pagination\Pagination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class PaginationTest extends TestCase
{
    public function testDefaults(): void
    {
        $pagination = new Pagination();

        self::assertSame(1, $pagination->page);
        self::assertSame(20, $pagination->perPage);
        self::assertNull($pagination->total);
        self::assertSame('page', $pagination->parameter);
        self::assertSame(0, $pagination->getOffset());
        self::assertFalse($pagination->hasTotal());
        self::assertFalse($pagination->hasNext());
        self::assertFalse($pagination->hasPrevious());
    }

    /**
     * @return iterable<string, array{int, int, ?int, string}>
     */
    public static function invalidConstructorArguments(): iterable
    {
        yield 'page 0' => [0, 20, null, 'page'];
        yield 'negative page' => [-1, 20, null, 'page'];
        yield 'perPage 0' => [1, 0, null, 'page'];
        yield 'negative perPage' => [1, -5, null, 'page'];
        yield 'perPage above max' => [1, Pagination::MAX_PER_PAGE + 1, null, 'page'];
        yield 'negative total' => [1, 20, -1, 'page'];
        yield 'empty parameter' => [1, 20, null, ''];
        yield 'parameter with dot' => [1, 20, null, 'users.page'];
        yield 'parameter with brackets' => [1, 20, null, 'page[users]'];
        yield 'parameter starting with digit' => [1, 20, null, '1page'];
    }

    #[DataProvider('invalidConstructorArguments')]
    public function testConstructorRejectsInvalidValues(int $page, int $perPage, ?int $total, string $parameter): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Pagination($page, $perPage, $total, $parameter);
    }

    public function testPerPageZeroMessageExplainsTheRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('between 1 and 1000');

        new Pagination(1, 0);
    }

    public function testCustomParameterIsAccepted(): void
    {
        self::assertSame('users_page', new Pagination(1, 10, null, 'users_page')->parameter);
        self::assertSame('_p-2', new Pagination(1, 10, null, '_p-2')->parameter);
    }

    public function testOffsetLastPageFromTo(): void
    {
        $pagination = new Pagination(2, 20, 45);

        self::assertSame(20, $pagination->getOffset());
        self::assertSame(3, $pagination->getLastPage());
        self::assertSame(21, $pagination->getFrom());
        self::assertSame(40, $pagination->getTo());
        self::assertTrue($pagination->hasPrevious());
        self::assertTrue($pagination->hasNext());
        self::assertTrue($pagination->hasPages());
    }

    public function testLastPageIsPartial(): void
    {
        $pagination = new Pagination(3, 20, 45);

        self::assertSame(41, $pagination->getFrom());
        self::assertSame(45, $pagination->getTo());
        self::assertTrue($pagination->hasPrevious());
        self::assertFalse($pagination->hasNext());
    }

    public function testExactMultipleOfPerPage(): void
    {
        $pagination = new Pagination(2, 20, 40);

        self::assertSame(2, $pagination->getLastPage());
        self::assertSame(40, $pagination->getTo());
        self::assertFalse($pagination->hasNext());
    }

    public function testEmptyListHasOnePageAndZeroRange(): void
    {
        $pagination = new Pagination(1, 20, 0);

        self::assertSame(1, $pagination->getLastPage());
        self::assertSame(0, $pagination->getOffset());
        self::assertSame(0, $pagination->getFrom());
        self::assertSame(0, $pagination->getTo());
        self::assertFalse($pagination->hasNext());
        self::assertFalse($pagination->hasPrevious());
        self::assertFalse($pagination->hasPages());
        self::assertSame([1], $pagination->pages());
    }

    public function testWithTotalClampsPageBeyondLastPage(): void
    {
        $pagination = new Pagination(10, 20)->withTotal(45);

        self::assertSame(3, $pagination->page);
        self::assertSame(45, $pagination->total);
        self::assertSame(40, $pagination->getOffset());
        self::assertSame(41, $pagination->getFrom());
        self::assertSame(45, $pagination->getTo());
    }

    public function testWithTotalZeroClampsToFirstPage(): void
    {
        $pagination = new Pagination(7, 20)->withTotal(0);

        self::assertSame(1, $pagination->page);
        self::assertSame(0, $pagination->getOffset());
        self::assertSame(0, $pagination->getFrom());
        self::assertSame(0, $pagination->getTo());
    }

    public function testWithTotalKeepsParameterAndIsImmutable(): void
    {
        $original = new Pagination(5, 10, null, 'comments_page');
        $withTotal = $original->withTotal(12);

        self::assertNotSame($original, $withTotal);
        self::assertSame(5, $original->page);
        self::assertNull($original->total);
        self::assertSame(2, $withTotal->page);
        self::assertSame('comments_page', $withTotal->parameter);
        self::assertSame(10, $withTotal->perPage);
    }

    public function testWithTotalRejectsNegativeTotal(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Pagination()->withTotal(-3);
    }

    public function testWithPage(): void
    {
        $pagination = new Pagination(1, 10, 25)->withPage(9);

        self::assertSame(3, $pagination->page);
    }

    public function testUnknownTotal(): void
    {
        $pagination = new Pagination(4, 10);

        self::assertSame(4, $pagination->getLastPage());
        self::assertSame(31, $pagination->getFrom());
        self::assertSame(40, $pagination->getTo());
        self::assertTrue($pagination->hasPrevious());
        self::assertFalse($pagination->hasNext());
    }

    public function testHugePageKeepsOffsetAnInteger(): void
    {
        $pagination = new Pagination(\PHP_INT_MAX, 20);

        self::assertIsInt($pagination->getOffset());
        self::assertIsInt($pagination->getTo());
        self::assertGreaterThan(0, $pagination->getOffset());
    }

    /**
     * @return iterable<string, array{int, int, int, int, list<int|null>}>
     */
    public static function pageWindows(): iterable
    {
        // page, perPage, total, window, expected
        yield 'single page' => [1, 10, 5, 5, [1]];
        yield 'all pages fit' => [2, 10, 50, 5, [1, 2, 3, 4, 5]];
        yield 'middle' => [10, 10, 200, 5, [1, null, 8, 9, 10, 11, 12, null, 20]];
        yield 'start' => [1, 10, 200, 5, [1, 2, 3, 4, 5, null, 20]];
        yield 'end' => [20, 10, 200, 5, [1, null, 16, 17, 18, 19, 20]];
        yield 'one page gap at start shows the page' => [5, 10, 200, 5, [1, 2, 3, 4, 5, 6, 7, null, 20]];
        yield 'one page gap at end shows the page' => [16, 10, 200, 5, [1, null, 14, 15, 16, 17, 18, 19, 20]];
        yield 'window 1' => [10, 10, 200, 1, [1, null, 10, null, 20]];
        yield 'even window' => [10, 10, 200, 4, [1, null, 9, 10, 11, 12, null, 20]];
        yield 'window larger than pages' => [3, 10, 60, 50, [1, 2, 3, 4, 5, 6]];
        yield 'two pages' => [2, 10, 11, 5, [1, 2]];
    }

    /**
     * @param list<int|null> $expected
     */
    #[DataProvider('pageWindows')]
    public function testPages(int $page, int $perPage, int $total, int $window, array $expected): void
    {
        self::assertSame($expected, new Pagination($page, $perPage, $total)->pages($window));
    }

    public function testPagesContainCurrentPageFirstAndLast(): void
    {
        for ($page = 1; $page <= 30; ++$page) {
            $pages = new Pagination($page, 10, 300)->pages(5);
            self::assertContains($page, $pages);
            self::assertSame(1, $pages[0]);
            self::assertSame(30, $pages[array_key_last($pages)]);
            self::assertSame(array_values(array_unique(array_filter($pages, static fn (?int $p): bool => null !== $p))), array_values(array_filter($pages, static fn (?int $p): bool => null !== $p)));
        }
    }

    public function testPagesRejectInvalidWindow(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Pagination(1, 10, 100)->pages(0);
    }

    public function testFromRequestReadsPage(): void
    {
        $pagination = Pagination::fromRequest(new Request(['page' => '3']), 10);

        self::assertSame(3, $pagination->page);
        self::assertSame(10, $pagination->perPage);
        self::assertSame('page', $pagination->parameter);
        self::assertNull($pagination->total);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidPageValues(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'text' => ['abc'];
        yield 'zero' => ['0'];
        yield 'negative' => ['-3'];
        yield 'float' => ['2.5'];
        yield 'array' => [['1']];
        yield 'nested array' => [['a' => ['b' => '2']]];
        yield 'overflow' => ['99999999999999999999999'];
        yield 'hex' => ['0x1A'];
    }

    #[DataProvider('invalidPageValues')]
    public function testFromRequestFallsBackToFirstPage(mixed $value): void
    {
        $query = null === $value ? [] : ['page' => $value];

        self::assertSame(1, Pagination::fromRequest(new Request($query))->page);
    }

    public function testFromRequestUsesCustomParameter(): void
    {
        $request = new Request(['page' => '5', 'comments_page' => '2']);

        self::assertSame(2, Pagination::fromRequest($request, 10, 'comments_page')->page);
        self::assertSame('comments_page', Pagination::fromRequest($request, 10, 'comments_page')->parameter);
    }

    public function testFromRequestPerPageParameterIsClamped(): void
    {
        self::assertSame(50, Pagination::fromRequest(new Request(['per_page' => '50']), 20, 'page', 100, 'per_page')->perPage);
        self::assertSame(100, Pagination::fromRequest(new Request(['per_page' => '5000']), 20, 'page', 100, 'per_page')->perPage);
        self::assertSame(20, Pagination::fromRequest(new Request(['per_page' => '0']), 20, 'page', 100, 'per_page')->perPage);
        self::assertSame(20, Pagination::fromRequest(new Request(['per_page' => ['x']]), 20, 'page', 100, 'per_page')->perPage);
        // Without a per-page parameter the query value is ignored.
        self::assertSame(20, Pagination::fromRequest(new Request(['per_page' => '50']), 20)->perPage);
    }

    public function testFromRequestDefaultMaxFollowsPerPage(): void
    {
        self::assertSame(200, Pagination::fromRequest(new Request(), 200)->perPage);
    }

    public function testFromRequestRejectsPerPageAboveMax(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('exceeds the maximum page size');

        Pagination::fromRequest(new Request(), 50, 'page', 20);
    }

    public function testFromRequestRejectsInvalidParameterName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Pagination::fromRequest(new Request(), 20, 'pa ge');
    }

    public function testFromRequestHugePageIsSafe(): void
    {
        $pagination = Pagination::fromRequest(new Request(['page' => (string) \PHP_INT_MAX]), 20)->withTotal(45);

        self::assertSame(3, $pagination->page);
    }
}

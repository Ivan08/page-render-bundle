<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Table;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\SchemaTool;
use PageRender\Block\TableBlock;
use PageRender\Bridge\Doctrine\DoctrinePaginator;
use PageRender\Exception\LogicException;
use PageRender\Pagination\PaginatedResult;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;
use PageRender\Tests\Fixtures\Entity\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[RequiresPhpExtension('pdo_sqlite')]
final class DoctrinePaginatorTest extends TestCase
{
    private EntityManager $entityManager;

    protected function setUp(): void
    {
        $paths = [\dirname(__DIR__, 2).'/Fixtures/Entity'];
        // doctrine/orm >= 3.5 renamed the factory and supports native lazy objects (PHP 8.4); keep the lowest supported ORM working.
        $config = method_exists(ORMSetup::class, 'createAttributeMetadataConfig')
            ? ORMSetup::createAttributeMetadataConfig($paths, true)
            : ORMSetup::createAttributeMetadataConfiguration($paths, true);
        if (method_exists($config, 'enableNativeLazyObjects')) {
            $config->enableNativeLazyObjects(true);
        }
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $this->entityManager = new EntityManager($connection, $config);
        new SchemaTool($this->entityManager)->createSchema([$this->entityManager->getClassMetadata(Product::class)]);

        // 45 products: "Product 01" .. "Product 45", price descending, two categories.
        for ($i = 1; $i <= 45; ++$i) {
            $this->entityManager->persist(new Product(\sprintf('Product %02d', $i), 1000 - $i, 0 === $i % 2 ? 'even' : 'odd'));
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    protected function tearDown(): void
    {
        $this->entityManager->close();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function strategies(): iterable
    {
        yield 'OffsetPaginator' => ['fetch'];
        yield 'legacy Paginator' => ['fetchWithLegacyPaginator'];
    }

    #[DataProvider('strategies')]
    public function testPaginatesWithTotal(string $strategy): void
    {
        $result = $this->paginate($strategy, $this->queryBuilder()->orderBy('p.name', 'ASC'), new Pagination(2, 20));

        self::assertSame(45, $result->pagination->total);
        self::assertSame(2, $result->pagination->page);
        self::assertSame(3, $result->pagination->getLastPage());
        self::assertCount(20, $result);
        self::assertSame('Product 21', self::names($result)[0]);
        self::assertSame('Product 40', self::names($result)[19]);
        self::assertContainsOnlyInstancesOf(Product::class, $result->items);
    }

    #[DataProvider('strategies')]
    public function testPageBeyondTheEndReturnsTheLastPage(string $strategy): void
    {
        $result = $this->paginate($strategy, $this->queryBuilder()->orderBy('p.name', 'ASC'), new Pagination(99, 20));

        self::assertSame(3, $result->pagination->page);
        self::assertSame(['Product 41', 'Product 42', 'Product 43', 'Product 44', 'Product 45'], self::names($result));
        self::assertSame(41, $result->pagination->getFrom());
        self::assertSame(45, $result->pagination->getTo());
    }

    #[DataProvider('strategies')]
    public function testEmptyResult(string $strategy): void
    {
        $qb = $this->queryBuilder()->where('p.category = :category')->setParameter('category', 'none');

        $result = $this->paginate($strategy, $qb, new Pagination(4, 20));

        self::assertSame(0, $result->pagination->total);
        self::assertSame(1, $result->pagination->page);
        self::assertSame([], $result->items);
    }

    #[DataProvider('strategies')]
    public function testSortReplacesExistingOrderBy(string $strategy): void
    {
        $sort = new Sort(['name' => 'p.name', 'price' => 'p.price'], 'price', Sort::ASC);

        $result = $this->paginate($strategy, $this->queryBuilder()->orderBy('p.name', 'ASC'), new Pagination(1, 3), $sort);

        // Lowest price = highest number.
        self::assertSame(['Product 45', 'Product 44', 'Product 43'], self::names($result));
        self::assertSame($sort, $result->sort);
    }

    public function testDescendingSortFromRequest(): void
    {
        $request = new Request(['sort' => 'name', 'direction' => 'DESC', 'page' => '2']);
        $sort = Sort::fromRequest($request, ['name' => 'p.name', 'price' => 'p.price']);

        $result = new DoctrinePaginator()->paginate($this->queryBuilder(), Pagination::fromRequest($request, 10), $sort);

        self::assertSame('Product 35', self::names($result)[0]);
        self::assertSame('Product 26', self::names($result)[9]);
    }

    public function testSortWithoutFieldKeepsTheQueryOrder(): void
    {
        $sort = Sort::fromRequest(new Request(['sort' => 'nope']), ['price' => 'p.price']);

        $result = new DoctrinePaginator()->paginate($this->queryBuilder()->orderBy('p.name', 'DESC'), new Pagination(1, 2), $sort);

        self::assertNull($result->sort?->field);
        self::assertSame(['Product 45', 'Product 44'], self::names($result));
    }

    public function testFiltersAndParametersAreKept(): void
    {
        $qb = $this->queryBuilder()->where('p.category = :category')->setParameter('category', 'even')->orderBy('p.name', 'ASC');

        $result = new DoctrinePaginator()->paginate($qb, new Pagination(2, 20));

        self::assertSame(22, $result->pagination->total);
        self::assertSame(['Product 42', 'Product 44'], self::names($result));
    }

    public function testQueryBuilderIsNotModified(): void
    {
        $qb = $this->queryBuilder()->orderBy('p.name', 'ASC');
        $dql = $qb->getDQL();

        new DoctrinePaginator()->paginate($qb, new Pagination(2, 5), new Sort(['price' => 'p.price'], 'price', Sort::DESC));

        self::assertSame($dql, $qb->getDQL());
        self::assertSame(0, $qb->getFirstResult());
        self::assertNull($qb->getMaxResults());
    }

    public function testFetchJoinCollectionDisabled(): void
    {
        $result = new DoctrinePaginator()->paginate($this->queryBuilder()->orderBy('p.id', 'ASC'), new Pagination(3, 10), null, false);

        self::assertSame(45, $result->pagination->total);
        self::assertSame('Product 21', self::names($result)[0]);
    }

    public function testResultFeedsTheTable(): void
    {
        $result = new DoctrinePaginator()->paginate($this->queryBuilder()->orderBy('p.name', 'ASC'), new Pagination(1, 10, null, 'products_page'));

        $block = TableBlock::fromResult($result)->column('Name', 'name');

        self::assertCount(10, $block->rows);
        self::assertSame(45, $block->getTotal());
        self::assertSame('products_page', $block->pagination?->parameter);
    }

    public function testMissingOrmIsReportedWithAnInstallHint(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('composer require doctrine/orm');

        DoctrinePaginator::assertAvailable('Doctrine\ORM\NotInstalled\QueryBuilder');
    }

    private function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('p')->from(Product::class, 'p');
    }

    /**
     * Runs one of the two fetch strategies (OffsetPaginator on doctrine/orm >= 3.7, Paginator before).
     *
     * @return PaginatedResult<mixed>
     */
    private function paginate(string $strategy, QueryBuilder $qb, Pagination $pagination, ?Sort $sort = null): PaginatedResult
    {
        $paginator = new DoctrinePaginator();
        if ('fetch' === $strategy) {
            return $paginator->paginate($qb, $pagination, $sort);
        }

        // Same steps as paginate(), forcing the legacy strategy.
        $qb = clone $qb;
        if (null !== $sort?->expression) {
            $qb->orderBy($sort->expression, strtoupper($sort->direction));
        }
        $method = new \ReflectionMethod(DoctrinePaginator::class, $strategy);
        /** @var array{list<mixed>, Pagination} $fetched */
        $fetched = $method->invoke($paginator, $qb->getQuery(), $pagination, true);

        return new PaginatedResult($fetched[0], $fetched[1], $sort);
    }

    /**
     * @param PaginatedResult<mixed> $result
     *
     * @return list<string>
     */
    private static function names(PaginatedResult $result): array
    {
        return array_map(static fn (mixed $product): string => $product instanceof Product ? $product->name : '?', $result->items);
    }
}

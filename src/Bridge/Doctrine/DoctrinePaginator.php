<?php

declare(strict_types=1);

namespace PageRender\Bridge\Doctrine;

use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\OffsetPaginator;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\ORM\Tools\Pagination\Window;
use PageRender\Exception\LogicException;
use PageRender\Pagination\PaginatedResult;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;

/**
 * Paginates a Doctrine ORM QueryBuilder:
 *
 *     $result = $paginator->paginate($repository->createQueryBuilder('u'), Pagination::fromRequest($request), Sort::fromRequest($request, ['name' => 'u.name']));
 *     TableBlock::fromResult($result)->column('Name', 'name')->sortable();
 *
 * 1. the sort expression replaces the ORDER BY of the query (only when a sort field is set);
 * 2. the items are counted first, the page is clamped to the last page (a page beyond the end shows the last page);
 * 3. the current page is fetched (correct with fetch-joined collections when $fetchJoinCollection is true).
 *
 * The given QueryBuilder is not modified. Requires doctrine/orm.
 */
final class DoctrinePaginator
{
    public function __construct()
    {
        self::assertAvailable(QueryBuilder::class);
    }

    /**
     * @param bool $fetchJoinCollection whether the query fetch-joins a collection (slower but correct counts/limits)
     *
     * @return PaginatedResult<mixed>
     */
    public function paginate(QueryBuilder $queryBuilder, Pagination $pagination, ?Sort $sort = null, bool $fetchJoinCollection = true): PaginatedResult
    {
        $queryBuilder = clone $queryBuilder;
        if (null !== $sort?->expression) {
            $queryBuilder->orderBy($sort->expression, strtoupper($sort->direction));
        }
        $query = $queryBuilder->getQuery();

        [$items, $pagination] = class_exists(OffsetPaginator::class)
            ? $this->fetch($query, $pagination, $fetchJoinCollection)
            : $this->fetchWithLegacyPaginator($query, $pagination, $fetchJoinCollection);

        return new PaginatedResult($items, $pagination, $sort);
    }

    /**
     * @internal checks that doctrine/orm is installed
     */
    public static function assertAvailable(string $class): void
    {
        if (!class_exists($class)) {
            throw new LogicException(\sprintf('%s needs doctrine/orm: run "composer require doctrine/orm".', self::class));
        }
    }

    /**
     * doctrine/orm >= 3.7: stateless OffsetPaginator.
     *
     * @param Query<array-key|null, mixed> $query
     *
     * @return array{list<mixed>, Pagination}
     */
    private function fetch(Query $query, Pagination $pagination, bool $fetchJoinCollection): array
    {
        $paginator = new OffsetPaginator($fetchJoinCollection);
        $pagination = $pagination->withTotal($paginator->getTotalCount($query));
        if (0 === $pagination->total) {
            return [[], $pagination];
        }
        $page = $paginator->paginate($query, new Window($pagination->getOffset(), $pagination->perPage));

        return [array_values($page->getItems()), $pagination];
    }

    /**
     * Older doctrine/orm versions: Tools\Pagination\Paginator (counts without the limit, fetches with it).
     *
     * @param Query<array-key|null, mixed> $query
     *
     * @return array{list<mixed>, Pagination}
     */
    private function fetchWithLegacyPaginator(Query $query, Pagination $pagination, bool $fetchJoinCollection): array
    {
        $paginator = new Paginator($query, $fetchJoinCollection);
        $pagination = $pagination->withTotal(\count($paginator));
        if (0 === $pagination->total) {
            return [[], $pagination];
        }
        $paginator->getQuery()->setFirstResult($pagination->getOffset())->setMaxResults($pagination->perPage);

        return [array_values(iterator_to_array($paginator, false)), $pagination];
    }
}

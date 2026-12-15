<?php

declare(strict_types=1);

namespace PageRender\Pagination;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Table\Sort;

/**
 * One page of items together with its pagination (total known) and the sort that was applied.
 * Returned by DoctrinePaginator; pass it to TableBlock::fromResult().
 *
 * @template-covariant T
 *
 * @implements \IteratorAggregate<int, T>
 */
final readonly class PaginatedResult implements \IteratorAggregate, \Countable
{
    /** @var list<T> */
    public array $items;

    /**
     * @param iterable<T> $items items of the current page
     *
     * @throws InvalidArgumentException when the pagination has no total
     */
    public function __construct(
        iterable $items,
        public Pagination $pagination,
        public ?Sort $sort = null,
    ) {
        if (null === $pagination->total) {
            throw new InvalidArgumentException('A paginated result needs the total number of items: pass $pagination->withTotal($count).');
        }
        $list = [];
        foreach ($items as $item) {
            $list[] = $item;
        }
        $this->items = $list;
    }

    /**
     * @return \Iterator<int, T>
     */
    public function getIterator(): \Iterator
    {
        return new \ArrayIterator($this->items);
    }

    /**
     * Number of items on the current page (see getTotal() for all pages).
     */
    public function count(): int
    {
        return \count($this->items);
    }

    /**
     * Total number of items on all pages.
     */
    public function getTotal(): int
    {
        return (int) $this->pagination->total;
    }
}

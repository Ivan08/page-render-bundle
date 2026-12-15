<?php

declare(strict_types=1);

namespace PageRender\Page;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Ordered list of breadcrumb items (duplicate labels are allowed). The last item is the current page.
 *
 * @implements \IteratorAggregate<int, BreadcrumbItem>
 */
final class Breadcrumbs implements \IteratorAggregate, \Countable
{
    /** @var list<BreadcrumbItem> */
    private array $items = [];

    /**
     * @param array<string, mixed> $params
     */
    public function add(string|TranslatableInterface $label, ?string $route = null, array $params = [], ?string $url = null): static
    {
        $this->items[] = new BreadcrumbItem($label, $route, $params, $url);

        return $this;
    }

    public function addItem(BreadcrumbItem $item): static
    {
        $this->items[] = $item;

        return $this;
    }

    /**
     * @return list<BreadcrumbItem>
     */
    public function all(): array
    {
        return $this->items;
    }

    /**
     * @return \ArrayIterator<int, BreadcrumbItem>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    public function count(): int
    {
        return \count($this->items);
    }
}

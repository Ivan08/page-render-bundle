<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Details\GridItem;
use PageRender\Exception\InvalidArgumentException;

/**
 * Responsive grid of child blocks.
 *
 *     GridBlock::create(3)
 *         ->addSpanning(DetailsBlock::create($order)->field('Number', 'number'), 2)
 *         ->add(SectionBlock::create('Customer')->add(...), SectionBlock::create('Delivery'));
 *
 * One column on small screens, two from "md", the given number from "xl" (1 to 4). A span greater than 1 makes the
 * block wider on medium screens and up (at most the number of columns).
 */
final class GridBlock extends AbstractBlock implements ContainerBlockInterface
{
    public const int MAX_COLUMNS = 4;

    public private(set) int $columns;
    /** @var list<GridItem> */
    public private(set) array $items = [];

    private function __construct(int $columns)
    {
        if ($columns < 1 || $columns > self::MAX_COLUMNS) {
            throw new InvalidArgumentException(\sprintf('Invalid number of grid columns %d: use 1 to %d.', $columns, self::MAX_COLUMNS));
        }
        $this->columns = $columns;
    }

    /**
     * @param int $columns columns on wide screens, 1 to 4
     */
    public static function create(int $columns = 2): self
    {
        return new self($columns);
    }

    public function getTemplate(): string
    {
        return '@PageRender/blocks/grid.html.twig';
    }

    /**
     * Adds blocks that take one column each.
     */
    public function add(BlockInterface ...$blocks): static
    {
        foreach ($blocks as $block) {
            $this->items[] = new GridItem($block, 1);
        }

        return $this;
    }

    /**
     * Adds a block that spans several columns on medium screens and up.
     *
     * @param int $span columns the block spans, 1 to the number of grid columns
     */
    public function addSpanning(BlockInterface $block, int $span): static
    {
        if ($span < 1 || $span > $this->columns) {
            throw new InvalidArgumentException(\sprintf('Invalid grid span %d for block "%s": use 1 to %d (the number of grid columns).', $span, $block->getId(), $this->columns));
        }
        $this->items[] = new GridItem($block, $span);

        return $this;
    }

    /**
     * @return \Generator<int, BlockInterface>
     */
    public function getChildren(): iterable
    {
        foreach ($this->items as $item) {
            yield $item->block;
        }
    }
}

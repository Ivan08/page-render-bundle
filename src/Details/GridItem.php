<?php

declare(strict_types=1);

namespace PageRender\Details;

use PageRender\Block\BlockInterface;
use PageRender\Exception\InvalidArgumentException;

/**
 * A child block of a GridBlock and the number of grid columns it spans (on wide screens).
 */
final readonly class GridItem
{
    public function __construct(
        public BlockInterface $block,
        public int $span = 1,
    ) {
        if ($span < 1) {
            throw new InvalidArgumentException(\sprintf('Invalid grid span %d: it must be at least 1.', $span));
        }
    }
}

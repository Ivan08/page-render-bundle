<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Block;

use PageRender\Block\AbstractBlock;
use PageRender\Block\BlockInterface;
use PageRender\Block\ContainerBlockInterface;

/**
 * Block with children, rendered through page_render_block().
 */
final class ContainerBlock extends AbstractBlock implements ContainerBlockInterface
{
    /** @var list<BlockInterface> */
    public private(set) array $children = [];

    public function __construct(BlockInterface ...$children)
    {
        $this->children = array_values($children);
    }

    public function getChildren(): iterable
    {
        return $this->children;
    }

    public function getTemplate(): string
    {
        return 'rendering/container_block.html.twig';
    }
}

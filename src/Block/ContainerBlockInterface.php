<?php

declare(strict_types=1);

namespace PageRender\Block;

/**
 * A block that contains other blocks. Lets the renderer walk the whole tree (assets, form status, findBlock()).
 */
interface ContainerBlockInterface extends BlockInterface
{
    /**
     * @return iterable<BlockInterface>
     */
    public function getChildren(): iterable;
}

<?php

declare(strict_types=1);

namespace PageRender\Block;

/**
 * A piece of a page. Blocks are pure data: the template renders them, runtimes/services do the work.
 *
 * Template variables: "block" (this object), "page" (the Page or null for standalone rendering) and the page variables
 * added with Page::with(). Render nested blocks with {{ page_render_block(child) }}.
 */
interface BlockInterface
{
    /** Stable DOM id / identity of the block (see AbstractBlock::id()). */
    public function getId(): string;

    /** Twig template name, e.g. "@PageRender/blocks/table.html.twig". */
    public function getTemplate(): string;
}

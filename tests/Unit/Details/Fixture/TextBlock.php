<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Details\Fixture;

use PageRender\Block\AbstractBlock;

/**
 * Minimal custom block used as a child of tabs, sections and grids in tests.
 */
final class TextBlock extends AbstractBlock
{
    public function __construct(public readonly string $text)
    {
    }

    public function getTemplate(): string
    {
        return 'details/text_block.html.twig';
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Block;

use PageRender\Block\AbstractBlock;
use PageRender\Block\AssetAwareBlockInterface;
use PageRender\Block\WidgetAwareBlockInterface;

/**
 * Block declaring its own assets and the form widgets it uses.
 */
final class AssetBlock extends AbstractBlock implements AssetAwareBlockInterface, WidgetAwareBlockInterface
{
    /**
     * @param list<string> $stylesheets
     * @param list<string> $scripts
     * @param list<string> $widgets
     */
    public function __construct(
        private readonly array $stylesheets = [],
        private readonly array $scripts = [],
        private readonly array $widgets = [],
    ) {
    }

    public function getStylesheets(): array
    {
        return $this->stylesheets;
    }

    public function getScripts(): array
    {
        return $this->scripts;
    }

    public function getWidgets(): array
    {
        return $this->widgets;
    }

    public function getTemplate(): string
    {
        return 'rendering/asset_block.html.twig';
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Block;

/**
 * A block that uses form widgets (see WidgetRegistry); their assets are added to the page automatically.
 */
interface WidgetAwareBlockInterface extends BlockInterface
{
    /** @return list<string> widget names */
    public function getWidgets(): array;
}

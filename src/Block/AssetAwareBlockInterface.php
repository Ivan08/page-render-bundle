<?php

declare(strict_types=1);

namespace PageRender\Block;

/**
 * A block that needs extra stylesheets/scripts. They are added to the page once, only when the block is on the page.
 * Paths are passed to asset() (relative public paths or absolute URLs).
 */
interface AssetAwareBlockInterface extends BlockInterface
{
    /** @return list<string> */
    public function getStylesheets(): array;

    /** @return list<string> */
    public function getScripts(): array;
}

<?php

declare(strict_types=1);

namespace PageRender\Rendering;

use PageRender\Block\AssetAwareBlockInterface;
use PageRender\Block\WidgetAwareBlockInterface;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\WidgetRegistry;
use PageRender\Page\Page;
use PageRender\Value\Html;

/**
 * Collects the stylesheets and scripts a page needs, in this order:
 *
 *  1. Page::stylesheet() / Page::script();
 *  2. for every block in Page::walkBlocks() order (children of container blocks included):
 *     AssetAwareBlockInterface::getStylesheets()/getScripts(), then the assets of the widgets returned by
 *     WidgetAwareBlockInterface::getWidgets() (see "page_render.form.widgets");
 *  3. the bundle script "bundles/pagerender/page-render.js" last, when "page_render.script" is enabled.
 *
 * Every path is added once (first occurrence wins). Assets are only added when a block that needs them is on the page.
 * Paths are passed to asset() by the page template: relative public paths ("js/editor.js") or absolute URLs.
 */
final readonly class AssetCollector
{
    /** Public path of the bundle script (installed by "assets:install" into public/bundles/pagerender/). */
    public const string SCRIPT_PATH = 'bundles/pagerender/page-render.js';

    public function __construct(
        private WidgetRegistry $widgets = new WidgetRegistry(),
        /** Whether the bundle script is added ("page_render.script"). */
        private bool $includeScript = true,
        private string $scriptPath = self::SCRIPT_PATH,
    ) {
    }

    /**
     * @return array{stylesheets: list<string>, scripts: list<string>}
     */
    public function collect(Page $page): array
    {
        $stylesheets = [];
        $scripts = [];
        self::add($stylesheets, $page->stylesheets, 'page stylesheet');
        self::add($scripts, $page->scripts, 'page script');

        foreach ($page->walkBlocks() as $block) {
            if ($block instanceof AssetAwareBlockInterface) {
                self::add($stylesheets, $block->getStylesheets(), \sprintf('stylesheet of block "%s"', $block->getId()));
                self::add($scripts, $block->getScripts(), \sprintf('script of block "%s"', $block->getId()));
            }
            if ($block instanceof WidgetAwareBlockInterface) {
                foreach ($block->getWidgets() as $name) {
                    $widget = $this->widgets->get($name);
                    self::add($stylesheets, $widget->stylesheets, \sprintf('stylesheet of widget "%s"', $name));
                    self::add($scripts, $widget->scripts, \sprintf('script of widget "%s"', $name));
                }
            }
        }

        if ($this->includeScript) {
            $scripts = array_values(array_filter($scripts, fn (string $path): bool => $path !== $this->scriptPath));
            $scripts[] = $this->scriptPath;
        }

        return ['stylesheets' => $stylesheets, 'scripts' => $scripts];
    }

    /**
     * @param list<string>    $target ordered set
     * @param iterable<mixed> $paths
     */
    private static function add(array &$target, iterable $paths, string $source): void
    {
        foreach ($paths as $path) {
            if (!\is_string($path) || '' === trim($path)) {
                throw new InvalidArgumentException(\sprintf('Invalid %s: expected a non-empty path or URL string, got %s.', $source, \is_string($path) ? 'an empty string' : '"'.get_debug_type($path).'"'));
            }
            if (null === Html::safeUrl($path, ['http', 'https'])) {
                throw new InvalidArgumentException(\sprintf('Unsafe %s "%s": use a relative public path or an http(s) URL.', $source, $path));
            }
            if (!\in_array($path, $target, true)) {
                $target[] = $path;
            }
        }
    }
}

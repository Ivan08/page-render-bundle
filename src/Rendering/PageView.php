<?php

declare(strict_types=1);

namespace PageRender\Rendering;

use PageRender\Action\ResolvedAction;
use PageRender\Action\ResolvedDropdown;

/**
 * View model of a Page for one rendering, available in the page template, the layout and every block template
 * as the "page_render" variable (null when a block is rendered standalone).
 *
 * Built by PageRenderer::createView(): labels are translated, breadcrumb URLs generated, header actions resolved
 * (hidden ones removed) and the assets of all blocks collected. Templates only print it:
 *
 *     <title>{{ page_render.title }}</title>
 *     {% for href in page_render.stylesheets %}<link rel="stylesheet" href="{{ asset(href) }}">{% endfor %}
 */
final readonly class PageView
{
    /**
     * @param list<BreadcrumbView>                  $breadcrumbs root breadcrumb (if configured) + page items; the last one is current
     * @param list<ResolvedAction|ResolvedDropdown> $actions     header actions (hidden ones are already removed)
     * @param list<string>                          $stylesheets page + block + widget stylesheets, deduplicated, for asset()
     * @param list<string>                          $scripts     page + block + widget scripts, deduplicated; the bundle script is last
     */
    public function __construct(
        /** Translated page title. */
        public string $title,
        public array $breadcrumbs = [],
        public array $actions = [],
        public array $stylesheets = [],
        public array $scripts = [],
        /** Layout template the page template extends ("page_render.layout"). */
        public string $layout = '@PageRender/layout.html.twig',
        /** True when only the Turbo frame is rendered (request header "Turbo-Frame" equals Page::$turboFrame). */
        public bool $frame = false,
        /** Locale of the request (for <html lang>), null without a request. */
        public ?string $locale = null,
    ) {
    }
}

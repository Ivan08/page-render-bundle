<?php

declare(strict_types=1);

namespace PageRender\Rendering;

/**
 * One resolved breadcrumb for templates: translated label, generated (and safe) URL, current flag.
 *
 * Templates link an item only when it is not the current one and has a URL; the current item
 * is rendered as text with aria-current="page".
 */
final readonly class BreadcrumbView
{
    public function __construct(
        /** Translated label (plain text, escaped by Twig). */
        public string $label,
        /** Generated route URL or a safe static URL; null when the item has no link (or its URL was unsafe). */
        public ?string $url = null,
        /** True for the last item: the current page. */
        public bool $current = false,
    ) {
    }
}

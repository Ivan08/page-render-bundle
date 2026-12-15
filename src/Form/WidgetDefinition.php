<?php

declare(strict_types=1);

namespace PageRender\Form;

final readonly class WidgetDefinition
{
    /**
     * @param list<string> $stylesheets
     * @param list<string> $scripts
     */
    public function __construct(
        public string $name,
        /** null for "auto" (plain form_row through the form theme) */
        public ?string $template,
        public array $stylesheets = [],
        public array $scripts = [],
    ) {
    }
}

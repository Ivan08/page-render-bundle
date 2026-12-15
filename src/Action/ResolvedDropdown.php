<?php

declare(strict_types=1);

namespace PageRender\Action;

final readonly class ResolvedDropdown
{
    public string $kind;

    /**
     * @param list<ResolvedAction> $items
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?string $icon,
        public Variant $variant,
        public bool $iconOnly,
        public array $items,
    ) {
        $this->kind = 'dropdown';
    }
}

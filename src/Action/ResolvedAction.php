<?php

declare(strict_types=1);

namespace PageRender\Action;

/**
 * View model of an Action for one rendering (URL generated, token created, labels translated).
 * Templates only print it.
 */
final readonly class ResolvedAction
{
    public string $kind;

    /**
     * @param array<string, string|int|float|bool|null> $attr
     */
    public function __construct(
        /** Unique DOM id, used for the standalone POST form (<button form="...">). */
        public string $id,
        public string $label,
        public ?string $title,
        public string $url,
        public string $method,
        public Variant $variant,
        public ?string $icon,
        public bool $iconOnly,
        public ?string $csrfToken,
        public ?string $confirm,
        public array $attr = [],
        public ?string $target = null,
    ) {
        $this->kind = 'action';
    }

    public function isPost(): bool
    {
        return Action::METHOD_POST === $this->method;
    }
}

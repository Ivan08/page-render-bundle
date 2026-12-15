<?php

declare(strict_types=1);

namespace PageRender\Page;

use PageRender\Exception\InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class BreadcrumbItem
{
    /**
     * @param array<string, mixed> $routeParams
     */
    public function __construct(
        public string|TranslatableInterface $label,
        public ?string $route = null,
        public array $routeParams = [],
        public ?string $url = null,
    ) {
        if (null !== $route && null !== $url) {
            throw new InvalidArgumentException('A breadcrumb has either a route or a URL, not both.');
        }
        if (null === $route && [] !== $routeParams) {
            throw new InvalidArgumentException('Breadcrumb route parameters can only be used together with a route.');
        }
    }

    public function hasLink(): bool
    {
        return null !== $this->route || (null !== $this->url && '' !== $this->url);
    }
}

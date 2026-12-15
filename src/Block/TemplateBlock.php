<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Page\Page;

/**
 * Renders an application template as a block (the extension point for anything the bundle has no block for).
 *
 *     TemplateBlock::create('admin/user/_stats.html.twig', ['stats' => $stats]);
 *
 * The application template is included without the caller's context and receives exactly: the page variables
 * (Page::with()), the variables given here, "block" (this block: block.id, block.cssClass), "page" (Page|null) and
 * "page_render" (page view or null). It renders its own root element. Twig autoescaping applies as usual.
 */
final class TemplateBlock extends AbstractBlock
{
    /** The application template rendered by this block (getTemplate() is the bundle wrapper template). */
    public private(set) string $templateName;
    /** @var array<string, mixed> */
    public private(set) array $vars = [];

    /**
     * @param array<string, mixed> $vars
     */
    private function __construct(string $templateName, array $vars)
    {
        if ('' === trim($templateName)) {
            throw new InvalidArgumentException('A TemplateBlock needs a template name, e.g. "admin/user/_stats.html.twig".');
        }
        $this->templateName = $templateName;
        foreach ($vars as $name => $value) {
            $this->with((string) $name, $value);
        }
    }

    /**
     * @param string               $template application template name
     * @param array<string, mixed> $vars     template variables (reserved names such as "block" or "page" are rejected)
     */
    public static function create(string $template, array $vars = []): self
    {
        return new self($template, $vars);
    }

    public function getTemplate(): string
    {
        return '@PageRender/blocks/template.html.twig';
    }

    /**
     * Adds a template variable. Reserved names (see Page::RESERVED_VARIABLES) and invalid names are rejected.
     */
    public function with(string $name, mixed $value): static
    {
        if (\in_array($name, Page::RESERVED_VARIABLES, true) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException(\sprintf('"%s" cannot be used as a TemplateBlock variable name: names must match [A-Za-z_][A-Za-z0-9_]* and "%s" are reserved.', $name, implode('", "', Page::RESERVED_VARIABLES)));
        }
        $this->vars[$name] = $value;

        return $this;
    }
}

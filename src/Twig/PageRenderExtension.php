<?php

declare(strict_types=1);

namespace PageRender\Twig;

use PageRender\Value\Html;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFunction;

/**
 * Core Twig API of the bundle. Every function is prefixed with "page_render_".
 *
 * Area extensions (table, form, details, rendering) add their own functions in their own classes.
 */
final class PageRenderExtension extends AbstractExtension implements GlobalsInterface
{
    /**
     * @param array<string, mixed> $config exposed to templates as "page_render_config"
     */
    public function __construct(private readonly array $config = [])
    {
    }

    public function getFunctions(): array
    {
        return [
            // Escaped Markup of a value after formatters: page_render_value(value, [formatters], row)
            new TwigFunction('page_render_value', [ValueRuntime::class, 'value'], ['needs_environment' => true]),
            // Escaped Markup of row.path after formatters: page_render_path(row, 'author.name', [formatters])
            new TwigFunction('page_render_path', [ValueRuntime::class, 'path'], ['needs_environment' => true]),
            // Label text (TranslatableInterface translated, string as is): page_render_text(label)
            new TwigFunction('page_render_text', [ValueRuntime::class, 'text']),
            // Safe JSON for data-* attributes and <script type="application/json">
            new TwigFunction('page_render_json', [ValueRuntime::class, 'json']),
            // Validated + escaped HTML attributes (leading space included): <a{{ page_render_attrs({title: t, 'data-x': y}) }}>
            new TwigFunction('page_render_attrs', [Html::class, 'attributes'], ['is_safe' => ['html']]),
            // Renders a block in an isolated context: page_render_block(block[, {extra: vars}])
            new TwigFunction('page_render_block', [BlockRuntime::class, 'renderBlock'], ['needs_environment' => true, 'needs_context' => true, 'is_safe' => ['html']]),
            // ResolvedAction|ResolvedDropdown|null
            new TwigFunction('page_render_action', [ActionRuntime::class, 'action']),
            // list<ResolvedAction|ResolvedDropdown> (hidden ones removed)
            new TwigFunction('page_render_actions', [ActionRuntime::class, 'actions']),
            new TwigFunction('page_render_row_action', [ActionRuntime::class, 'rowAction']),
            new TwigFunction('page_render_row_actions', [ActionRuntime::class, 'rowActions']),
            new TwigFunction('page_render_is_granted', [ActionRuntime::class, 'isGranted']),
            // Application icon template "@PageRender/icons/<name>.svg.twig" or null (unknown names throw in debug mode)
            new TwigFunction('page_render_icon_template', [ComponentHelper::class, 'iconTemplate'], ['needs_environment' => true]),
            // rel of a link/form opened in another window: page_render_link_rel(target, url, attr.rel ?? null[, noreferrer = true])
            new TwigFunction('page_render_link_rel', [ComponentHelper::class, 'linkRel']),
        ];
    }

    public function getGlobals(): array
    {
        return ['page_render_config' => $this->config];
    }
}

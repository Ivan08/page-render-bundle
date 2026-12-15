<?php

declare(strict_types=1);

namespace PageRender\Form\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig API of form blocks (lazy runtime, see FormRuntime). Used by the bundle templates; application templates
 * normally only need page_render_widget().
 */
final class FormExtension extends AbstractExtension
{
    /**
     * Twig functions of the form area (implemented by FormRuntime).
     *
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            // Validated layout of a FormBlock / TabbedFormBlock (PageRender\Form\Layout\FormLayout): page_render_form_layout(block)
            new TwigFunction('page_render_form_layout', [FormRuntime::class, 'layout']),
            // Number of unrendered form views with errors (detects errors rendered by template tabs): page_render_form_pending_errors(form)
            new TwigFunction('page_render_form_pending_errors', [FormRuntime::class, 'pendingErrors']),
            // Reset link of a form block as a ResolvedAction, or null: page_render_form_reset(block, turbo_frame = null)
            new TwigFunction('page_render_form_reset', [FormRuntime::class, 'reset']),
            // Action of the <form>: the FormType action, otherwise the current URL (works inside lazy Turbo frames): page_render_form_action(block)
            new TwigFunction('page_render_form_action', [FormRuntime::class, 'formAction']),
            // Hidden inputs ({name, value}) keeping other query parameters when a GET filter is applied: page_render_form_query_fields(block)
            new TwigFunction('page_render_form_query_fields', [FormRuntime::class, 'queryFields']),
            // Number of filled fields of a submitted filter: page_render_form_active_filters(block)
            new TwigFunction('page_render_form_active_filters', [FormRuntime::class, 'activeFilters']),
            // Index of the next collection item (data-index): page_render_form_next_index(collection_view)
            new TwigFunction('page_render_form_next_index', [FormRuntime::class, 'nextIndex']),
            // WidgetDefinition of a registered widget (template, stylesheets, scripts): page_render_widget('switch')
            new TwigFunction('page_render_widget', [FormRuntime::class, 'widget']),
        ];
    }
}

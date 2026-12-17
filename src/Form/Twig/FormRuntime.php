<?php

declare(strict_types=1);

namespace PageRender\Form\Twig;

use PageRender\Action\Action;
use PageRender\Action\ActionResolver;
use PageRender\Action\ResolvedAction;
use PageRender\Action\Variant;
use PageRender\Block\FormBlock;
use PageRender\Exception\LogicException;
use PageRender\Form\AbstractFormBlock;
use PageRender\Form\Layout\FormLayout;
use PageRender\Form\Layout\FormLayoutResolver;
use PageRender\Form\WidgetDefinition;
use PageRender\Form\WidgetRegistry;
use PageRender\Pagination\QueryUrlGenerator;
use PageRender\Value\ValueRenderer;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Runtime of the form Twig functions (see FormExtension).
 */
final class FormRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private readonly FormLayoutResolver $layoutResolver,
        private readonly WidgetRegistry $widgets,
        private readonly ValueRenderer $values,
        private readonly ?ActionResolver $actions = null,
        private readonly ?RequestStack $requestStack = null,
    ) {
    }

    /**
     * The validated layout of a form block (rows, tabs, configured fields).
     */
    public function layout(AbstractFormBlock $block): FormLayout
    {
        return $this->layoutResolver->resolve($block);
    }

    /**
     * Number of form views (the form and all its descendants) that have errors and are not rendered yet.
     * Comparing the value before and after rendering a template tells whether it rendered fields with errors.
     */
    public function pendingErrors(FormView $form): int
    {
        $count = 0;
        $stack = [$form];
        while ([] !== $stack) {
            $view = array_pop($stack);
            $errors = $view->vars['errors'] ?? [];
            if (!$view->isRendered() && is_countable($errors) && \count($errors) > 0) {
                ++$count;
            }
            foreach ($view->children as $child) {
                $stack[] = $child;
            }
        }

        return $count;
    }

    /**
     * The reset link of a form block as a resolved action (null: no reset link).
     *
     * @param string|null $turboFrame id of the Turbo frame the block is rendered in (Page::turboFrame()): the default
     *                                reset link (the current URL without the form parameters) then gets
     *                                data-turbo-frame="{id}" and reloads only the frame. A reset URL or Action given to
     *                                AbstractFormBlock::reset() is left as is (it may point to another page).
     */
    public function reset(AbstractFormBlock $block, ?string $turboFrame = null): ?ResolvedAction
    {
        $reset = $block->reset;
        if (false === $reset) {
            return null;
        }
        if ($reset instanceof Action) {
            $actions = $this->actions ?? throw new LogicException('A reset Action needs the ActionResolver service.');
            $resolved = $actions->resolve($reset);

            return $resolved instanceof ResolvedAction ? $resolved : null;
        }
        $attr = [];
        if (true === $reset) {
            $url = $this->currentUrlWithout($this->formParameters($block->getFormView()), $block instanceof FormBlock ? $block->pageParameters : []);
            if (null === $url) {
                return null;
            }
            if (null !== $turboFrame && '' !== $turboFrame) {
                $attr['data-turbo-frame'] = $turboFrame;
            }
        } else {
            $url = $reset; // validated by AbstractFormBlock::reset()
        }

        return new ResolvedAction(
            id: \sprintf('pr-reset-%s', bin2hex(random_bytes(5))),
            label: $this->values->translate('action.reset', [], ValueRenderer::TRANSLATION_DOMAIN),
            title: null,
            url: $url,
            method: Action::METHOD_GET,
            variant: Variant::Secondary,
            icon: null,
            iconOnly: false,
            csrfToken: null,
            confirm: null,
            attr: $attr,
        );
    }

    /**
     * The "action" of the <form> of a form block: the action of the FormType when it has one, otherwise the current
     * URL (guarded path, see QueryUrlGenerator::currentPath(); the query string is kept for POST forms only, a GET
     * form sends its own fields and the hidden query fields instead).
     *
     * Without an explicit action the browser (and Turbo) would submit to the URL of the document. Inside a lazy Turbo
     * frame (TabPanel::lazy()) the document is the host page, not the page that rendered the form: a filter would
     * then load the host page into the frame and a POST form would post to the wrong controller.
     * Empty string without a request (no action attribute, as before).
     */
    public function formAction(AbstractFormBlock $block): string
    {
        $view = $block->getFormView();
        $action = $view->vars['action'] ?? '';
        if (\is_string($action) && '' !== $action) {
            return $action;
        }
        $request = $this->requestStack?->getMainRequest();
        if (!$request instanceof Request) {
            return '';
        }
        $url = QueryUrlGenerator::currentPath($request);
        if ('GET' === self::method($view)) {
            return $url;
        }
        $requestUri = $request->getRequestUri();
        $query = strpos($requestUri, '?');
        if (false === $query) {
            return $url;
        }
        $query = substr($requestUri, $query + 1);
        $fragment = strpos($query, '#');
        if (false !== $fragment) {
            $query = substr($query, 0, $fragment);
        }

        return '' === $query ? $url : $url.'?'.$query;
    }

    /**
     * Hidden inputs that keep the other query parameters (sorting, other widgets) when a GET filter is applied;
     * the parameters of the form itself and the pagination parameters are left out.
     *
     * @return list<array{name: string, value: string}>
     */
    public function queryFields(FormBlock $block): array
    {
        $view = $block->getFormView();
        if ('GET' !== self::method($view)) {
            return [];
        }
        $request = $this->requestStack?->getCurrentRequest();
        if (!$request instanceof Request) {
            return [];
        }
        $query = $this->filterQuery($request->query->all(), $this->formParameters($view), $block->pageParameters);
        $fields = [];
        foreach ($query as $name => $value) {
            self::flatten((string) $name, $value, $fields);
        }

        return $fields;
    }

    /**
     * Number of top-level fields of a submitted filter form that have a value (0 when the form is not submitted).
     *
     * Emptiness is checked recursively: a compound field (a min/max range, a from/to period, an embedded filter type)
     * is active only when one of its fields has a value, so a range submitted empty (['min' => null, 'max' => null])
     * is not counted. Choices are judged by their own data (an expanded choice with nothing or the placeholder
     * selected is empty). Hidden fields and buttons are never counted.
     */
    public function activeFilters(AbstractFormBlock $block): int
    {
        $view = $block->getFormView();
        if (true !== ($view->vars['submitted'] ?? false)) {
            return 0;
        }
        $count = 0;
        foreach ($view->children as $child) {
            if (self::hasValue($child)) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Index for the next item added to a collection: max numeric key + 1 (keys may have gaps after deletions).
     */
    public function nextIndex(FormView $collection): int
    {
        $next = \count($collection->children);
        foreach (array_keys($collection->children) as $key) {
            if (\is_int($key) || ctype_digit($key)) {
                $next = max($next, (int) $key + 1);
            }
        }

        return $next;
    }

    /**
     * A registered widget (built-in or from "page_render.form.widgets").
     */
    public function widget(string $name): WidgetDefinition
    {
        return $this->widgets->get($name);
    }

    /**
     * Top-level query keys sent by a form: its name, or the names of its children for a form without a name.
     *
     * @return list<string>
     */
    private function formParameters(FormView $view): array
    {
        $name = $view->vars['name'] ?? null;
        if (\is_string($name) && '' !== $name) {
            return [$name];
        }

        return array_map('strval', array_keys($view->children));
    }

    /**
     * @param list<string> $formParameters
     * @param list<string> $pageParameters
     */
    private function currentUrlWithout(array $formParameters, array $pageParameters): ?string
    {
        $request = $this->requestStack?->getCurrentRequest();
        if (!$request instanceof Request) {
            return null;
        }
        $query = $this->filterQuery($request->query->all(), $formParameters, $pageParameters);
        // Guarded like every "current URL" link: a request to "//evil.example/x" must not give a protocol-relative link.
        $url = QueryUrlGenerator::currentPath($request);

        return [] === $query ? $url : $url.'?'.http_build_query($query, '', '&', \PHP_QUERY_RFC3986);
    }

    /**
     * @param array<array-key, mixed> $query
     * @param list<string>            $formParameters
     * @param list<string>            $pageParameters
     *
     * @return array<array-key, mixed>
     */
    private function filterQuery(array $query, array $formParameters, array $pageParameters): array
    {
        foreach ([...$formParameters, ...$pageParameters] as $name) {
            unset($query[$name]);
        }

        return $query;
    }

    /**
     * @param list<array{name: string, value: string}> $fields
     */
    private static function flatten(string $name, mixed $value, array &$fields): void
    {
        if (\is_array($value)) {
            foreach ($value as $key => $item) {
                self::flatten($name.'['.$key.']', $item, $fields);
            }

            return;
        }
        if (\is_scalar($value)) {
            $fields[] = ['name' => $name, 'value' => (string) $value];
        }
    }

    /**
     * The HTTP method of the form in upper case (POST when the view does not say).
     */
    private static function method(FormView $view): string
    {
        $method = $view->vars['method'] ?? null;

        return strtoupper(\is_string($method) ? $method : 'POST');
    }

    /**
     * Whether a field of a filter has a value (see activeFilters()).
     */
    private static function hasValue(FormView $view): bool
    {
        $prefixes = \is_array($view->vars['block_prefixes'] ?? null) ? $view->vars['block_prefixes'] : [];
        if (\in_array('hidden', $prefixes, true) || \in_array('button', $prefixes, true)) {
            return false;
        }
        // Compound fields: one of their fields has a value. Choices are not inspected through their radios/checkboxes
        // (the placeholder radio of an expanded choice is checked when nothing is selected).
        if (true === ($view->vars['compound'] ?? false) && [] !== $view->children && !\in_array('choice', $prefixes, true)) {
            foreach ($view->children as $child) {
                if (self::hasValue($child)) {
                    return true;
                }
            }

            return false;
        }

        return !self::isEmpty($view->vars['data'] ?? null);
    }

    /**
     * Empty: null, false, '', an empty Countable, or an array whose items are all empty (recursively).
     */
    private static function isEmpty(mixed $value): bool
    {
        if (\is_array($value)) {
            foreach ($value as $item) {
                if (!self::isEmpty($item)) {
                    return false;
                }
            }

            return true;
        }

        return null === $value || false === $value || '' === $value || ($value instanceof \Countable && 0 === \count($value));
    }
}

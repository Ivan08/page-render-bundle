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
     */
    public function reset(AbstractFormBlock $block): ?ResolvedAction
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
        if (true === $reset) {
            $url = $this->currentUrlWithout($this->formParameters($block->getFormView()), $block instanceof FormBlock ? $block->pageParameters : []);
            if (null === $url) {
                return null;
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
        );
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
        if ('GET' !== strtoupper((string) ($view->vars['method'] ?? 'POST'))) {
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
     * Number of fields of a submitted filter form that have a value (0 when the form is not submitted).
     */
    public function activeFilters(AbstractFormBlock $block): int
    {
        $view = $block->getFormView();
        if (true !== ($view->vars['submitted'] ?? false)) {
            return 0;
        }
        $count = 0;
        foreach ($view->children as $child) {
            $prefixes = \is_array($child->vars['block_prefixes'] ?? null) ? $child->vars['block_prefixes'] : [];
            if (\in_array('hidden', $prefixes, true) || \in_array('button', $prefixes, true)) {
                continue;
            }
            if (!self::isEmpty($child->vars['data'] ?? null)) {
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
        $name = (string) ($view->vars['name'] ?? '');
        if ('' !== $name) {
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
        $url = $request->getBaseUrl().$request->getPathInfo();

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

    private static function isEmpty(mixed $value): bool
    {
        return null === $value || false === $value || '' === $value || [] === $value || ($value instanceof \Countable && 0 === \count($value));
    }
}

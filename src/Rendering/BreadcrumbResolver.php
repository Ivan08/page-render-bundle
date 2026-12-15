<?php

declare(strict_types=1);

namespace PageRender\Rendering;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Page\BreadcrumbItem;
use PageRender\Page\Page;
use PageRender\Value\Html;
use PageRender\Value\ValueRenderer;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Turns the breadcrumbs of a Page into a list of BreadcrumbView for templates.
 *
 * - The root breadcrumb from "page_render.breadcrumbs.root" is prepended, unless the page calls withoutRootBreadcrumb()
 *   or no root is configured:
 *
 *       page_render:
 *           breadcrumbs:
 *               root: { label: 'dashboard.title', translation_domain: admin, route: app_admin }
 *
 * - A page without its own breadcrumbs gets no breadcrumbs at all (a lone root item would wrongly be marked as the
 *   current page). Add an item explicitly, e.g. ->breadcrumb('Dashboard'), to show it.
 * - Items keep their order; duplicate labels are allowed.
 * - Route items get their URL from the router (route parameters: scalars, BackedEnum, \Stringable);
 *   static URLs are checked with Html::safeUrl(): an unsafe URL (javascript:, data:, ...) renders the item as text.
 * - The last item is the current page (BreadcrumbView::$current, rendered with aria-current="page").
 */
final class BreadcrumbResolver
{
    private ?BreadcrumbItem $root = null;

    /**
     * @param array{label?: mixed, route?: mixed, route_params?: mixed, url?: mixed, translation_domain?: mixed}|null $root
     *                                                                                                                   the "page_render.breadcrumbs.root" configuration
     */
    public function __construct(
        private readonly ValueRenderer $valueRenderer,
        private readonly ?UrlGeneratorInterface $urlGenerator = null,
        ?array $root = null,
    ) {
        if (null !== $root) {
            $this->root = self::createRoot($root);
        }
    }

    /**
     * The configured root breadcrumb, or null.
     */
    public function getRoot(): ?BreadcrumbItem
    {
        return $this->root;
    }

    /**
     * @return list<BreadcrumbView>
     */
    public function resolve(Page $page): array
    {
        $items = $page->breadcrumbs->all();
        if ([] === $items) {
            return [];
        }
        if (null !== $this->root && $page->rootBreadcrumb) {
            array_unshift($items, $this->root);
        }

        $views = [];
        $last = \count($items) - 1;
        foreach ($items as $index => $item) {
            $views[] = new BreadcrumbView(
                $this->valueRenderer->translate($item->label),
                $this->resolveUrl($item),
                $index === $last,
            );
        }

        return $views;
    }

    private function resolveUrl(BreadcrumbItem $item): ?string
    {
        if (null !== $item->route) {
            $generator = $this->urlGenerator ?? throw new LogicException(\sprintf('Cannot generate the URL of breadcrumb route "%s": no URL generator is available. Enable the Symfony router or pass a URL instead of a route.', $item->route));

            return $generator->generate($item->route, $this->normalizeParams($item->route, $item->routeParams), UrlGeneratorInterface::ABSOLUTE_PATH);
        }
        if (null === $item->url || '' === $item->url) {
            return null;
        }

        // Breadcrumb labels and URLs often come from data: an unsafe scheme drops the link instead of failing the page.
        return Html::safeUrl($item->url);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function normalizeParams(string $route, array $params): array
    {
        $normalized = [];
        foreach ($params as $name => $value) {
            $normalized[$name] = match (true) {
                null === $value, \is_scalar($value) => $value,
                $value instanceof \BackedEnum => $value->value,
                $value instanceof \Stringable && !$value instanceof TranslatableInterface => (string) $value,
                \is_array($value) => $value,
                default => throw new InvalidArgumentException(\sprintf('Breadcrumb route "%s": parameter "%s" must be a scalar, a BackedEnum or \Stringable, got "%s". Breadcrumbs have no row, so Row::path() and closures cannot be used.', $route, $name, get_debug_type($value))),
            };
        }

        return $normalized;
    }

    /**
     * @param array{label?: mixed, route?: mixed, route_params?: mixed, url?: mixed, translation_domain?: mixed} $config
     */
    private static function createRoot(array $config): BreadcrumbItem
    {
        $label = $config['label'] ?? null;
        if (!\is_string($label) || '' === trim($label)) {
            throw new InvalidArgumentException('The root breadcrumb ("page_render.breadcrumbs.root") needs a non-empty "label".');
        }
        $route = $config['route'] ?? null;
        $url = $config['url'] ?? null;
        $params = $config['route_params'] ?? [];
        $domain = $config['translation_domain'] ?? null;
        if ((null !== $route && !\is_string($route)) || (null !== $url && !\is_string($url)) || !\is_array($params) || (null !== $domain && !\is_string($domain))) {
            throw new InvalidArgumentException('Invalid root breadcrumb ("page_render.breadcrumbs.root"): "route", "url" and "translation_domain" must be strings or null, "route_params" a map.');
        }
        if (null !== $route && null !== $url) {
            throw new InvalidArgumentException('The root breadcrumb ("page_render.breadcrumbs.root") has either a "route" or a "url", not both.');
        }
        $routeParams = [];
        foreach ($params as $name => $value) {
            if (!\is_string($name)) {
                throw new InvalidArgumentException('The root breadcrumb "route_params" must be a map of parameter names to values.');
            }
            $routeParams[$name] = $value;
        }

        return new BreadcrumbItem(
            null !== $domain && '' !== $domain ? new TranslatableMessage($label, [], $domain) : $label,
            '' === $route ? null : $route,
            $routeParams,
            '' === $url ? null : $url,
        );
    }
}

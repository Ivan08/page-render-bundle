<?php

declare(strict_types=1);

namespace PageRender\Pagination;

use PageRender\Table\Sort;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Builds links to the current page with changed query parameters (pagination, sorting), keeping everything else:
 * the route and its parameters, and the current query string (filters, including array values like filter[status]).
 *
 * Merge order: current query < route parameters < overrides. Route parameters always win over query parameters
 * of the same name (a crafted ?id=7 cannot redirect links of /posts/5/comments to post 7); an override with a null
 * value removes the parameter. URLs are absolute paths (no scheme/host).
 *
 * The request: the current one when it has a "_route", otherwise the main request (fragments rendered with
 * render(controller()) have no route); without any route the current path is used. Without a request at all
 * the URL is only a query string ("?page=2").
 */
final readonly class QueryUrlGenerator
{
    public function __construct(
        private RequestStack $requestStack,
        private ?UrlGeneratorInterface $urlGenerator = null,
    ) {
    }

    /**
     * URL of the current page with query parameters replaced or removed (null).
     *
     * @param array<string, mixed> $overrides
     */
    public function generate(array $overrides = []): string
    {
        $request = $this->resolveRequest();
        if (null === $request) {
            return '?'.self::buildQuery(self::merge([], $overrides));
        }

        $query = $request->query->all();
        // The router turns "_fragment" into "#fragment": a crafted ?_fragment=... must not leak into every link.
        unset($query['_fragment']);
        $route = $request->attributes->get('_route');
        if (\is_string($route) && '' !== $route && null !== $this->urlGenerator) {
            $routeParams = $request->attributes->get('_route_params', []);
            $routeParams = \is_array($routeParams) ? $routeParams : [];

            try {
                return $this->urlGenerator->generate($route, self::merge(array_replace($query, $routeParams), $overrides), UrlGeneratorInterface::ABSOLUTE_PATH);
            } catch (RouteNotFoundException) {
                // "_route" set to a name the router does not know (custom listeners): fall back to the current path.
            }
        }

        $queryString = self::buildQuery(self::merge($query, $overrides));

        return self::currentPath($request).('' !== $queryString ? '?'.$queryString : '');
    }

    /**
     * URL of a page of $pagination. Page 1 removes the page parameter (clean URLs); pages below 1 are treated as 1.
     */
    public function pageUrl(Pagination $pagination, int $page): string
    {
        return $this->generate([$pagination->parameter => $page > 1 ? $page : null]);
    }

    /**
     * URL of a sort link for $field: toggles the direction when the list is already sorted by $field ("asc" otherwise),
     * keeps the other query parameters and resets the page of the table (back to page 1).
     *
     * @param Pagination|string|null $pagination the table pagination, or the name of its page parameter
     */
    public function sortUrl(?Sort $sort, string $field, Pagination|string|null $pagination = null): string
    {
        $overrides = [
            $sort->parameter ?? Sort::DEFAULT_PARAMETER => $field,
            $sort->directionParameter ?? Sort::DEFAULT_DIRECTION_PARAMETER => $sort?->toggledDirection($field) ?? Sort::ASC,
        ];
        $pageParameter = $pagination instanceof Pagination ? $pagination->parameter : $pagination;
        if (null !== $pageParameter) {
            Pagination::assertValidParameter($pageParameter, 'page');
            $overrides[$pageParameter] = null;
        }

        return $this->generate($overrides);
    }

    private function resolveRequest(): ?Request
    {
        $current = $this->requestStack->getCurrentRequest();
        if (null !== $current && null !== $current->attributes->get('_route')) {
            return $current;
        }
        $main = $this->requestStack->getMainRequest();
        if (null !== $main && null !== $main->attributes->get('_route')) {
            return $main;
        }

        return $main ?? $current;
    }

    /**
     * @param array<array-key, mixed> $parameters
     * @param array<string, mixed>    $overrides
     *
     * @return array<array-key, mixed>
     */
    private static function merge(array $parameters, array $overrides): array
    {
        foreach ($overrides as $name => $value) {
            if (null === $value) {
                unset($parameters[$name]);
            } else {
                $parameters[$name] = $value;
            }
        }

        return $parameters;
    }

    /**
     * @param array<array-key, mixed> $parameters
     */
    private static function buildQuery(array $parameters): string
    {
        return http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986);
    }

    /**
     * Current path (base URL + path info) without query string. Leading slashes/backslashes are collapsed so a request
     * like "//evil.example/x" can never produce a protocol-relative link to another host.
     *
     * The single guarded "current path" of the bundle: every link or form action that points to the current URL
     * without going through the router (form reset links, form actions) is built with it.
     */
    public static function currentPath(Request $request): string
    {
        $path = $request->getBaseUrl().$request->getPathInfo();

        return '/'.ltrim($path, '/\\');
    }
}

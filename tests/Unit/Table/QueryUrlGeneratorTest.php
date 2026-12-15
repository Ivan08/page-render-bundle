<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Table;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Pagination\Pagination;
use PageRender\Pagination\QueryUrlGenerator;
use PageRender\Table\Sort;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class QueryUrlGeneratorTest extends TestCase
{
    public function testWithoutRequestReturnsQueryString(): void
    {
        $generator = new QueryUrlGenerator(new RequestStack(), self::router());

        self::assertSame('?page=2', $generator->pageUrl(new Pagination(), 2));
        self::assertSame('?', $generator->pageUrl(new Pagination(), 1));
        self::assertSame('?sort=name&direction=asc', $generator->sortUrl(null, 'name'));
    }

    public function testRouteAndQueryArePreserved(): void
    {
        $generator = self::generator(self::request('/items', ['q' => 'lamp', 'page' => '3'], 'items'));

        self::assertSame('/items?q=lamp&page=4', $generator->pageUrl(new Pagination(3), 4));
    }

    public function testFirstPageRemovesTheParameter(): void
    {
        $generator = self::generator(self::request('/items', ['q' => 'lamp', 'page' => '3'], 'items'));

        self::assertSame('/items?q=lamp', $generator->pageUrl(new Pagination(3), 1));
        self::assertSame('/items?q=lamp', $generator->pageUrl(new Pagination(3), 0));
        self::assertSame('/items', self::generator(self::request('/items', ['page' => '2'], 'items'))->pageUrl(new Pagination(2), 1));
    }

    public function testArrayFiltersArePreserved(): void
    {
        $generator = self::generator(self::request('/items', ['filter' => ['status' => ['draft', 'published'], 'q' => 'a&b'], 'page' => '2'], 'items'));
        $url = $generator->pageUrl(new Pagination(2), 3);

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::assertSame('/items', parse_url($url, \PHP_URL_PATH));
        self::assertSame(['filter' => ['status' => ['draft', 'published'], 'q' => 'a&b'], 'page' => '3'], $query);
    }

    public function testNullOverrideRemovesParameter(): void
    {
        $generator = self::generator(self::request('/items', ['q' => 'lamp', 'tab' => 'x'], 'items'));

        self::assertSame('/items?q=lamp', $generator->generate(['tab' => null]));
        self::assertSame('/items?q=lamp&tab=x&page=2', $generator->generate(['page' => 2, 'missing' => null]));
    }

    public function testRouteParametersWinOverQuery(): void
    {
        $request = self::request('/posts/5/comments', ['postId' => '7', 'page' => '2'], 'post_comments', ['postId' => '5']);
        $url = self::generator($request)->pageUrl(new Pagination(2), 3);

        self::assertSame('/posts/5/comments?page=3', $url);
    }

    public function testOverrideOfARouteParameterIsApplied(): void
    {
        // A route with the page in the path: /archive/{page}
        $request = self::request('/archive/2', [], 'archive', ['page' => '2']);
        $generator = self::generator($request);

        self::assertSame('/archive/3', $generator->pageUrl(new Pagination(2), 3));
        self::assertSame('/archive', $generator->pageUrl(new Pagination(2), 1));
    }

    public function testWithoutRouteUsesCurrentPath(): void
    {
        $generator = self::generator(self::request('/some/path', ['q' => 'x', 'page' => '2']));

        self::assertSame('/some/path?q=x&page=3', $generator->pageUrl(new Pagination(2), 3));
        self::assertSame('/some/path?q=x', $generator->pageUrl(new Pagination(2), 1));
    }

    public function testWithoutRouterUsesCurrentPath(): void
    {
        $stack = new RequestStack();
        $stack->push(self::request('/items', ['page' => '2'], 'items'));

        self::assertSame('/items?page=3', new QueryUrlGenerator($stack)->pageUrl(new Pagination(2), 3));
    }

    public function testUnknownRouteFallsBackToCurrentPath(): void
    {
        $generator = self::generator(self::request('/items', [], 'not_a_route'));

        self::assertSame('/items?page=2', $generator->pageUrl(new Pagination(), 2));
    }

    public function testProtocolRelativePathIsNeutralized(): void
    {
        foreach (['//evil.example/x', '/\\evil.example/x', '/\\/evil.example/x'] as $uri) {
            $url = self::generator(new Request([], [], [], [], [], ['REQUEST_URI' => $uri]))->pageUrl(new Pagination(), 2);

            self::assertSame('/evil.example/x?page=2', $url, $uri);
        }
    }

    public function testSubRequestWithoutRouteUsesMainRequest(): void
    {
        $stack = new RequestStack();
        $stack->push(self::request('/items', ['q' => 'lamp'], 'items'));
        $stack->push(self::request('/_fragment', ['_path' => 'x']));

        self::assertSame('/items?q=lamp&page=2', new QueryUrlGenerator($stack, self::router())->pageUrl(new Pagination(), 2));
    }

    public function testSortUrlTogglesDirectionAndResetsPage(): void
    {
        $generator = self::generator(self::request('/items', ['q' => 'lamp', 'sort' => 'name', 'direction' => 'asc', 'page' => '4'], 'items'));
        $sort = new Sort(['name' => 'i.name', 'created' => 'i.createdAt'], 'name');
        $pagination = new Pagination(4);

        self::assertSame('/items?q=lamp&sort=name&direction=desc', $generator->sortUrl($sort, 'name', $pagination));
        self::assertSame('/items?q=lamp&sort=created&direction=asc', $generator->sortUrl($sort, 'created', $pagination));
        // Without pagination the page parameter is kept.
        self::assertSame('/items?q=lamp&sort=created&direction=asc&page=4', $generator->sortUrl($sort, 'created'));
        // A page parameter name may be given instead of a Pagination.
        self::assertSame('/items?q=lamp&sort=created&direction=asc', $generator->sortUrl($sort, 'created', 'page'));
    }

    public function testSortUrlWithCustomParameters(): void
    {
        $generator = self::generator(self::request('/items', ['sort' => 'name', 'users_page' => '2'], 'items'));
        $sort = new Sort(['email' => 'u.email'], 'email', Sort::DESC, 'users_sort', 'users_dir');

        self::assertSame('/items?sort=name&users_sort=email&users_dir=asc', $generator->sortUrl($sort, 'email', new Pagination(2, 20, null, 'users_page')));
    }

    public function testSortUrlRejectsInvalidPageParameter(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::generator(self::request('/items'))->sortUrl(null, 'name', 'a b');
    }

    public function testFragmentParameterIsNotCarriedOver(): void
    {
        $generator = self::generator(self::request('/items', ['_fragment' => 'x', 'q' => 'a'], 'items'));

        self::assertSame('/items?q=a&page=2', $generator->pageUrl(new Pagination(), 2));
        self::assertSame('/items?q=a&page=2', self::generator(self::request('/items', ['_fragment' => 'x', 'q' => 'a']))->pageUrl(new Pagination(), 2));
    }

    public function testValuesAreEncoded(): void
    {
        $generator = self::generator(self::request('/items', ['q' => '"><svg onload=alert(1)>'], 'items'));
        $url = $generator->pageUrl(new Pagination(), 2);

        self::assertStringNotContainsString('<', $url);
        self::assertStringNotContainsString('"', $url);
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::assertSame('"><svg onload=alert(1)>', $query['q']);
    }

    private static function router(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('items', new Route('/items'));
        $routes->add('post_comments', new Route('/posts/{postId}/comments', [], ['postId' => '\d+']));
        $routes->add('archive', new Route('/archive/{page}', ['page' => 1], ['page' => '\d+']));

        return new UrlGenerator($routes, new RequestContext());
    }

    private static function generator(Request $request): QueryUrlGenerator
    {
        $stack = new RequestStack();
        $stack->push($request);

        return new QueryUrlGenerator($stack, self::router());
    }

    /**
     * @param array<string, mixed>  $query
     * @param array<string, string> $routeParams
     */
    private static function request(string $uri, array $query = [], ?string $route = null, array $routeParams = []): Request
    {
        $request = Request::create($uri, 'GET', $query);
        if (null !== $route) {
            $request->attributes->set('_route', $route);
            $request->attributes->set('_route_params', $routeParams);
        }

        return $request;
    }
}

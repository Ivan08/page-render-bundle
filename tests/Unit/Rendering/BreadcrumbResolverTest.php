<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Rendering;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Page\Page;
use PageRender\Rendering\BreadcrumbResolver;
use PageRender\Rendering\BreadcrumbView;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Value\ValueRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\Translator;

final class BreadcrumbResolverTest extends TestCase
{
    public function testPageItemsWithoutRoot(): void
    {
        $page = Page::create('Item')
            ->breadcrumb('Items', 'item_index')
            ->breadcrumb('Item 7', 'item_show', ['id' => 7])
            ->breadcrumb('Edit');

        self::assertEquals([
            new BreadcrumbView('Items', '/items', false),
            new BreadcrumbView('Item 7', '/items/7', false),
            new BreadcrumbView('Edit', null, true),
        ], $this->resolver()->resolve($page));
    }

    public function testRootIsPrepended(): void
    {
        $resolver = $this->resolver(['label' => 'Home', 'route' => 'home', 'route_params' => [], 'url' => null, 'translation_domain' => null]);
        $views = $resolver->resolve(Page::create('Items')->breadcrumb('Items'));

        self::assertEquals([new BreadcrumbView('Home', '/', false), new BreadcrumbView('Items', null, true)], $views);
        self::assertNotNull($resolver->getRoot());
    }

    public function testRootWithUrlAndRouteParams(): void
    {
        $withUrl = $this->resolver(['label' => 'Site', 'url' => 'https://example.com/']);
        self::assertSame('https://example.com/', $withUrl->resolve(Page::create('X')->breadcrumb('X'))[0]->url);

        $withParams = $this->resolver(['label' => 'Section', 'route' => 'item_show', 'route_params' => ['id' => 3]]);
        self::assertSame('/items/3', $withParams->resolve(Page::create('X')->breadcrumb('X'))[0]->url);
    }

    public function testWithoutRootBreadcrumb(): void
    {
        $resolver = $this->resolver(['label' => 'Home', 'route' => 'home']);
        $views = $resolver->resolve(Page::create('Items')->breadcrumb('Items')->withoutRootBreadcrumb());

        self::assertEquals([new BreadcrumbView('Items', null, true)], $views);
    }

    public function testPageWithoutItemsHasNoBreadcrumbsEvenWithRoot(): void
    {
        $resolver = $this->resolver(['label' => 'Home', 'route' => 'home']);

        self::assertSame([], $resolver->resolve(Page::create('Dashboard')));
    }

    public function testDuplicateLabelsArePreservedInOrder(): void
    {
        $page = Page::create('News')
            ->breadcrumb('News', 'item_index')
            ->breadcrumb('News', 'item_show', ['id' => 1])
            ->breadcrumb('News');

        $views = $this->resolver()->resolve($page);

        self::assertCount(3, $views);
        self::assertSame(['News', 'News', 'News'], array_map(static fn (BreadcrumbView $v): string => $v->label, $views));
        self::assertSame(['/items', '/items/1', null], array_map(static fn (BreadcrumbView $v): ?string => $v->url, $views));
        self::assertSame([false, false, true], array_map(static fn (BreadcrumbView $v): bool => $v->current, $views));
    }

    public function testRouteParamsAreNormalized(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return '42';
            }
        };
        $page = Page::create('X')
            ->breadcrumb('By status', 'by_status', ['status' => Status::Draft])
            ->breadcrumb('Stringable', 'item_show', ['id' => $stringable])
            ->breadcrumb('Query', 'item_index', ['page' => 2, 'q' => 'a b']);

        $views = $this->resolver()->resolve($page);

        self::assertSame('/status/'.Status::Draft->value, $views[0]->url);
        self::assertSame('/items/42', $views[1]->url);
        self::assertSame('/items?page=2&q=a%20b', $views[2]->url);
    }

    public function testInvalidRouteParamIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('parameter "id"');

        $this->resolver()->resolve(Page::create('X')->breadcrumb('Item', 'item_show', ['id' => new \stdClass()]));
    }

    public function testCurrentItemKeepsItsUrl(): void
    {
        $views = $this->resolver()->resolve(Page::create('Items')->breadcrumb('Items', 'item_index'));

        self::assertEquals([new BreadcrumbView('Items', '/items', true)], $views);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'obfuscated javascript' => [" java\nscript:alert(1)"];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'vbscript' => ['VBScript:msgbox(1)'];
    }

    #[DataProvider('unsafeUrls')]
    public function testUnsafeUrlRendersItemWithoutLink(string $url): void
    {
        $views = $this->resolver()->resolve(Page::create('X')->breadcrumb('Bad', url: $url)->breadcrumb('X'));

        self::assertNull($views[0]->url);
        self::assertSame('Bad', $views[0]->label);
    }

    public function testSafeStaticUrlsAreKept(): void
    {
        $views = $this->resolver()->resolve(Page::create('X')->breadcrumb('Rel', url: '/a?b=1')->breadcrumb('Abs', url: 'https://example.com')->breadcrumb('Empty', url: ''));

        self::assertSame(['/a?b=1', 'https://example.com', null], array_map(static fn (BreadcrumbView $v): ?string => $v->url, $views));
    }

    public function testLabelsAreTranslated(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['root.home' => 'Dashboard'], 'en', 'admin');
        $translator->addResource('array', ['items.title' => 'All items'], 'en', 'messages');

        $resolver = new BreadcrumbResolver(new ValueRenderer($translator), $this->urlGenerator(), ['label' => 'root.home', 'route' => 'home', 'translation_domain' => 'admin']);
        $views = $resolver->resolve(Page::create('X')->breadcrumb(new TranslatableMessage('items.title'), 'item_index')->breadcrumb('items.title'));

        self::assertSame(['Dashboard', 'All items', 'items.title'], array_map(static fn (BreadcrumbView $v): string => $v->label, $views));
    }

    public function testRouteWithoutRouterFails(): void
    {
        $resolver = new BreadcrumbResolver(new ValueRenderer(new Translator('en')));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('breadcrumb route "item_index"');

        $resolver->resolve(Page::create('X')->breadcrumb('Items', 'item_index'));
    }

    public function testUrlItemsWorkWithoutRouter(): void
    {
        $resolver = new BreadcrumbResolver(new ValueRenderer(new Translator('en')), null, ['label' => 'Home', 'url' => '/']);

        self::assertEquals([new BreadcrumbView('Home', '/', false), new BreadcrumbView('X', null, true)], $resolver->resolve(Page::create('X')->breadcrumb('X')));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidRoots(): iterable
    {
        yield 'route and url' => [['label' => 'Home', 'route' => 'home', 'url' => '/'], 'either a "route" or a "url"'];
        yield 'missing label' => [['route' => 'home'], 'non-empty "label"'];
        yield 'blank label' => [['label' => '  '], 'non-empty "label"'];
        yield 'params without route' => [['label' => 'Home', 'route_params' => ['id' => 1]], 'only be used together with a route'];
        yield 'invalid types' => [['label' => 'Home', 'route' => ['x']], '"route", "url" and "translation_domain" must be strings'];
    }

    /**
     * @param array<string, mixed> $root
     */
    #[DataProvider('invalidRoots')]
    public function testInvalidRootConfiguration(array $root, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new BreadcrumbResolver(new ValueRenderer(new Translator('en')), $this->urlGenerator(), $root);
    }

    /**
     * @param array<string, mixed>|null $root
     */
    private function resolver(?array $root = null): BreadcrumbResolver
    {
        return new BreadcrumbResolver(new ValueRenderer(new Translator('en')), $this->urlGenerator(), $root);
    }

    private function urlGenerator(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('home', new Route('/'));
        $routes->add('item_index', new Route('/items'));
        $routes->add('item_show', new Route('/items/{id}'));
        $routes->add('by_status', new Route('/status/{status}'));

        return new UrlGenerator($routes, new RequestContext());
    }
}

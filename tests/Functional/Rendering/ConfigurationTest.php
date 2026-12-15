<?php

declare(strict_types=1);

namespace PageRender\Tests\Functional\Rendering;

use PageRender\Rendering\BreadcrumbResolver;
use PageRender\Tests\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * "page_render" options used by the rendering area are validated when the container is built.
 */
final class ConfigurationTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'empty layout' => [['layout' => ''], 'page_render.layout'];
        yield 'empty template' => [['template' => ''], 'page_render.template'];
        yield 'root breadcrumb with route and url' => [['breadcrumbs' => ['root' => ['label' => 'Home', 'route' => 'app_home', 'url' => '/']]], 'either a "route" or a "url"'];
        yield 'root breadcrumb without label' => [['breadcrumbs' => ['root' => ['route' => 'app_home']]], 'label'];
        yield 'script not a boolean' => [['script' => 'yes'], 'page_render.script'];
        yield 'unknown option' => [['scripts' => true], 'scripts'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationIsRejected(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        $this->bootKernel($config);
    }

    public function testRootBreadcrumbConfiguration(): void
    {
        $this->bootKernel(['breadcrumbs' => ['root' => ['label' => 'Home', 'route' => 'app_item_show', 'route_params' => ['id' => 5]]]]);

        $resolver = $this->service(BreadcrumbResolver::class);
        self::assertInstanceOf(BreadcrumbResolver::class, $resolver);
        $root = $resolver->getRoot();
        self::assertNotNull($root);
        self::assertSame('Home', $root->label);
        self::assertSame('app_item_show', $root->route);
        self::assertSame(['id' => 5], $root->routeParams);
    }

    public function testNoRootBreadcrumbByDefault(): void
    {
        $this->bootKernel();

        $resolver = $this->service(BreadcrumbResolver::class);
        self::assertInstanceOf(BreadcrumbResolver::class, $resolver);
        self::assertNull($resolver->getRoot());
    }
}

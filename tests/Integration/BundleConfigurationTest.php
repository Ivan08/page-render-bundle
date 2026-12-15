<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration;

use PageRender\Tests\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

final class BundleConfigurationTest extends KernelTestCase
{
    public function testDefaults(): void
    {
        $this->bootKernel();
        $container = $this->container();

        self::assertSame('@PageRender/layout.html.twig', $container->getParameter('page_render.layout'));
        self::assertSame('@PageRender/page.html.twig', $container->getParameter('page_render.template'));
        self::assertSame('d.m.Y H:i', $container->getParameter('page_render.date_format'));
        self::assertSame('page_render_action', $container->getParameter('page_render.csrf_token_id'));
        self::assertSame(5, $container->getParameter('page_render.pagination.window'));
        self::assertTrue($container->getParameter('page_render.script'));
        self::assertNull($container->getParameter('page_render.breadcrumbs.root'));
        self::assertSame([], $container->getParameter('page_render.form.widgets'));
    }

    public function testCustomConfiguration(): void
    {
        $this->bootKernel([
            'layout' => 'admin/base.html.twig',
            'breadcrumbs' => ['root' => ['label' => 'Главная', 'route' => 'app_home']],
            'date_format' => 'Y-m-d',
            'empty_value' => '',
            'csrf_token_id' => 'admin_action',
            'form' => ['widgets' => ['editor' => ['template' => 'admin/editor.html.twig', 'scripts' => ['js/editor.js']]]],
        ]);
        $container = $this->container();

        self::assertSame('admin/base.html.twig', $container->getParameter('page_render.layout'));
        self::assertSame(['label' => 'Главная', 'route' => 'app_home', 'route_params' => [], 'url' => null, 'translation_domain' => null], $container->getParameter('page_render.breadcrumbs.root'));
        self::assertSame('', $container->getParameter('page_render.empty_value'));
        self::assertSame(['editor' => ['template' => 'admin/editor.html.twig', 'scripts' => ['js/editor.js'], 'stylesheets' => []]], $container->getParameter('page_render.form.widgets'));
        self::assertSame('Y-m-d', $this->twig()->getGlobals()['page_render_config']['date_format']);
    }

    public function testRootBreadcrumbNeedsRouteOrUrlNotBoth(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->bootKernel(['breadcrumbs' => ['root' => ['label' => 'Home', 'route' => 'app_home', 'url' => '/']]]);
    }

    public function testPaginationWindowMustBePositive(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->bootKernel(['pagination' => ['window' => 0]]);
    }

    public function testWidgetTemplateIsRequired(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->bootKernel(['form' => ['widgets' => ['editor' => ['scripts' => ['x.js']]]]]);
    }
}

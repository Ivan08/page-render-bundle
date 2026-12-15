<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use PageRender\Rendering\AssetCollector;
use PageRender\Rendering\BreadcrumbResolver;
use PageRender\Rendering\PageRenderer;
use PageRender\Rendering\PageViewListener;

/*
 * Rendering area: PageRenderer, breadcrumbs, assets and the kernel.view listener for controllers returning a Page.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->private();

    $services->set('page_render.rendering.breadcrumb_resolver', BreadcrumbResolver::class)
        ->args([
            service('page_render.value_renderer'),
            service('router')->nullOnInvalid(),
            param('page_render.breadcrumbs.root'),
        ]);
    $services->alias(BreadcrumbResolver::class, 'page_render.rendering.breadcrumb_resolver');

    $services->set('page_render.rendering.asset_collector', AssetCollector::class)
        ->args([
            service('page_render.widget_registry'),
            param('page_render.script'),
            AssetCollector::SCRIPT_PATH,
        ]);
    $services->alias(AssetCollector::class, 'page_render.rendering.asset_collector');

    $services->set('page_render.renderer', PageRenderer::class)
        ->args([
            service('twig'),
            service('page_render.action_resolver'),
            service('page_render.value_renderer'),
            service('page_render.rendering.breadcrumb_resolver'),
            service('page_render.rendering.asset_collector'),
            service('request_stack')->nullOnInvalid(),
            param('page_render.template'),
            param('page_render.layout'),
        ]);
    $services->alias(PageRenderer::class, 'page_render.renderer');

    $services->set('page_render.rendering.view_listener', PageViewListener::class)
        ->args([service('page_render.renderer')])
        ->tag('kernel.event_subscriber');
};

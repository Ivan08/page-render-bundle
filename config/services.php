<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use PageRender\Action\ActionResolver;
use PageRender\Form\WidgetRegistry;
use PageRender\Security\AccessChecker;
use PageRender\Security\CsrfTokenProvider;
use PageRender\Twig\ActionRuntime;
use PageRender\Twig\BlockRuntime;
use PageRender\Twig\PageRenderExtension;
use PageRender\Twig\ValueRuntime;
use PageRender\Value\ValueAccessor;
use PageRender\Value\ValueRenderer;

/*
 * Core services. Every area of the bundle registers its own services in config/services/<area>.php.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->private();

    $services->set('page_render.value_accessor', ValueAccessor::class)
        ->args([service('property_accessor')->nullOnInvalid()]);
    $services->alias(ValueAccessor::class, 'page_render.value_accessor');

    $services->set('page_render.value_renderer', ValueRenderer::class)
        ->args([
            service('translator'),
            service('page_render.value_accessor'),
            service('router')->nullOnInvalid(),
            param('page_render.date_format'),
            param('page_render.empty_value'),
        ]);
    $services->alias(ValueRenderer::class, 'page_render.value_renderer');

    $services->set('page_render.access_checker', AccessChecker::class)
        ->args([service('security.authorization_checker')->nullOnInvalid()]);
    $services->alias(AccessChecker::class, 'page_render.access_checker');

    $services->set('page_render.csrf_token_provider', CsrfTokenProvider::class)
        ->args([service('security.csrf.token_manager')->nullOnInvalid(), param('page_render.csrf_token_id')]);
    $services->alias(CsrfTokenProvider::class, 'page_render.csrf_token_provider');

    $services->set('page_render.action_resolver', ActionResolver::class)
        ->args([
            service('page_render.value_renderer'),
            service('page_render.csrf_token_provider'),
            service('page_render.access_checker'),
            service('router')->nullOnInvalid(),
        ]);
    $services->alias(ActionResolver::class, 'page_render.action_resolver');

    $services->set('page_render.widget_registry', WidgetRegistry::class)
        ->args([param('page_render.form.widgets')]);
    $services->alias(WidgetRegistry::class, 'page_render.widget_registry');

    $services->set('page_render.twig.extension', PageRenderExtension::class)
        ->args([[
            'layout' => param('page_render.layout'),
            'template' => param('page_render.template'),
            'form_theme' => param('page_render.form_theme'),
            'date_format' => param('page_render.date_format'),
            'empty_value' => param('page_render.empty_value'),
            'pagination_window' => param('page_render.pagination.window'),
            'script' => param('page_render.script'),
            'script_path' => 'bundles/pagerender/page-render.js',
        ]])
        ->tag('twig.extension');

    $services->set('page_render.twig.value_runtime', ValueRuntime::class)
        ->args([service('page_render.value_renderer')])
        ->tag('twig.runtime');

    $services->set('page_render.twig.block_runtime', BlockRuntime::class)
        ->tag('twig.runtime');

    $services->set('page_render.twig.action_runtime', ActionRuntime::class)
        ->args([service('page_render.action_resolver')])
        ->tag('twig.runtime');

    // Area services (table, form, details, rendering, ...).
    // TEMPORARY (parallel development, removed at integration): PAGE_RENDER_AREAS=table,form limits the loaded areas.
    $areas = $_SERVER['PAGE_RENDER_AREAS'] ?? getenv('PAGE_RENDER_AREAS') ?: null;
    foreach (glob(__DIR__.'/services/*.php') ?: [] as $file) {
        if (\is_string($areas) && !\in_array(basename($file, '.php'), explode(',', $areas), true)) {
            continue;
        }
        $container->import($file);
    }
};

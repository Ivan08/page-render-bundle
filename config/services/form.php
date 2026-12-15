<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use PageRender\Form\Layout\FormLayoutResolver;
use PageRender\Form\Twig\FormExtension;
use PageRender\Form\Twig\FormRuntime;

/*
 * Form area: FormBlock, TabbedFormBlock, form theme helpers and widgets (WidgetRegistry is a core service).
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->private();

    $services->set('page_render.form.layout_resolver', FormLayoutResolver::class)
        ->args([
            service('page_render.widget_registry'),
            service('page_render.value_renderer'),
            service('page_render.action_resolver'),
        ]);
    $services->alias(FormLayoutResolver::class, 'page_render.form.layout_resolver');

    $services->set('page_render.form.twig.extension', FormExtension::class)
        ->tag('twig.extension');

    $services->set('page_render.form.twig.runtime', FormRuntime::class)
        ->args([
            service('page_render.form.layout_resolver'),
            service('page_render.widget_registry'),
            service('page_render.value_renderer'),
            service('page_render.action_resolver'),
            service('request_stack')->nullOnInvalid(),
        ])
        ->tag('twig.runtime');
};

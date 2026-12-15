<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use PageRender\Bridge\Doctrine\DoctrinePaginator;
use PageRender\Pagination\QueryUrlGenerator;
use PageRender\Table\Twig\PaginationRuntime;
use PageRender\Table\Twig\TableExtension;
use PageRender\Table\Twig\TableRuntime;

/*
 * Table area: tables, pagination, sorting, Doctrine bridge.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->private();

    $services->set('page_render.table.query_url_generator', QueryUrlGenerator::class)
        ->args([service('request_stack'), service('router')->nullOnInvalid()]);
    $services->alias(QueryUrlGenerator::class, 'page_render.table.query_url_generator');

    // Always registered: without doctrine/orm, using it throws a LogicException with an install hint.
    $services->set('page_render.table.doctrine_paginator', DoctrinePaginator::class);
    $services->alias(DoctrinePaginator::class, 'page_render.table.doctrine_paginator');

    $services->set('page_render.table.twig.extension', TableExtension::class)
        ->tag('twig.extension');

    $services->set('page_render.table.twig.runtime', TableRuntime::class)
        ->args([
            service('page_render.value_renderer'),
            service('page_render.action_resolver'),
            service('page_render.access_checker'),
        ])
        ->tag('twig.runtime');

    $services->set('page_render.table.twig.pagination_runtime', PaginationRuntime::class)
        ->args([service('page_render.table.query_url_generator')])
        ->tag('twig.runtime');
};

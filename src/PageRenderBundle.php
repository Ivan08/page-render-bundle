<?php

declare(strict_types=1);

namespace PageRender;

use PageRender\DependencyInjection\RequirementsPass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Configuration (config/packages/page_render.yaml):
 *
 *     page_render:
 *         layout: 'admin/base.html.twig'          # template the page template extends
 *         template: '@PageRender/page.html.twig'   # page template (fills title/stylesheets/body/javascripts)
 *         form_theme: '@PageRender/form/theme.html.twig'
 *         breadcrumbs: { root: { label: 'Главная', route: app_admin } }
 *         date_format: 'd.m.Y H:i'
 *         empty_value: '—'
 *         pagination: { window: 5 }
 *         csrf_token_id: page_render_action
 *         script: true                              # include bundles/pagerender/page-render.js
 *         form: { widgets: { editorjs: { template: 'admin/widgets/editorjs.html.twig', scripts: ['js/editor.js'] } } }
 *
 * Requires "framework.assets" and "framework.translator" (both on by default); the container build fails with a hint otherwise.
 */
final class PageRenderBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('layout')->cannotBeEmpty()->defaultValue('@PageRender/layout.html.twig')->end()
                ->scalarNode('template')->cannotBeEmpty()->defaultValue('@PageRender/page.html.twig')->end()
                ->scalarNode('form_theme')->cannotBeEmpty()->defaultValue('@PageRender/form/theme.html.twig')->end()
                ->arrayNode('breadcrumbs')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('root')
                            ->info('Breadcrumb prepended to every page (disable per page with Page::withoutRootBreadcrumb()).')
                            ->canBeUnset()
                            ->children()
                                ->scalarNode('label')->isRequired()->cannotBeEmpty()->end()
                                ->scalarNode('route')->defaultNull()->end()
                                ->arrayNode('route_params')->normalizeKeys(false)->variablePrototype()->end()->end()
                                ->scalarNode('url')->defaultNull()->end()
                                ->scalarNode('translation_domain')->defaultNull()->info('Translate the label in this domain.')->end()
                            ->end()
                            ->validate()
                                ->ifTrue(static fn (array $v): bool => null !== $v['route'] && null !== $v['url'])
                                ->thenInvalid('The root breadcrumb has either a "route" or a "url", not both.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('date_format')->cannotBeEmpty()->defaultValue('d.m.Y H:i')->end()
                ->scalarNode('empty_value')->defaultValue('—')->end()
                ->arrayNode('pagination')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('window')->min(1)->defaultValue(5)->info('Number of page links around the current page.')->end()
                    ->end()
                ->end()
                ->scalarNode('csrf_token_id')->cannotBeEmpty()->defaultValue('page_render_action')->end()
                ->booleanNode('script')->defaultTrue()->info('Include bundles/pagerender/page-render.js (tabs, dropdowns, confirmations, collections).')->end()
                ->arrayNode('form')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('widgets')
                            ->useAttributeAsKey('name')
                            ->normalizeKeys(false)
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('template')->isRequired()->cannotBeEmpty()->end()
                                    ->arrayNode('stylesheets')->scalarPrototype()->end()->end()
                                    ->arrayNode('scripts')->scalarPrototype()->end()->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new RequirementsPass());
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $root = $config['breadcrumbs']['root'] ?? null;

        $container->parameters()
            ->set('page_render.layout', $config['layout'])
            ->set('page_render.template', $config['template'])
            ->set('page_render.form_theme', $config['form_theme'])
            ->set('page_render.breadcrumbs.root', $root)
            ->set('page_render.date_format', $config['date_format'])
            ->set('page_render.empty_value', $config['empty_value'])
            ->set('page_render.pagination.window', $config['pagination']['window'])
            ->set('page_render.csrf_token_id', $config['csrf_token_id'])
            ->set('page_render.script', $config['script'])
            ->set('page_render.form.widgets', $config['form']['widgets']);

        $container->import('../config/services.php');
    }
}

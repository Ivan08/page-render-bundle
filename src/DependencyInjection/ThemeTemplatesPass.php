<?php

declare(strict_types=1);

namespace PageRender\DependencyInjection;

use PageRender\Theme\Theme;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Puts the template overlay of the selected theme between the application override and the base templates.
 *
 * TwigBundle registers "@PageRender" as [templates/bundles/PageRenderBundle (if it exists), <bundle>/templates] and
 * "@!PageRender" as [<bundle>/templates]. This pass inserts themes/<theme>/templates right before <bundle>/templates, so
 * the lookup order of "@PageRender/<name>" is: application override, theme overlay, base template.
 * "@PageRenderTheme/<name>" is the same lookup without the application override: an overriding template extends or uses
 * the theme version through it ("@!PageRender/<name>" is the base version).
 * The cache warmer (twig.template_iterator) compiles the templates under both "@PageRender" and "@PageRenderTheme".
 */
final class ThemeTemplatesPass implements CompilerPassInterface
{
    public const string THEME_NAMESPACE = 'PageRenderTheme';

    private const string NAMESPACE = 'PageRender';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('twig.loader.native_filesystem') || !$container->hasParameter('page_render.theme.name')) {
            return;
        }

        $themeName = $container->getParameter('page_render.theme.name');
        $theme = \is_string($themeName) ? Theme::tryFrom($themeName) : null;
        if (null === $theme) {
            return;
        }

        $loader = $container->getDefinition('twig.loader.native_filesystem');
        $base = Theme::baseTemplatesDir();
        $overlay = $theme->templatesDir();
        $bag = $container->getParameterBag();
        // A cached container is rebuilt (debug) when the overlay directory of the theme appears or disappears.
        $container->addResource(new FileExistenceResource(Theme::bundleDir().'/themes/'.$theme->value.'/templates'));

        if (null !== $overlay) {
            $calls = [];
            $inserted = false;
            foreach ($loader->getMethodCalls() as $call) {
                $method = \is_array($call) ? ($call[0] ?? null) : null;
                $arguments = \is_array($call) ? ($call[1] ?? null) : null;
                $path = \is_array($arguments) ? ($arguments[0] ?? null) : null;
                $namespace = \is_array($arguments) ? ($arguments[1] ?? null) : null;
                $unescaped = \is_string($path) ? $bag->unescapeValue($path) : null;
                if (!$inserted && 'addPath' === $method && self::NAMESPACE === $namespace && \is_string($unescaped) && self::samePath($unescaped, $base)) {
                    $calls[] = ['addPath', [$overlay, self::NAMESPACE, false]];
                    $inserted = true;
                }
                $calls[] = $call;
            }
            if (!$inserted) {
                // The bundle path was not registered by TwigBundle (unexpected): keep the documented order anyway.
                $calls[] = ['addPath', [$overlay, self::NAMESPACE, false]];
                $calls[] = ['addPath', [$base, self::NAMESPACE, false]];
            }
            $loader->setMethodCalls($calls);
        }

        foreach ($theme->templateDirs() as $dir) {
            $loader->addMethodCall('addPath', [$dir, self::THEME_NAMESPACE, false]);
        }

        // The cache warmer compiles the templates of twig.template_iterator, a map "directory => namespace" (a directory
        // is listed once per key, so the same directory gets keys that differ by trailing slashes, which Finder trims):
        //  - the overlay as "@PageRender" and as "@PageRenderTheme": an application override shadows the overlay file
        //    under "@PageRender", and the file is reached only as "@PageRenderTheme" (the parent of the override);
        //  - the base templates as "@PageRenderTheme" and as "@!PageRender" (the parent of an overlay template, e.g. the
        //    form theme of Rose; TwigBundle lists "@!PageRender" itself only since a later 7.4 release).
        // A template compiled at the first request fails on a read-only cache directory.
        if ($container->hasDefinition('twig.template_iterator')) {
            $iterator = $container->getDefinition('twig.template_iterator');
            $paths = $iterator->getArgument(1);
            if (\is_array($paths)) {
                if (null !== $overlay) {
                    $paths[$overlay] = self::NAMESPACE;
                }
                foreach ($theme->templateDirs() as $dir) {
                    $paths[$dir.'/'] = self::THEME_NAMESPACE;
                }
                $paths[$base.'//'] = '!'.self::NAMESPACE;
                $iterator->replaceArgument(1, $paths);
            }
        }
    }

    private static function samePath(string $a, string $b): bool
    {
        $a = realpath($a) ?: $a;
        $b = realpath($b) ?: $b;

        return rtrim($a, '/\\') === rtrim($b, '/\\');
    }
}

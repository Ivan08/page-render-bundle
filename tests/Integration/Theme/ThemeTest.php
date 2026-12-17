<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\DependencyInjection\ThemeTemplatesPass;
use PageRender\Theme\Theme;
use PageRender\Tests\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Loader\FilesystemLoader;

/**
 * Theme selection ("page_render.theme"): configuration, template lookup order, theme assets of <head>.
 */
final class ThemeTest extends KernelTestCase
{
    public function testRoseIsTheDefaultTheme(): void
    {
        $this->bootKernel();

        self::assertSame('rose', $this->container()->getParameter('page_render.theme.name'));
        $theme = $this->pageRenderConfig()['theme'];
        self::assertIsArray($theme);
        self::assertSame([
            'name' => 'rose',
            'color_scheme' => 'auto',
            'style' => 'petal',
            'stylesheet' => 'bundles/pagerender/themes/rose.css',
            'fonts_stylesheet' => 'bundles/pagerender/themes/rose-fonts.css',
            'head_script' => 'bundles/pagerender/theme-head.js',
            'html_attributes' => ['data-style' => 'petal'],
        ], $theme);
    }

    public function testThemeNameShorthand(): void
    {
        $this->bootKernel(['theme' => 'tailadmin']);

        $theme = $this->pageRenderConfig()['theme'];
        self::assertIsArray($theme);
        self::assertSame('tailadmin', $theme['name']);
        self::assertNull($theme['style'], 'styles are a Rose UI feature');
        self::assertNull($theme['fonts_stylesheet']);
        self::assertSame([], $theme['html_attributes']);
    }

    public function testUnknownThemeIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/"rose", "tailadmin", "tailwind"/');
        $this->bootKernel(['theme' => 'bootstrap']);
    }

    public function testFixedColorSchemeAndRailStyleAreHtmlAttributes(): void
    {
        $this->bootKernel(['theme' => ['name' => 'rose', 'style' => 'rail', 'color_scheme' => 'dark', 'fonts' => false]]);

        $html = $this->twig()->render('@PageRender/layout.html.twig');
        $crawler = $this->crawler($html);

        self::assertSame('rail', $crawler->filter('html')->attr('data-style'));
        self::assertSame('dark', $crawler->filter('html')->attr('data-theme'));
        self::assertCount(0, $crawler->filter('script'), 'a fixed colour scheme needs no head script');
        self::assertSame(['/bundles/pagerender/themes/rose.css'], $this->stylesheets($crawler));
    }

    public function testDefaultLayoutLoadsTheThemeAssetsFirst(): void
    {
        $this->bootKernel();

        $crawler = $this->crawler($this->twig()->render('@PageRender/layout.html.twig'));

        self::assertSame('petal', $crawler->filter('html')->attr('data-style'));
        self::assertNull($crawler->filter('html')->attr('data-theme'), 'set by theme-head.js before first paint');
        $head = $crawler->filter('head > script, head > link[rel="stylesheet"]');
        self::assertSame(
            ['/bundles/pagerender/theme-head.js', '/bundles/pagerender/themes/rose-fonts.css', '/bundles/pagerender/themes/rose.css'],
            $head->each(static fn (Crawler $node): string => (string) ($node->attr('src') ?? $node->attr('href'))),
        );
        self::assertNull($crawler->filter('head > script')->attr('defer'), 'the head script must run before first paint');
        self::assertNull($crawler->filter('head > script')->attr('async'));
    }

    public function testStylesheetCanBeSwitchedOffForApplicationBuilds(): void
    {
        $this->bootKernel(['theme' => ['name' => 'tailwind', 'stylesheet' => false]]);

        $crawler = $this->crawler($this->twig()->render('@PageRender/layout.html.twig'));

        self::assertSame([], $this->stylesheets($crawler));
        self::assertCount(1, $crawler->filter('head > script[src="/bundles/pagerender/theme-head.js"]'));
    }

    /**
     * @return iterable<string, array{Theme}>
     */
    public static function themes(): iterable
    {
        foreach (Theme::cases() as $theme) {
            yield $theme->value => [$theme];
        }
    }

    #[DataProvider('themes')]
    public function testThemeOverlayComesBeforeTheBaseTemplates(Theme $theme): void
    {
        $this->bootKernel(['theme' => $theme->value]);

        $loader = $this->container()->get('twig.loader.native_filesystem');
        self::assertInstanceOf(FilesystemLoader::class, $loader);

        $expected = $theme->templatesDir() ?? Theme::baseTemplatesDir();
        $macros = $loader->getSourceContext('@PageRender/components/_theme.html.twig')->getPath();
        if (is_file($expected.'/components/_theme.html.twig')) {
            self::assertSame(realpath($expected.'/components/_theme.html.twig'), realpath($macros));
        }
        self::assertSame(
            realpath(Theme::baseTemplatesDir().'/components/_theme.html.twig'),
            realpath($loader->getSourceContext('@!PageRender/components/_theme.html.twig')->getPath()),
            '"@!PageRender" is the base version',
        );
        self::assertSame(realpath($macros), realpath($loader->getSourceContext('@'.ThemeTemplatesPass::THEME_NAMESPACE.'/components/_theme.html.twig')->getPath()));
        self::assertSame(array_map(realpath(...), $theme->templateDirs()), array_map(realpath(...), $loader->getPaths(ThemeTemplatesPass::THEME_NAMESPACE)));
    }

    #[DataProvider('themes')]
    public function testPrebuiltThemeAssetsAreShipped(Theme $theme): void
    {
        $public = Theme::bundleDir().'/public/';
        $stylesheet = $public.substr($theme->stylesheetPath(), \strlen(Theme::PUBLIC_PREFIX));

        self::assertFileExists($stylesheet, 'run npm run build:css');
        self::assertStringStartsWith('/*! PageRender theme "'.$theme->value.'"', (string) file_get_contents($stylesheet), 'license banner');
        self::assertFileExists($public.'theme-head.js');
        $fonts = $theme->fontsStylesheetPath();
        if (null !== $fonts) {
            $css = (string) file_get_contents($public.substr($fonts, \strlen(Theme::PUBLIC_PREFIX)));
            preg_match_all('#url\(\./(fonts/[^)]+)\)#', $css, $matches);
            self::assertNotEmpty($matches[1]);
            foreach ($matches[1] as $file) {
                self::assertFileExists($public.'themes/'.$file);
            }
        }
    }

    public function testOverlayIsInsertedAfterTheApplicationOverride(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('page_render.theme.name', 'tailadmin');
        $loader = new Definition(FilesystemLoader::class);
        $loader->addMethodCall('addPath', ['/app/templates/bundles/PageRenderBundle', 'PageRender', false]);
        $loader->addMethodCall('addPath', [Theme::baseTemplatesDir(), 'PageRender', false]);
        $loader->addMethodCall('addPath', [Theme::baseTemplatesDir(), '!PageRender', false]);
        $container->setDefinition('twig.loader.native_filesystem', $loader);

        new ThemeTemplatesPass()->process($container);

        $paths = [];
        foreach ($loader->getMethodCalls() as $call) {
            self::assertIsArray($call);
            $arguments = $call[1] ?? null;
            self::assertIsArray($arguments);
            $paths[] = [$arguments[0] ?? null, $arguments[1] ?? null];
        }
        self::assertSame([
            ['/app/templates/bundles/PageRenderBundle', 'PageRender'],
            [Theme::TailAdmin->templatesDir(), 'PageRender'],
            [Theme::baseTemplatesDir(), 'PageRender'],
            [Theme::baseTemplatesDir(), '!PageRender'],
            [Theme::TailAdmin->templatesDir(), 'PageRenderTheme'],
            [Theme::baseTemplatesDir(), 'PageRenderTheme'],
        ], $paths);
    }

    public function testTemplateIteratorListsTheOverlayAndTheBaseUnderTheThemeNamespaces(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('page_render.theme.name', 'tailadmin');
        $container->setDefinition('twig.loader.native_filesystem', new Definition(FilesystemLoader::class));
        $iterator = new Definition(\stdClass::class, [null, ['/app/extra' => 'Extra']]);
        $container->setDefinition('twig.template_iterator', $iterator);

        new ThemeTemplatesPass()->process($container);

        $overlay = Theme::TailAdmin->templatesDir();
        self::assertNotNull($overlay);
        // A map "directory => namespace": the same directory is listed under another namespace with another key (trailing slashes).
        self::assertSame([
            '/app/extra' => 'Extra',
            $overlay => 'PageRender',
            $overlay.'/' => 'PageRenderTheme',
            Theme::baseTemplatesDir().'/' => 'PageRenderTheme',
            Theme::baseTemplatesDir().'//' => '!PageRender',
        ], $iterator->getArgument(1));
    }

    public function testTemplateIteratorOfAThemeWithoutAnOverlayListsTheBaseUnderTheThemeNamespace(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('page_render.theme.name', 'tailwind');
        $container->setDefinition('twig.loader.native_filesystem', new Definition(FilesystemLoader::class));
        $iterator = new Definition(\stdClass::class, [null, []]);
        $container->setDefinition('twig.template_iterator', $iterator);

        new ThemeTemplatesPass()->process($container);

        self::assertSame([
            Theme::baseTemplatesDir().'/' => 'PageRenderTheme',
            Theme::baseTemplatesDir().'//' => '!PageRender',
        ], $iterator->getArgument(1));
    }

    /**
     * @return list<string>
     */
    private function stylesheets(Crawler $crawler): array
    {
        return $crawler->filter('head link[rel="stylesheet"]')->each(static fn (Crawler $link): string => (string) $link->attr('href'));
    }
}

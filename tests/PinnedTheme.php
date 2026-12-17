<?php

declare(strict_types=1);

namespace PageRender\Tests;

use PageRender\DependencyInjection\ThemeTemplatesPass;
use PageRender\Theme\Theme;
use PHPUnit\Framework\TestCase;
use Twig\Loader\FilesystemLoader;

/**
 * Runs a test method (or every method of a test class) with the given theme instead of the default one.
 *
 * Tests that assert the class strings or the icons of a theme pin that theme; structure-only tests (markup, ARIA,
 * data-pr-* hooks) keep the default theme. KernelTestCase::bootKernel() adds "page_render.theme" from the attribute
 * (unless the test passes its own "theme"); hand-made Twig environments build their loader with PinnedTheme::loader().
 * The attribute of the method wins over the attribute of the class (or of a parent class).
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final readonly class PinnedTheme
{
    /** The default theme of the bundle ("page_render.theme.name"). */
    public const Theme DEFAULT = Theme::Rose;

    public function __construct(public Theme $theme)
    {
    }

    /**
     * The theme pinned for the running test, or null when the test uses the default theme.
     */
    public static function of(TestCase $test): ?Theme
    {
        $class = new \ReflectionObject($test);
        $method = $test->name();
        if ($class->hasMethod($method)) {
            foreach ($class->getMethod($method)->getAttributes(self::class) as $attribute) {
                return $attribute->newInstance()->theme;
            }
        }
        for ($current = $class; false !== $current; $current = $current->getParentClass()) {
            foreach ($current->getAttributes(self::class) as $attribute) {
                return $attribute->newInstance()->theme;
            }
        }

        return null;
    }

    /**
     * The theme of the running test: the pinned one or the default one.
     */
    public static function current(TestCase $test): Theme
    {
        return self::of($test) ?? self::DEFAULT;
    }

    /**
     * A filesystem loader with the template lookup of ThemeTemplatesPass (without an application override):
     * "@PageRender" and "@PageRenderTheme" = theme overlay, then base templates; "@!PageRender" = base templates.
     *
     * @param string|list<string> $paths main namespace paths (application templates of the test)
     */
    public static function loader(Theme $theme, string|array $paths = []): FilesystemLoader
    {
        $loader = new FilesystemLoader($paths);
        foreach ($theme->templateDirs() as $dir) {
            $loader->addPath($dir, 'PageRender');
            $loader->addPath($dir, ThemeTemplatesPass::THEME_NAMESPACE);
        }
        $loader->addPath(Theme::baseTemplatesDir(), '!PageRender');

        return $loader;
    }
}

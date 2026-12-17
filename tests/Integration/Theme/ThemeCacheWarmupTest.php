<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Tests\Fixtures\TestKernel;
use PageRender\Tests\KernelTestCase;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Bundle\TwigBundle\CacheWarmer\TemplateCacheWarmer;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Twig\Cache\FilesystemCache;

/**
 * cache:warmup compiles the templates of twig.template_iterator. A template of the theme that the application
 * overrides is shadowed under "@PageRender" and reached only as "@PageRenderTheme" (the override extends it): the
 * warmer has to compile it under that name, or the first request compiles it (and fails on a read-only cache).
 */
final class ThemeCacheWarmupTest extends KernelTestCase
{
    private string $cacheDir = '';

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir().'/page-render-twig-warmup-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->cacheDir);
        parent::tearDown();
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
    public function testIteratorListsTheThemeTemplatesUnderTheThemeNamespace(Theme $theme): void
    {
        $this->bootGivenKernel(new TestKernel(['theme' => $theme->value], appTemplates: 'app-override'));

        $templates = iterator_to_array($this->templateIterator(), false);

        self::assertContains('@PageRenderTheme/components/_theme.html.twig', $templates);
        self::assertContains('@PageRenderTheme/form/theme.html.twig', $templates);
        self::assertContains('@PageRender/components/_theme.html.twig', $templates, 'the application override');
        self::assertContains('@!PageRender/components/_theme.html.twig', $templates);
        foreach ($this->templateNames($theme) as $name) {
            self::assertContains('@PageRenderTheme/'.$name, $templates);
            self::assertContains('@PageRender/'.$name, $templates);
        }
    }

    /**
     * A separate process: Twig writes a compiled template only when its class is not loaded yet, and other tests of this
     * process have loaded the base templates.
     */
    #[DataProvider('themes')]
    #[RunInSeparateProcess]
    public function testWarmerCompilesTheTemplatesThatAnApplicationOverrideShadows(Theme $theme): void
    {
        $this->bootGivenKernel(new TestKernel(['theme' => $theme->value], appTemplates: 'app-override'));
        $twig = $this->twig();
        $cache = new FilesystemCache($this->cacheDir);

        new TemplateCacheWarmer($this->container(), $this->templateIterator(), $cache)->warmUp($this->cacheDir, $this->cacheDir);

        $missing = [];
        foreach ($this->templateNames($theme) as $name) {
            foreach (['@PageRenderTheme/', '@PageRender/', '@!PageRender/'] as $namespace) {
                if ($twig->getLoader()->exists($namespace.$name) && !is_file($cache->generateKey($namespace.$name, $twig->getTemplateClass($namespace.$name)))) {
                    $missing[] = $namespace.$name;
                }
            }
        }

        self::assertSame([], $missing, 'Templates that the cache warmer did not compile.');
        // The application override shadows these two under "@PageRender" for every theme; the theme file is their parent.
        foreach (['components/_theme.html.twig', 'form/theme.html.twig'] as $name) {
            self::assertFileExists($cache->generateKey('@PageRenderTheme/'.$name, $twig->getTemplateClass('@PageRenderTheme/'.$name)));
            self::assertFileExists($cache->generateKey('@PageRender/'.$name, $twig->getTemplateClass('@PageRender/'.$name)));
        }
    }

    /**
     * @return \Traversable<int, string>
     */
    private function templateIterator(): \Traversable
    {
        $iterator = $this->service('twig.template_iterator');
        self::assertInstanceOf(\IteratorAggregate::class, $iterator);

        return $iterator;
    }

    /**
     * Names of the templates of the theme directories (overlay and base).
     *
     * @return list<string>
     */
    private function templateNames(Theme $theme): array
    {
        $names = [];
        foreach ($theme->templateDirs() as $dir) {
            foreach (Finder::create()->files()->in($dir)->name('*.twig') as $file) {
                $names[str_replace('\\', '/', $file->getRelativePathname())] = true;
            }
        }
        $names = array_keys($names);
        sort($names);

        return $names;
    }
}

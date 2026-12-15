<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Rendering;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\WidgetRegistry;
use PageRender\Page\Page;
use PageRender\Rendering\AssetCollector;
use PageRender\Tests\Fixtures\Block\AssetBlock;
use PageRender\Tests\Fixtures\Block\ContainerBlock;
use PageRender\Tests\Fixtures\Block\TextBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AssetCollectorTest extends TestCase
{
    public function testPageWithoutAssetsGetsOnlyTheBundleScript(): void
    {
        $assets = new AssetCollector()->collect(Page::create('X')->add(new TextBlock('a')));

        self::assertSame(['stylesheets' => [], 'scripts' => [AssetCollector::SCRIPT_PATH]], $assets);
    }

    public function testScriptFlagDisablesTheBundleScript(): void
    {
        $assets = new AssetCollector(new WidgetRegistry(), false)->collect(Page::create('X')->script('js/app.js'));

        self::assertSame(['js/app.js'], $assets['scripts']);
    }

    public function testOrderAndDeduplication(): void
    {
        $page = Page::create('X')
            ->stylesheet('css/page.css')
            ->script('js/page.js')
            ->add(
                new AssetBlock(['css/a.css', 'css/page.css'], ['js/a.js']),
                new TextBlock('no assets'),
                new AssetBlock(['css/b.css', 'css/a.css'], ['js/page.js', 'js/b.js']),
            );

        $assets = new AssetCollector()->collect($page);

        self::assertSame(['css/page.css', 'css/a.css', 'css/b.css'], $assets['stylesheets']);
        self::assertSame(['js/page.js', 'js/a.js', 'js/b.js', AssetCollector::SCRIPT_PATH], $assets['scripts']);
    }

    public function testChildrenOfContainerBlocksAreWalkedInDocumentOrder(): void
    {
        $page = Page::create('X')->add(
            new ContainerBlock(new AssetBlock(['css/child-1.css']), new ContainerBlock(new AssetBlock(['css/grandchild.css']))),
            new AssetBlock(['css/sibling.css']),
        );

        self::assertSame(['css/child-1.css', 'css/grandchild.css', 'css/sibling.css'], new AssetCollector()->collect($page)['stylesheets']);
    }

    public function testWidgetAssetsComeFromTheRegistryAfterBlockAssets(): void
    {
        $registry = new WidgetRegistry([
            'editor' => ['template' => 'widgets/editor.html.twig', 'stylesheets' => ['css/editor.css'], 'scripts' => ['js/editor.js']],
            'color' => ['template' => 'widgets/color.html.twig', 'scripts' => ['js/color.js', 'js/editor.js']],
        ]);
        $page = Page::create('X')->add(
            new AssetBlock(['css/form.css'], ['js/form.js'], ['auto', 'editor', 'color', 'editor']),
            new AssetBlock([], [], ['color']),
        );

        $assets = new AssetCollector($registry)->collect($page);

        self::assertSame(['css/form.css', 'css/editor.css'], $assets['stylesheets']);
        self::assertSame(['js/form.js', 'js/editor.js', 'js/color.js', AssetCollector::SCRIPT_PATH], $assets['scripts']);
    }

    public function testWidgetAssetsAreOnlyAddedWhenAWidgetIsUsed(): void
    {
        $registry = new WidgetRegistry(['editor' => ['template' => 'w.html.twig', 'scripts' => ['js/editor.js']]]);

        self::assertSame([AssetCollector::SCRIPT_PATH], new AssetCollector($registry)->collect(Page::create('X')->add(new AssetBlock()))['scripts']);
    }

    public function testTemplateBlockDeclaresItsOwnAssets(): void
    {
        $chart = \PageRender\Block\TemplateBlock::create('admin/_chart.html.twig')->script('js/chart.js', 'js/chart.js')->stylesheet('css/chart.css');
        $page = Page::create('X')->add($chart, \PageRender\Block\TemplateBlock::create('admin/_chart.html.twig')->script('js/chart.js'));
        $assets = new AssetCollector()->collect($page);

        self::assertSame(['css/chart.css'], $assets['stylesheets']);
        self::assertSame(['js/chart.js', AssetCollector::SCRIPT_PATH], $assets['scripts']);
        self::assertSame([AssetCollector::SCRIPT_PATH], new AssetCollector()->collect(Page::create('Y'))['scripts'], 'only when the block is on the page');
    }

    public function testBundleScriptIsAlwaysLast(): void
    {
        $page = Page::create('X')->script(AssetCollector::SCRIPT_PATH, 'js/after.js');

        self::assertSame(['js/after.js', AssetCollector::SCRIPT_PATH], new AssetCollector()->collect($page)['scripts']);
    }

    public function testCustomScriptPath(): void
    {
        self::assertSame(['assets/pr.js'], new AssetCollector(new WidgetRegistry(), true, 'assets/pr.js')->collect(Page::create('X'))['scripts']);
    }

    public function testUnknownWidgetFailsWithTheListOfKnownWidgets(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown form widget "nope"');

        new AssetCollector()->collect(Page::create('X')->add(new AssetBlock([], [], ['nope'])));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPaths(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/javascript,alert(1)'];
        yield 'mailto' => ['mailto:a@example.com'];
        yield 'empty' => [''];
        yield 'blank' => ['  '];
    }

    #[DataProvider('invalidPaths')]
    public function testUnsafeOrEmptyPathsAreRejected(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AssetCollector()->collect(Page::create('X')->add(new AssetBlock([], [$path])));
    }

    public function testAbsoluteUrlsAreAllowed(): void
    {
        $page = Page::create('X')->stylesheet('https://cdn.example.com/a.css')->script('//cdn.example.com/a.js');

        $assets = new AssetCollector()->collect($page);

        self::assertSame(['https://cdn.example.com/a.css'], $assets['stylesheets']);
        self::assertSame(['//cdn.example.com/a.js', AssetCollector::SCRIPT_PATH], $assets['scripts']);
    }
}

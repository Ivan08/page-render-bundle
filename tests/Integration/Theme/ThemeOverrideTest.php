<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Block\FormBlock;
use PageRender\Form\Field;
use PageRender\Tests\Fixtures\Form\ItemType;
use PageRender\Tests\Fixtures\TestKernel;
use PageRender\Tests\Integration\Form\FormTestCase;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Twig\Loader\FilesystemLoader;

/**
 * Application overrides that build on the theme (tests/Fixtures/app-override/bundles/PageRenderBundle):
 *  - components/_theme.html.twig extends "@PageRenderTheme/components/_theme.html.twig" and defines two macros only;
 *    Twig looks the other macros up in the parent template;
 *  - form/theme.html.twig extends "@PageRenderTheme/form/theme.html.twig" and replaces one block;
 *  - blocks/alert.html.twig has no Twig blocks to extend: it is a whole file that includes the theme version.
 */
final class ThemeOverrideTest extends FormTestCase
{
    private const string IMPORT = "{% import '@PageRender/components/_theme.html.twig' as theme %}";
    private const string THEME_IMPORT = "{% import '@PageRenderTheme/components/_theme.html.twig' as theme %}";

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
    public function testApplicationFileWinsOverTheThemeFileUnderThePageRenderNamespace(Theme $theme): void
    {
        $this->bootOverridden($theme);

        $loader = $this->service('twig.loader.native_filesystem');
        self::assertInstanceOf(FilesystemLoader::class, $loader);
        foreach (['components/_theme.html.twig', 'form/theme.html.twig'] as $name) {
            self::assertStringContainsString('/tests/Fixtures/app-override/bundles/PageRenderBundle/', $loader->getSourceContext('@PageRender/'.$name)->getPath());
            self::assertStringNotContainsString('/tests/Fixtures/app-override/', $loader->getSourceContext('@PageRenderTheme/'.$name)->getPath(), 'the theme namespace skips the application override');
            self::assertStringNotContainsString('/tests/Fixtures/app-override/', $loader->getSourceContext('@!PageRender/'.$name)->getPath());
        }
    }

    #[DataProvider('themes')]
    public function testPartialMacroOverrideReplacesOnlyItsMacros(Theme $theme): void
    {
        $this->bootOverridden($theme);

        $overridden = $this->renderString(self::IMPORT.'{{ theme.button("primary") }}|{{ theme.page_title() }}');
        self::assertSame('app-button app-button-primary|app-page-title', $overridden);

        // The theme version of the same macros is different (the test does not pass vacuously).
        $themed = $this->renderString(self::THEME_IMPORT.'{{ theme.button("primary") }}|{{ theme.page_title() }}');
        self::assertNotSame('', trim($themed, '|'));
        self::assertStringNotContainsString('app-', $themed);

        // Every other macro comes from the theme through the parent template: same output, any arguments, defaults and named arguments.
        $calls = [
            'theme.page_body()',
            'theme.page_main()',
            'theme.table_th("right", true)',
            'theme.input(true, "filter")',
            'theme.label(required: true)',
            'theme.icon_class("button")',
            'theme.focus_ring(true)',
            'theme.form_switch_input()',
            'theme.page_breadcrumbs_text(true)',
            'theme.form_required("label")',
        ];
        foreach ($calls as $call) {
            $expected = $this->renderString(self::THEME_IMPORT.'{{ '.$call.' }}');
            self::assertSame($expected, $this->renderString(self::IMPORT.'{{ '.$call.' }}'), $call);
        }
        self::assertNotSame('', $this->renderString(self::IMPORT.'{{ theme.page_body() }}'));
    }

    public function testMacrosCanBeImportedByName(): void
    {
        $this->bootOverridden(Theme::Rose);

        $html = $this->renderString("{% from '@PageRender/components/_theme.html.twig' import button, table_empty %}{{ button('danger') }}|{{ table_empty() }}");
        $expected = $this->renderString(self::THEME_IMPORT.'{{ theme.table_empty() }}');

        self::assertSame('app-button app-button-danger|'.$expected, $html);
    }

    #[DataProvider('themes')]
    public function testPagesUseTheOverriddenAndTheThemeMacros(Theme $theme): void
    {
        $this->bootOverridden($theme);
        $client = $this->container()->get('test.client');
        self::assertInstanceOf(KernelBrowser::class, $client);

        $crawler = $client->request('GET', '/test/showcase');

        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertSame('app-page-title', $crawler->filter('h1')->attr('class'));
        self::assertGreaterThan(0, $crawler->filter('a.app-button, button.app-button')->count(), 'action buttons use the overridden macro');
        self::assertGreaterThan(0, $crawler->filter('.app-button-primary')->count(), 'the variant argument reaches the macro');
        // The macros that the application did not override: body and main classes of the theme.
        self::assertSame($this->renderString(self::THEME_IMPORT.'{{ theme.page_body() }}'), $crawler->filter('body')->attr('class'));
        self::assertSame($this->renderString(self::THEME_IMPORT.'{{ theme.page_main() }}'), $crawler->filter('main')->attr('class'));
        self::assertGreaterThan(0, $crawler->filter('#items table')->count());

        // A template without Twig blocks (the alert block) is overridden as a whole file and includes the theme version.
        self::assertCount(1, $crawler->filter('[data-app-alert] > [role="status"]'));
    }

    #[DataProvider('themes')]
    public function testFormThemeOverrideExtendsTheThemeBlockByBlock(Theme $theme): void
    {
        $this->bootOverridden($theme);
        $block = FormBlock::create($this->createForm(ItemType::class, ['active' => true]))->rows('title', Field::create('active')->widget('switch'));
        $custom = $this->render($block);

        // The overridden block wraps the switch of the theme (parent()).
        $switch = $custom->filter('[data-app-switch]');
        self::assertCount(1, $switch);
        self::assertSame('switch', $switch->filter('input#item_active')->attr('role'));

        // The other blocks (here the row of a text field) are the ones of the theme.
        $this->bootKernel(['theme' => $theme->value]);
        $this->pushRequest('/test-form', [], ['_route' => 'test_form_index', '_route_params' => []]);
        $themed = $this->render(FormBlock::create($this->createForm(ItemType::class, ['active' => true]))->rows('title', Field::create('active')->widget('switch')));

        self::assertCount(0, $themed->filter('[data-app-switch]'));
        self::assertSame($themed->filter('#item_title')->outerHtml(), $custom->filter('#item_title')->outerHtml());
        self::assertSame($themed->filter('label[for="item_title"]')->outerHtml(), $custom->filter('label[for="item_title"]')->outerHtml());
        self::assertSame($themed->filter('input#item_active')->outerHtml(), $switch->filter('input#item_active')->outerHtml());
    }

    private function bootOverridden(Theme $theme): void
    {
        $this->bootGivenKernel(new TestKernel(['theme' => $theme->value], appTemplates: 'app-override'));
        $this->request = $this->pushRequest('/test-form', [], ['_route' => 'test_form_index', '_route_params' => []]);
    }
}

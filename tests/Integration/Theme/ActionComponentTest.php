<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Icon;
use PageRender\Tests\KernelTestCase;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Error\RuntimeError;

/**
 * @PageRender/components/action.html.twig: rel of links and forms opened in another window, Turbo prefetch of
 * confirmed links and the fallback of icons that do not render.
 */
final class ActionComponentTest extends KernelTestCase
{
    protected function setUp(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function modes(): iterable
    {
        yield 'button' => ['button'];
        yield 'row' => ['row'];
        yield 'menu' => ['menu'];
    }

    #[DataProvider('modes')]
    public function testNamedTargetWithAnAbsoluteUrlGetsNoopener(string $mode): void
    {
        $link = $this->render(Action::link('Open site', url: 'https://user-site.example/')->target('site_preview'), $mode)->filter('a');

        self::assertSame('site_preview', $link->attr('target'));
        self::assertSame('noopener noreferrer', $link->attr('rel'), 'The opened page must not get window.opener (reverse tabnabbing).');
    }

    public function testNamedTargetWithAProtocolRelativeUrlGetsNoopener(): void
    {
        $link = $this->render(Action::link('Open site', url: fn (): string => '//user-site.example/')->target('site_preview'))->filter('a');

        self::assertSame('noopener noreferrer', $link->attr('rel'));
    }

    public function testNamedTargetWithARelativeUrlKeepsTheWindowReusable(): void
    {
        $link = $this->render(Action::link('Preview', url: '/items/1/preview')->target('preview'))->filter('a');

        self::assertSame('preview', $link->attr('target'));
        self::assertNull($link->attr('rel'));
    }

    public function testBlankTargetAndSameContextTargets(): void
    {
        self::assertSame('noopener noreferrer', $this->render(Action::link('New tab', url: '/items')->target('_blank'))->filter('a')->attr('rel'));
        self::assertNull($this->render(Action::link('Top', url: 'https://example.com/')->target('_top'))->filter('a')->attr('rel'));
        self::assertNull($this->render(Action::link('No target', url: 'https://example.com/'))->filter('a')->attr('rel'));
    }

    public function testApplicationRelIsMergedIntoASingleAttribute(): void
    {
        $html = $this->html(Action::link('Docs', url: 'https://docs.example/')->target('_blank')->attr(['rel' => 'external nofollow']));

        self::assertSame(1, substr_count($html, ' rel="'), 'No duplicate rel attribute.');
        self::assertSame('external nofollow noopener noreferrer', $this->crawler($html)->filter('a')->attr('rel'));

        $opener = $this->render(Action::link('Docs', url: 'https://docs.example/')->target('_blank')->attr(['rel' => 'opener']))->filter('a');
        self::assertSame('opener', $opener->attr('rel'), 'rel="opener" is an explicit opt-out.');
    }

    public function testPostFormWithANamedTargetGetsNoopenerOnly(): void
    {
        $action = Action::post('Export', url: 'https://reports.example/export')->target('report')->csrfTokenId(false)->attr(['rel' => 'external']);
        $crawler = $this->render($action);
        $form = $crawler->filter('form');

        self::assertSame('report', $form->attr('target'));
        // noreferrer would also send "Origin: null" with the POST request.
        self::assertSame('external noopener', $form->attr('rel'));
        self::assertNull($crawler->filter('button')->attr('rel'), 'rel belongs to the form, not to its submit button.');

        $hidden = $this->render($action, 'button', 'form')->filter('form');
        self::assertSame('external noopener', $hidden->attr('rel'), 'The standalone form of part "form" too.');

        self::assertNull($this->render(Action::post('Save', url: '/items/1')->target('preview')->csrfTokenId(false))->filter('form')->attr('rel'));
    }

    #[DataProvider('modes')]
    public function testConfirmedLinksAreNeverPrefetched(string $mode): void
    {
        $html = $this->html(Action::link('Regenerate API key', url: '/account/api-key/regenerate')->confirm('Really regenerate?')->attr(['data-turbo-prefetch' => 'true']), $mode);
        $link = $this->crawler($html)->filter('a');

        self::assertSame('Really regenerate?', $link->attr('data-pr-confirm'));
        // Turbo 8 prefetches links on hover: the GET request would run before the confirmation.
        self::assertSame('false', $link->attr('data-turbo-prefetch'));
        self::assertSame(1, substr_count($html, 'data-turbo-prefetch='), 'The application attribute cannot turn prefetching back on.');
    }

    public function testLinksWithoutConfirmationKeepTheirPrefetchAttribute(): void
    {
        self::assertNull($this->render(Action::link('Items', url: '/items'))->filter('a')->attr('data-turbo-prefetch'));
        self::assertSame('true', $this->render(Action::link('Items', url: '/items')->attr(['data-turbo-prefetch' => 'true']))->filter('a')->attr('data-turbo-prefetch'));
    }

    public function testConfirmedLinkInADropdownIsNeverPrefetched(): void
    {
        $crawler = $this->render(Dropdown::more(Action::link('Reset', url: '/items/reset')->confirm('Reset?')));

        self::assertSame('false', $crawler->filter('[role=menu] a[data-pr-confirm]')->attr('data-turbo-prefetch'));
    }

    public function testUnknownIconFailsLoudlyInDebugMode(): void
    {
        try {
            // "logbook" is an icon of no theme (Rose UI has "history")
            $this->html(Action::link('Журнал', url: '/log/1')->icon('logbook'), 'row');
            self::fail('An unknown icon must throw when Twig debug is on.');
        } catch (RuntimeError $e) {
            self::assertStringContainsString('Unknown icon "logbook"', $e->getMessage());
            self::assertStringContainsString('templates/bundles/PageRenderBundle/icons/logbook.svg.twig', $e->getMessage());
            self::assertStringContainsString(Icon::Eye->value, $e->getMessage());
        }
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testRowActionWithAnUnknownIconShowsItsLabel(): void
    {
        $this->twig()->disableDebug();
        $link = $this->render(Action::link('Журнал', url: '/log/1')->icon('history'), 'row')->filter('a');

        self::assertCount(0, $link->filter('svg'));
        self::assertCount(0, $link->filter('.sr-only'), 'Not an empty icon-only control.');
        self::assertSame('Журнал', $link->filter('span')->text());
        self::assertNull($link->attr('title'));
        self::assertNotContains('size-8', $this->classes($link), 'Text row action, not the 32px icon square.');
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testRowActionWithoutIconIsATextButton(): void
    {
        $link = $this->render(Action::link('Журнал', url: '/log/1'), 'row')->filter('a');

        self::assertSame('Журнал', $link->text());
        self::assertNotContains('size-8', $this->classes($link));
        self::assertContains('h-8', $this->classes($link));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testIconOnlyActionWithAnUnknownIconShowsItsLabel(): void
    {
        $this->twig()->disableDebug();
        $button = $this->render(Action::post('Archive', url: '/items/1/archive')->icon('archive-box')->iconOnly()->csrfTokenId(false))->filter('button');

        self::assertCount(0, $button->filter('.sr-only'));
        self::assertSame('Archive', $button->text());
        self::assertNotContains('size-10', $this->classes($button));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testIconOnlyActionWithoutIconShowsItsLabel(): void
    {
        $link = $this->render(Action::link('Items', url: '/items')->iconOnly())->filter('a');

        self::assertSame('Items', $link->text());
        self::assertCount(0, $link->filter('.sr-only'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testRowActionWithAKnownIconStaysIconOnly(): void
    {
        $link = $this->render(Action::link('Show', url: '/items/1')->icon(Icon::Eye), 'row')->filter('a');

        self::assertCount(1, $link->filter('svg'));
        self::assertSame('Show', $link->filter('.sr-only')->text());
        self::assertSame('Show', $link->attr('title'));
        self::assertContains('size-8', $this->classes($link));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testIconOnlyDropdownWithAnUnknownIconFallsBackToDots(): void
    {
        $this->twig()->disableDebug();
        $toggle = $this->render(Dropdown::create('Export', 'cloud-export')->iconOnly()->add(Action::link('CSV', url: '/export.csv')))->filter('[data-pr-dropdown-toggle]');

        self::assertSame('Export', $toggle->attr('aria-label'));
        self::assertCount(1, $toggle->filter('svg'), 'Not an empty icon-only toggle.');
        self::assertStringContainsString('M12 6.75a.75.75', (string) $toggle->filter('path')->attr('d'), 'The "dots" icon.');
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testDropdownWithLabelAndAnUnknownIconShowsTheChevron(): void
    {
        $this->twig()->disableDebug();
        $toggle = $this->render(Dropdown::create('Export', 'cloud-export')->add(Action::link('CSV', url: '/export.csv')))->filter('[data-pr-dropdown-toggle]');

        self::assertSame('Export', $toggle->filter('span')->text());
        self::assertSame('m19.5 8.25-7.5 7.5-7.5-7.5', $toggle->filter('path')->attr('d'));
    }

    private function render(Action|Dropdown $action, string $mode = 'button', string $part = 'all'): Crawler
    {
        return $this->crawler($this->html($action, $mode, $part));
    }

    private function html(Action|Dropdown $action, string $mode = 'button', string $part = 'all'): string
    {
        return $this->renderString(
            "{{ include('@PageRender/components/action.html.twig', {action: page_render_action(action), mode: mode, part: part}, with_context = false) }}",
            ['action' => $action, 'mode' => $mode, 'part' => $part],
        );
    }

    /**
     * @return list<string>
     */
    private function classes(Crawler $element): array
    {
        return preg_split('/\s+/', (string) $element->attr('class'), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Block\TabbedFormBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use PageRender\Form\VerticalTab;
use PageRender\Page\Page;
use PageRender\Rendering\PageRenderer;
use PageRender\Tests\Fixtures\Form\ProfileType;

/**
 * A TemplateTab template gets the same context as a TemplateBlock template (page variables, page, page_render, block)
 * plus the form; reserved names cannot be passed as tab variables.
 */
final class TemplateTabContextTest extends FormTestCase
{
    protected function setUp(): void
    {
        $this->boot();
    }

    private function block(TemplateTab $tab, bool $nested = false): TabbedFormBlock
    {
        return TabbedFormBlock::create($this->createForm(ProfileType::class))
            ->id('profile-form')
            ->tab(Tab::create('main', 'Main')->rows('name'), $nested ? Tab::create('more', 'More')->tabs(VerticalTab::create('meta', 'Meta')->rows('seoTitle')) : Tab::create('more', 'More')->rows('seoTitle'), $tab);
    }

    private function renderPage(Page $page): string
    {
        $renderer = $this->service(PageRenderer::class);
        \assert($renderer instanceof PageRenderer);

        return $renderer->render($page, $this->request);
    }

    public function testTemplateTabGetsThePageContext(): void
    {
        $page = Page::create('Profile page')
            ->with('preview_domain', 'https://preview.example')
            ->with('greeting', 'from page')
            ->add($this->block(TemplateTab::create('preview', 'Preview', 'form/page_context_tab.html.twig', ['greeting' => 'from tab'])));

        $crawler = $this->crawler($this->renderPage($page));
        $panel = $crawler->filter('#profile-form-tabs-panel-preview');

        self::assertSame('https://preview.example', $panel->filter('.ctx-domain')->text(), 'Page::with() variables');
        self::assertSame('from tab', $panel->filter('.ctx-greeting')->text(), 'tab variables win over page variables');
        self::assertSame('profile-form', $panel->filter('.ctx-block')->text());
        self::assertSame('Profile page', $panel->filter('.ctx-page')->text());
        self::assertSame('Profile page', $panel->filter('.ctx-page-render')->text());
        self::assertCount(1, $panel->filter('textarea#profile_notes'), 'the template renders form fields');
        self::assertCount(1, $crawler->filter('textarea#profile_notes'), 'fields rendered by the tab are not rendered again');
    }

    public function testTabGroupWithVerticalSubTabsKeepsThePageContext(): void
    {
        $page = Page::create('Nested')
            ->with('preview_domain', 'https://nested.example')
            ->add($this->block(TemplateTab::create('preview', 'Preview', 'form/page_context_tab.html.twig', ['greeting' => 'hi']), true));

        $crawler = $this->crawler($this->renderPage($page));

        self::assertSame('https://nested.example', $crawler->filter('.ctx-domain')->text());
        self::assertSame('Nested', $crawler->filter('.ctx-page')->text());
    }

    public function testTemplateTabWithoutPage(): void
    {
        $crawler = $this->render($this->block(TemplateTab::create('preview', 'Preview', 'form/page_context_tab.html.twig', ['preview_domain' => 'own', 'greeting' => 'hi'])));

        self::assertSame('own', $crawler->filter('.ctx-domain')->text());
        self::assertSame('no page', $crawler->filter('.ctx-page')->text());
        self::assertSame('no page view', $crawler->filter('.ctx-page-render')->text());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reservedNames(): iterable
    {
        foreach (TemplateTab::RESERVED_VARIABLES as $name) {
            yield $name => [$name];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('reservedNames')]
    public function testReservedVariableNamesAreRejected(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf('"%s" cannot be used as a variable name of TemplateTab "preview"', $name));

        TemplateTab::create('preview', 'Preview', 'form/page_context_tab.html.twig', [$name => 'x']);
    }

    public function testReservedNamesCoverThePageContext(): void
    {
        foreach (['form', 'block', 'page', 'page_render'] as $name) {
            self::assertContains($name, TemplateTab::RESERVED_VARIABLES);
        }
        foreach (Page::RESERVED_VARIABLES as $name) {
            self::assertContains($name, TemplateTab::RESERVED_VARIABLES);
        }
    }
}

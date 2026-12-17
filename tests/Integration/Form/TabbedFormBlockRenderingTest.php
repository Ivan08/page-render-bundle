<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Action\Action;
use PageRender\Action\Icon;
use PageRender\Block\TabbedFormBlock;
use PageRender\Form\Field;
use PageRender\Form\LinkTab;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use PageRender\Form\VerticalTab;
use PageRender\Tests\Fixtures\Form\ProfileType;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\FormInterface;

final class TabbedFormBlockRenderingTest extends FormTestCase
{
    protected function setUp(): void
    {
        $this->boot();
    }

    /**
     * @param FormInterface<covariant mixed> $form
     */
    private function block(FormInterface $form): TabbedFormBlock
    {
        return TabbedFormBlock::create($form)
            ->id('profile-form')
            ->title('Profile')
            ->header('name')
            ->tab(
                Tab::create('main', 'Main')->icon(Icon::User)->rows(Row::create('email', 'active'), 'bio'),
                Tab::create('address', 'Address')->rows('address'),
                Tab::create('seo', 'SEO')->tabs(
                    VerticalTab::create('meta', 'Meta')->rows('seoTitle'),
                    VerticalTab::create('text', 'Text')->rows(Field::create('seoDescription')->widget('code')),
                ),
                TemplateTab::create('preview', 'Preview', 'form/preview_tab.html.twig', ['greeting' => 'Hello <b>world</b>']),
                LinkTab::create('history', 'History', Action::link('History', 'test_form_history', ['id' => 7])),
                LinkTab::create('secret', 'Secret', Action::link('Secret', url: '/secret')->visibleIf(static fn (): bool => false)),
            )
            ->secondary(Action::delete('test_form_delete', ['id' => 7]))
            ->cancel(Action::cancel('test_form_index'));
    }

    /**
     * @return array<string, string|null> tab id => aria-selected
     */
    private static function selection(Crawler $tablist): array
    {
        $selection = [];
        foreach ($tablist->children('[role="tab"]') as $tab) {
            \assert($tab instanceof \DOMElement);
            $selection[$tab->getAttribute('data-pr-tab') ?: $tab->getAttribute('id')] = $tab->getAttribute('aria-selected');
        }

        return $selection;
    }

    public function testTabsFollowTheJavaScriptContract(): void
    {
        $html = $this->renderBlock($this->block($this->createForm(ProfileType::class)));
        $crawler = $this->crawler($html);

        $tabs = $crawler->filter('#profile-form-tabs');
        self::assertCount(1, $tabs);
        self::assertNotNull($tabs->attr('data-pr-tabs'));
        self::assertNotNull($tabs->attr('data-pr-tabs-hash'));

        $tablist = $tabs->children('[role="tablist"]');
        self::assertCount(1, $tablist);
        self::assertSame('horizontal', $tablist->attr('aria-orientation'));
        self::assertSame('Profile', $tablist->attr('aria-label'));

        $buttons = $tablist->filter('button[role="tab"]');
        self::assertCount(4, $buttons);
        foreach (['main', 'address', 'seo', 'preview'] as $index => $id) {
            $button = $buttons->eq($index);
            self::assertSame('button', $button->attr('type'));
            self::assertSame('profile-form-tabs-tab-'.$id, $button->attr('id'));
            self::assertSame('profile-form-tabs-panel-'.$id, $button->attr('aria-controls'));
            self::assertSame($id, $button->attr('data-pr-tab'));
            self::assertNull($button->attr('data-pr-tab-error'));

            $panel = $crawler->filter('#profile-form-tabs-panel-'.$id);
            self::assertCount(1, $panel);
            self::assertSame('tabpanel', $panel->attr('role'));
            self::assertSame('profile-form-tabs-tab-'.$id, $panel->attr('aria-labelledby'));
            self::assertSame('0', $panel->attr('tabindex'));
            self::assertNotNull($panel->attr('data-pr-tab-panel'));
        }
        self::assertSame(['main' => 'true', 'address' => 'false', 'seo' => 'false', 'preview' => 'false', 'profile-form-tabs-tab-history' => 'false'], self::selection($tablist));
        self::assertSame('0', $buttons->eq(0)->attr('tabindex'));
        self::assertSame('-1', $buttons->eq(1)->attr('tabindex'));
        self::assertNull($crawler->filter('#profile-form-tabs-panel-main')->attr('hidden'));
        self::assertNotNull($crawler->filter('#profile-form-tabs-panel-address')->attr('hidden'));

        // The icon of the first tab is decorative.
        self::assertCount(1, $buttons->eq(0)->filter('svg[aria-hidden="true"]'));

        // LinkTab: a link, GET only, resolved by the router; hidden actions are omitted.
        $link = $tablist->filter('a[role="tab"]');
        self::assertCount(1, $link);
        self::assertSame('/test-form/7/history', $link->attr('href'));
        self::assertStringNotContainsString('Secret', $tablist->text());

        // Vertical sub-tabs.
        $sub = $crawler->filter('#profile-form-tabs-sub-seo');
        self::assertCount(1, $sub);
        self::assertNull($sub->attr('data-pr-tabs-hash'));
        self::assertSame('vertical', $sub->filter('[role="tablist"]')->attr('aria-orientation'));
        self::assertSame('profile-form-tabs-sub-seo-panel-text', $sub->filter('#profile-form-tabs-sub-seo-tab-text')->attr('aria-controls'));
        self::assertSame('false', $sub->filter('#profile-form-tabs-sub-seo-tab-text')->attr('aria-selected'));
        self::assertSame('true', $sub->filter('#profile-form-tabs-sub-seo-tab-meta')->attr('aria-selected'));
        self::assertSame('false', $sub->filter('textarea#profile_seoDescription')->attr('spellcheck'));

        // Header field above the tabs, fields inside their panels.
        self::assertLessThan(strpos($html, 'id="profile-form-tabs"'), strpos($html, 'id="profile_name"'));
        self::assertCount(1, $crawler->filter('#profile-form-tabs-panel-main #profile_email'));
        self::assertCount(1, $crawler->filter('#profile-form-tabs-panel-address fieldset #profile_address_city'));

        // Template tab: its variables (escaped), the form and the block.
        $preview = $crawler->filter('#profile-form-tabs-panel-preview');
        self::assertSame('Hello <b>world</b>', $preview->filter('.preview-greeting')->text());
        self::assertCount(0, $preview->filter('.preview-greeting b'));
        self::assertSame('profile-form', $preview->filter('.preview-block')->text());
        self::assertCount(1, $preview->filter('#profile_notes'));

        // Hidden field and token rendered once by form_rest().
        self::assertCount(1, $crawler->filter('input[name="profile[_token]"]'));
        self::assertCount(1, $crawler->filter('input[name="profile[internal]"]'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testErrorTabIsMarkedAndSelected(): void
    {
        $form = $this->createForm(ProfileType::class);
        $form->submit(['name' => 'Jane', 'address' => ['city' => 'Paris'], 'notes' => 'x', 'seoTitle' => '']);
        self::assertFalse($form->isValid());

        $crawler = $this->render($this->block($form)->active('address'));
        $tablist = $crawler->filter('#profile-form-tabs > [role="tablist"]');

        self::assertSame(['main' => 'false', 'address' => 'false', 'seo' => 'true', 'preview' => 'false', 'profile-form-tabs-tab-history' => 'false'], self::selection($tablist));
        $seo = $tablist->filter('[data-pr-tab="seo"]');
        self::assertNotNull($seo->attr('data-pr-tab-error'));
        self::assertCount(1, $seo->filter('span.sr-only'));
        self::assertCount(1, $seo->filter('span[aria-hidden="true"].rounded-full'));
        self::assertNull($tablist->filter('[data-pr-tab="main"]')->attr('data-pr-tab-error'));
        self::assertNull($crawler->filter('#profile-form-tabs-panel-seo')->attr('hidden'));
        self::assertNotNull($crawler->filter('#profile-form-tabs-panel-address')->attr('hidden'));

        // The vertical sub-tab with the error is marked and selected too.
        $meta = $crawler->filter('#profile-form-tabs-sub-seo-tab-meta');
        self::assertNotNull($meta->attr('data-pr-tab-error'));
        self::assertSame('true', $meta->attr('aria-selected'));
        self::assertSame('true', $crawler->filter('#profile_seoTitle')->attr('aria-invalid'));
    }

    public function testErrorsRenderedByATemplateTabMarkItsTab(): void
    {
        $form = $this->createForm(ProfileType::class);
        $form->submit(['name' => 'Jane', 'address' => ['city' => 'Paris'], 'seoTitle' => 'x', 'notes' => '']);

        $crawler = $this->render($this->block($form));
        $preview = $crawler->filter('[data-pr-tab="preview"]');

        self::assertNotNull($preview->attr('data-pr-tab-error'));
        self::assertSame('true', $preview->attr('aria-selected'));
        self::assertNull($crawler->filter('#profile-form-tabs-panel-preview')->attr('hidden'));
        self::assertNull($crawler->filter('[data-pr-tab="main"]')->attr('data-pr-tab-error'));
    }

    public function testActiveTabIsSelectedWithoutErrors(): void
    {
        $crawler = $this->render($this->block($this->createForm(ProfileType::class))->active('address')->syncHash(false));

        self::assertSame('true', $crawler->filter('[data-pr-tab="address"]')->attr('aria-selected'));
        self::assertSame('0', $crawler->filter('[data-pr-tab="address"]')->attr('tabindex'));
        self::assertNull($crawler->filter('#profile-form-tabs-panel-address')->attr('hidden'));
        self::assertNull($crawler->filter('#profile-form-tabs')->attr('data-pr-tabs-hash'));
    }

    public function testNoNestedFormsWithADeleteAction(): void
    {
        $html = $this->renderBlock($this->block($this->createForm(ProfileType::class)));
        $crawler = $this->crawler($html);

        self::assertNoNestedForms($html);
        self::assertFormButtonsPointOutside($crawler);
        self::assertCount(1, $crawler->filter('form[name="profile"] button[type="submit"]:not([form])'));
        self::assertCount(1, $crawler->filter('form[name="profile"] a[href="/test-form"]'));
        self::assertCount(1, $crawler->filter('form[action="/test-form/7/delete"]'));
    }

    public function testUnplacedFieldsAreRenderedAfterTheTabs(): void
    {
        $block = TabbedFormBlock::create($this->createForm(ProfileType::class))
            ->id('p')
            ->tab(Tab::create('main', 'Main')->rows('name'));
        $html = $this->renderBlock($block);
        $crawler = $this->crawler($html);

        self::assertCount(1, $crawler->filter('#p-tabs-panel-main #profile_name'));
        self::assertCount(0, $crawler->filter('#p-tabs #profile_email'));
        self::assertCount(1, $crawler->filter('form #profile_email'));
        self::assertCount(1, $crawler->filter('form #profile_address_city'));
        self::assertCount(1, $crawler->filter('input[name="profile[_token]"]'));
        self::assertLessThan(strpos($html, 'id="profile_email"'), strpos($html, 'id="p-tabs-panel-main"'));
    }

    public function testWidgetsAreReported(): void
    {
        self::assertSame(['code'], $this->block($this->createForm(ProfileType::class))->getWidgets());
    }
}

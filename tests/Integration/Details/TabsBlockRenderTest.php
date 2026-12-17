<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Details;

use PageRender\Action\Icon;
use PageRender\Block\DetailsBlock;
use PageRender\Block\SectionBlock;
use PageRender\Block\TabPanel;
use PageRender\Block\TabsBlock;
use PageRender\Block\TemplateBlock;
use PageRender\Page\Page;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\PinnedTheme;
use PageRender\Tests\Unit\Details\Fixture\FormViewBlock;
use PageRender\Tests\Unit\Details\Fixture\TextBlock;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

final class TabsBlockRenderTest extends DetailsTestCase
{
    public function testAriaMarkupFollowsTheContract(): void
    {
        $crawler = $this->renderCrawler(TabsBlock::create()->id('land')->tab(
            TabPanel::create('info', 'Info'),
            TabPanel::create('lands', 'Lands'),
            TabPanel::create('log', 'Log'),
        ));

        $root = $crawler->filter('#land');
        self::assertCount(1, $root);
        self::assertNotNull($root->attr('data-pr-tabs'));
        self::assertNotNull($root->attr('data-pr-tabs-hash'), 'Hash sync is on by default.');

        $tablist = $root->filter('[role=tablist]');
        self::assertCount(1, $tablist);
        self::assertSame('horizontal', $tablist->attr('aria-orientation'));
        self::assertSame('Вкладки', $tablist->attr('aria-label'));

        $tabs = $tablist->filter('button[role=tab]');
        self::assertCount(3, $tabs);
        $panels = $root->filter('[role=tabpanel]');
        self::assertCount(3, $panels);

        foreach (['info', 'lands', 'log'] as $i => $tabId) {
            $tab = $tabs->eq($i);
            $panel = $panels->eq($i);
            $selected = 0 === $i;

            self::assertSame('button', $tab->attr('type'));
            self::assertSame("land-tab-{$tabId}", $tab->attr('id'));
            self::assertSame("land-panel-{$tabId}", $tab->attr('aria-controls'));
            self::assertSame($selected ? 'true' : 'false', $tab->attr('aria-selected'));
            self::assertSame($selected ? '0' : '-1', $tab->attr('tabindex'));
            self::assertSame($tabId, $tab->attr('data-pr-tab'));
            self::assertNull($tab->attr('data-pr-tab-error'));

            self::assertSame("land-panel-{$tabId}", $panel->attr('id'));
            self::assertSame("land-tab-{$tabId}", $panel->attr('aria-labelledby'));
            self::assertSame($tabId, $panel->attr('data-pr-tab-panel'));
            self::assertSame('0', $panel->attr('tabindex'));
            self::assertSame(!$selected, null !== $panel->attr('hidden'));
        }
        self::assertSame(['Info', 'Lands', 'Log'], self::texts($tabs));
    }

    public function testActiveTabAndHashSync(): void
    {
        $crawler = $this->renderCrawler(TabsBlock::create()->id('t')
            ->tab(TabPanel::create('a', 'A'), TabPanel::create('b', 'B'))
            ->active('b')
            ->syncHash(false)
            ->label('Item sections'));

        self::assertNull($crawler->filter('#t')->attr('data-pr-tabs-hash'));
        self::assertSame('Item sections', $crawler->filter('[role=tablist]')->attr('aria-label'));
        self::assertSame('false', $crawler->filter('#t-tab-a')->attr('aria-selected'));
        self::assertSame('true', $crawler->filter('#t-tab-b')->attr('aria-selected'));
        self::assertSame('0', $crawler->filter('#t-tab-b')->attr('tabindex'));
        self::assertNotNull($crawler->filter('#t-panel-a')->attr('hidden'));
        self::assertNull($crawler->filter('#t-panel-b')->attr('hidden'));
    }

    public function testCountBadgeIsShownForZeroAndAbsentForNull(): void
    {
        $crawler = $this->renderCrawler(TabsBlock::create()->id('t')->tab(
            TabPanel::create('none', 'None'),
            TabPanel::create('zero', 'Zero')->count(0),
            TabPanel::create('many', 'Many')->count(12),
        ));

        self::assertSame(['None'], self::texts($crawler->filter('#t-tab-none span')), 'No (empty) badge without a count.');
        self::assertSame(['Zero', '0'], self::texts($crawler->filter('#t-tab-zero span')));
        self::assertSame(['Many', '12'], self::texts($crawler->filter('#t-tab-many span')));
    }

    public function testIconAndEscapedLabels(): void
    {
        foreach (self::XSS as $vector) {
            $html = $this->renderBlock(TabsBlock::create()->id('t')->label($vector)->tab(
                TabPanel::create('a', $vector)->icon(Icon::Info),
            ));

            self::assertNoInjectedMarkup($html);
            $crawler = $this->crawler($html);
            self::assertSame($vector, $crawler->filter('#t-tab-a span')->text('', false));
            self::assertSame($vector, $crawler->filter('[role=tablist]')->attr('aria-label'));
            self::assertCount(1, $crawler->filter('#t-tab-a svg[aria-hidden=true]'));
        }
    }

    public function testNestedBlocksAreRenderedInOrderWithIsolatedContext(): void
    {
        $crawler = $this->renderCrawler(TabsBlock::create()->id('t')->tab(
            TabPanel::create('a', 'A')->add(
                TemplateBlock::create('details/child.html.twig', ['text' => 'a1']),
                new TextBlock('a2'),
                SectionBlock::create('Section')->add(new TextBlock('a3'), TemplateBlock::create('details/child.html.twig', ['text' => 'a4'])),
            ),
            TabPanel::create('b', 'B')->add(new TextBlock('b1')),
        ));

        $children = $crawler->filter('.pr-test-child');
        self::assertSame(['a1', 'a2', 'a3', 'a4', 'b1'], $children->each(static fn (Crawler $c): string => (string) $c->attr('data-text')));
        self::assertSame(['yes', 'yes', 'yes', 'yes', 'yes'], $children->each(static fn (Crawler $c): string => (string) $c->attr('data-isolated')));
        self::assertCount(4, $crawler->filter('#t-panel-a .pr-test-child'));
        self::assertCount(1, $crawler->filter('#t-panel-b .pr-test-child'));
    }

    public function testPageVariablesReachNestedBlocks(): void
    {
        $page = Page::create('Item')->with('extra', 'from page');
        $crawler = $this->renderCrawler(TabsBlock::create()->tab(
            TabPanel::create('a', 'A')->add(TemplateBlock::create('details/template_vars.html.twig', ['title' => 'T'])),
        ), $page);

        $vars = $crawler->filter('.pr-test-vars');
        self::assertSame('from page', $vars->attr('data-extra'));
        self::assertSame('Item', $vars->attr('data-page'));
        self::assertSame('no', $vars->attr('data-leaked'));
    }

    public function testLazyPanelRendersTurboFrameWithFallbackLink(): void
    {
        $this->bootKernel();
        /** @var UrlGeneratorInterface $router */
        $router = $this->service('router');
        $url = $router->generate('test_details_lazy', ['tab' => 'log']);

        $crawler = $this->renderCrawler(TabsBlock::create()->id('t')->tab(
            TabPanel::create('info', 'Info')->add(new TextBlock('info')),
            TabPanel::create('log', 'Log')->lazy($url, 'item-log'),
        ));

        $frame = $crawler->filter('#t-panel-log > turbo-frame');
        self::assertCount(1, $frame);
        self::assertSame('item-log', $frame->attr('id'));
        self::assertSame('/details/lazy/log', $frame->attr('src'));
        self::assertSame('lazy', $frame->attr('loading'));
        self::assertSame('Загрузка…', $frame->filter('span')->text());
        $link = $frame->filter('a');
        self::assertSame('/details/lazy/log', $link->attr('href'));
        self::assertSame('_top', $link->attr('data-turbo-frame'));
        self::assertSame('Открыть содержимое вкладки', $link->text());
        self::assertNotNull($crawler->filter('#t-panel-log')->attr('hidden'));
    }

    public function testLazyFrameUrlIsEscaped(): void
    {
        $url = '/details/lazy/log?q="><svg onload=alert(1)><script>alert(1)</script>';
        $html = $this->renderBlock(TabsBlock::create()->tab(TabPanel::create('log', 'Log')->lazy($url)));

        self::assertNoInjectedMarkup($html);
        $frame = $this->crawler($html)->filter('turbo-frame');
        self::assertSame('log', $frame->attr('id'), 'The frame id defaults to the tab id.');
        self::assertSame($url, $frame->attr('src'));
        self::assertSame($url, $frame->filter('a')->attr('href'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testTabWithInvalidFormIsSelectedAndMarked(): void
    {
        $crawler = $this->renderCrawler(TabsBlock::create()->id('t')->tab(
            TabPanel::create('a', 'A')->add(new TextBlock('a')),
            TabPanel::create('b', 'B')->add(FormViewBlock::withValidity(false)),
        )->active('a'));

        self::assertSame('false', $crawler->filter('#t-tab-a')->attr('aria-selected'));
        $tab = $crawler->filter('#t-tab-b');
        self::assertSame('true', $tab->attr('aria-selected'));
        self::assertNotNull($tab->attr('data-pr-tab-error'));
        self::assertSame('Есть ошибки', $tab->filter('.sr-only')->text());
        self::assertNull($crawler->filter('#t-panel-b')->attr('hidden'));
    }

    public function testRealInvalidFormMarksItsTab(): void
    {
        $this->bootKernel();
        $this->pushRequest('/');
        /** @var FormFactoryInterface $factory */
        $factory = $this->service('form.factory');
        $form = $factory->createNamedBuilder('item', options: ['csrf_protection' => false])
            ->add('name', TextType::class, ['constraints' => [new NotBlank()]])
            ->getForm();
        $form->submit(['name' => '']);
        self::assertFalse($form->isValid());

        $crawler = $this->renderCrawler(TabsBlock::create()->id('t')->tab(
            TabPanel::create('a', 'A'),
            TabPanel::create('b', 'B')->add(new FormViewBlock($form->createView())),
        ));

        self::assertSame('true', $crawler->filter('#t-tab-b')->attr('aria-selected'));
        self::assertNotNull($crawler->filter('#t-tab-b')->attr('data-pr-tab-error'));
    }

    public function testEmptyTabsRenderNothing(): void
    {
        self::assertSame('', trim($this->renderBlock(TabsBlock::create())));
    }

    public function testNestedTabGroupsHaveTheirOwnIds(): void
    {
        $inner = TabsBlock::create()->id('inner')->tab(TabPanel::create('a', 'Inner A'), TabPanel::create('b', 'Inner B'));
        $crawler = $this->renderCrawler(TabsBlock::create()->id('outer')->tab(
            TabPanel::create('a', 'Outer A')->add($inner),
            TabPanel::create('b', 'Outer B'),
        ));

        self::assertCount(2, $crawler->filter('[data-pr-tabs]'));
        self::assertCount(1, $crawler->filter('#outer-panel-a #inner [role=tablist]'));
        self::assertSame(['outer-tab-a', 'outer-tab-b', 'inner-tab-a', 'inner-tab-b'], $crawler->filter('[role=tab]')->each(static fn (Crawler $c): string => (string) $c->attr('id')));
        $ids = $crawler->filter('[id]')->each(static fn (Crawler $c): string => (string) $c->attr('id'));
        self::assertSame($ids, array_values(array_unique($ids)), 'DOM ids are unique.');
    }

    public function testDetailsInsideTabs(): void
    {
        $crawler = $this->renderCrawler(TabsBlock::create()->tab(
            TabPanel::create('info', 'Info')->add(DetailsBlock::create(new Item(3, 'Three'))->field('Name', 'name')),
        ));

        self::assertSame('Three', $crawler->filter('[role=tabpanel] dl dd')->text());
    }
}

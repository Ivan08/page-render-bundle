<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Rendering;

use PageRender\Action\Action;
use PageRender\Block\FormBlock;
use PageRender\Block\TableBlock;
use PageRender\Block\TabPanel;
use PageRender\Block\TabsBlock;
use PageRender\Formatter\Format;
use PageRender\Page\Page;
use PageRender\Pagination\Pagination;
use PageRender\Rendering\PageRenderer;
use PageRender\Table\Sort;
use PageRender\Tests\Fixtures\Form\FilterType;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\KernelTestCase;
use PageRender\Value\Row;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Turbo frames rendered by the bundle (Page::turboFrame() and lazy tabs) target "_top": every link inside them
 * navigates the whole page (row links, row and header actions, formatter links), except the navigations that reload
 * the same page with other parameters (pagination, sort links, the filter form and its reset link), which carry
 * data-turbo-frame="{frame id}". Otherwise Turbo would load e.g. an "edit" page into the frame and show
 * "Content missing".
 */
final class TurboFrameNavigationTest extends KernelTestCase
{
    private function renderer(): PageRenderer
    {
        $renderer = $this->service(PageRenderer::class);
        \assert($renderer instanceof PageRenderer);

        return $renderer;
    }

    /**
     * A list page: filter + sortable, paginated table with a row link, a row action and a link formatter.
     */
    private function listPage(Request $request, ?string $frame): Page
    {
        $forms = $this->service('form.factory');
        \assert($forms instanceof FormFactoryInterface);
        $filter = $forms->createNamed('filter', FilterType::class);
        $filter->handleRequest($request);

        $page = Page::create('Items')
            ->actions(Action::create('app_item_new'))
            ->add(
                FormBlock::filter($filter)->id('items-filter'),
                TableBlock::create([new Item(1, 'One'), new Item(2, 'Two')])->id('list')
                    ->column('Name', 'name')->sortable()
                    ->column('Open', 'id', Format::route('app_item_show', ['id' => Row::path('id')]))
                    ->rowLink(Action::show('app_item_show', ['id' => Row::path('id')]))
                    ->rowActions(Action::edit('app_item_edit', ['id' => Row::path('id')]))
                    ->sort(Sort::fromRequest($request, ['name' => 'name']))
                    ->pagination(Pagination::fromRequest($request, 2)->withTotal(6)),
            );

        return null === $frame ? $page : $page->turboFrame($frame);
    }

    /**
     * @param array<string, mixed> $server
     */
    private function listRequest(array $server = []): Request
    {
        return $this->pushRequest('/items', ['filter' => ['q' => 'a'], 'sort' => 'name', 'page' => '2'], ['_route' => 'app_item_index', '_route_params' => []], $server);
    }

    /**
     * Only pagination, sort links, the filter form and its reset link stay in the frame.
     */
    private static function assertOnlyListNavigationTargetsTheFrame(Crawler $frame, string $frameId): void
    {
        $pager = $frame->filter('#list nav a');
        self::assertGreaterThan(1, $pager->count());
        foreach ($pager as $link) {
            \assert($link instanceof \DOMElement);
            self::assertSame($frameId, $link->getAttribute('data-turbo-frame'), 'pagination link '.$link->getAttribute('href'));
        }
        $sort = $frame->filter('#list thead a');
        self::assertCount(1, $sort);
        self::assertSame($frameId, $sort->attr('data-turbo-frame'));

        $form = $frame->filter('#items-filter form');
        self::assertCount(1, $form);
        self::assertSame($frameId, $form->attr('data-turbo-frame'));
        self::assertSame('get', $form->attr('method'));
        $reset = $form->filter('a');
        self::assertCount(1, $reset);
        self::assertSame('/items?sort=name', $reset->attr('href'));
        self::assertSame($frameId, $reset->attr('data-turbo-frame'));

        // Row link (row and its real <a>), row action and formatter link leave the frame (target="_top" of the frame).
        self::assertCount(2, $frame->filter('#list tbody tr[data-pr-href]'));
        self::assertCount(0, $frame->filter('#list tbody [data-turbo-frame]'), 'row links, row actions and formatter links navigate the whole page');
        self::assertCount(2, $frame->filter('#list tbody a[href="/items/1"]'), 'row link and formatter link');
        self::assertCount(1, $frame->filter('#list tbody a[href="/items/1/edit"]'));

        // Nothing else in the frame targets it.
        $targeted = $frame->filter('[data-turbo-frame]')->count();
        self::assertSame($pager->count() + 3, $targeted);
    }

    public function testFullPageFrameTargetsTopAndOnlyListNavigationStaysInTheFrame(): void
    {
        $request = $this->listRequest();
        $crawler = $this->crawler($this->renderer()->render($this->listPage($request, 'items'), $request));

        $frame = $crawler->filter('main turbo-frame#items');
        self::assertCount(1, $frame);
        self::assertSame('_top', $frame->attr('target'));
        self::assertOnlyListNavigationTargetsTheFrame($frame, 'items');

        // The header (outside of the frame) is not targeted either.
        self::assertCount(0, $crawler->filter('main > header [data-turbo-frame]'));
    }

    public function testFrameResponseTargetsTopAndKeepsListNavigationInTheFrame(): void
    {
        $request = $this->listRequest(['HTTP_TURBO_FRAME' => 'items']);
        $html = $this->renderer()->render($this->listPage($request, 'items'), $request);

        self::assertStringStartsWith('<turbo-frame id="items" target="_top"', trim($html));
        $frame = $this->crawler($html)->filter('turbo-frame#items');
        self::assertOnlyListNavigationTargetsTheFrame($frame, 'items');
    }

    public function testPageWithoutFrameHasNoFrameTargets(): void
    {
        $request = $this->listRequest();
        $html = $this->renderer()->render($this->listPage($request, null), $request);

        self::assertStringNotContainsString('turbo-frame', $html);
        self::assertStringNotContainsString('target="_top"', $html);
    }

    public function testBlockRenderedWithoutPageHasNoFrameTargets(): void
    {
        $request = $this->listRequest();
        $page = $this->listPage($request, 'items');
        $html = '';
        foreach ($page->blocks as $block) {
            $html .= $this->twig()->render($block->getTemplate(), ['block' => $block, 'page' => null, 'page_render' => null]);
        }

        self::assertStringNotContainsString('data-turbo-frame', $html);
    }

    public function testCustomResetTargetsAreNotRoutedToTheFrame(): void
    {
        $request = $this->listRequest();
        $forms = $this->service('form.factory');
        \assert($forms instanceof FormFactoryInterface);
        $page = Page::create('Items')->turboFrame('items')->add(
            FormBlock::filter($forms->createNamed('filter', FilterType::class))->id('by-url')->reset('/items?preset=all'),
            FormBlock::filter($forms->createNamed('other', FilterType::class))->id('by-action')->reset(Action::link('Clear', 'app_item_index')),
        );
        $crawler = $this->crawler($this->renderer()->render($page, $request));

        // A reset URL or Action given by the application may point to another page: it navigates the whole page.
        self::assertNull($crawler->filter('#by-url form a[href="/items?preset=all"]')->attr('data-turbo-frame'));
        self::assertNull($crawler->filter('#by-action form a[href="/items"]')->attr('data-turbo-frame'));
        // The forms themselves stay in the frame.
        self::assertSame('items', $crawler->filter('#by-url form')->attr('data-turbo-frame'));
    }

    public function testFormTypeFrameTargetWins(): void
    {
        $request = $this->listRequest();
        $forms = $this->service('form.factory');
        \assert($forms instanceof FormFactoryInterface);
        $filter = $forms->createNamed('filter', FilterType::class, null, ['attr' => ['data-turbo-frame' => '_top', 'class' => 'js-filter']]);
        $crawler = $this->crawler($this->renderer()->render(Page::create('Items')->turboFrame('items')->add(FormBlock::filter($filter)->id('f')), $request));

        $form = $crawler->filter('#f form');
        self::assertSame('_top', $form->attr('data-turbo-frame'));
        self::assertSame('js-filter', $form->attr('class'));
    }

    public function testPostFormInAFrameNavigatesTheWholePageButItsResetStaysInTheFrame(): void
    {
        $request = $this->pushRequest('/items/1/edit', [], ['_route' => 'app_item_edit', '_route_params' => ['id' => 1]]);
        $forms = $this->service('form.factory');
        \assert($forms instanceof FormFactoryInterface);
        $form = $forms->createNamedBuilder('item', FormType::class)->add('name', TextType::class)->getForm();
        $page = Page::create('Edit')->turboFrame('edit')->add(FormBlock::create($form)->id('edit-form')->reset(true)->cancel(Action::cancel('app_item_index')));
        $crawler = $this->crawler($this->renderer()->render($page, $request));

        $htmlForm = $crawler->filter('#edit-form form[name="item"]');
        self::assertNull($htmlForm->attr('data-turbo-frame'), 'a POST form leaves the frame (target="_top")');
        self::assertSame('/items/1/edit', $htmlForm->attr('action'));
        self::assertNull($htmlForm->filter('a[href="/items"]')->attr('data-turbo-frame'), 'cancel navigates the whole page');
        self::assertSame('edit', $htmlForm->filter('a[href="/items/1/edit"]')->attr('data-turbo-frame'), 'reset reloads the same URL in the frame');
    }

    public function testLazyTabFrameTargetsTop(): void
    {
        $request = $this->pushRequest('/items/1', [], ['_route' => 'app_item_show', '_route_params' => ['id' => 1]]);
        $page = Page::create('Item')->add(TabsBlock::create()->id('t')->tab(
            TabPanel::create('info', 'Info'),
            TabPanel::create('log', 'Log')->lazy('/items/1/log'),
        ));
        $crawler = $this->crawler($this->renderer()->render($page, $request));

        $frame = $crawler->filter('#t-panel-log > turbo-frame#log');
        self::assertCount(1, $frame);
        self::assertSame('lazy', $frame->attr('loading'));
        // Turbo copies only the children of the response frame: the target must be on this (host) frame.
        self::assertSame('_top', $frame->attr('target'));
        self::assertSame('_top', $frame->filter('a')->attr('data-turbo-frame'));
    }

    public function testLazyFrameContentKeepsListNavigationInTheLazyFrame(): void
    {
        // The page behind a lazy tab declares Page::turboFrame('log'): its frame response is copied into the lazy frame.
        $request = $this->pushRequest('/items/1/log', ['sort' => 'name'], [], ['HTTP_TURBO_FRAME' => 'log']);
        $page = $this->listPage($request, null)->turboFrame('log');
        $crawler = $this->crawler($this->renderer()->render($page, $request));

        $frame = $crawler->filter('turbo-frame#log');
        self::assertCount(1, $frame);
        self::assertSame('log', $frame->filter('#items-filter form')->attr('data-turbo-frame'));
        self::assertSame('log', $frame->filter('#list thead a')->attr('data-turbo-frame'));
        self::assertSame('log', $frame->filter('#list nav a')->first()->attr('data-turbo-frame'));
        self::assertCount(0, $frame->filter('#list tbody [data-turbo-frame]'));
    }
}

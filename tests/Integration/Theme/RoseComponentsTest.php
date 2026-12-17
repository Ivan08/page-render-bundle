<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Theme;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Icon;
use PageRender\Block\AlertBlock;
use PageRender\Block\BlockInterface;
use PageRender\Block\DetailsBlock;
use PageRender\Block\TableBlock;
use PageRender\Block\TabPanel;
use PageRender\Block\TabsBlock;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\KernelTestCase;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use PageRender\Value\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Markup of the components in the default theme, Rose UI (themes/rose/templates/components/_theme.html.twig,
 * themes/rose/templates/icons): the Rose UI classes, the structure Rose UI selectors rely on (direct children,
 * state through ARIA attributes) and the Rose UI icons.
 */
final class RoseComponentsTest extends KernelTestCase
{
    private const string ROSE_ICONS = __DIR__.'/../../../themes/rose/vendor/rose-ui/icons/svg';

    /** Bundle icons drawn with a Rose UI icon of another name (bin/build-rose-icons.mjs, ALIASES). */
    private const array ALIASES = [
        'close' => 'x',
        'dots' => 'ellipsis',
        'edit' => 'pencil',
        'sort' => 'arrow-up-down',
        'sort-asc' => 'arrow-up',
        'sort-desc' => 'arrow-down',
        'warning' => 'alert-triangle',
    ];

    protected function setUp(): void
    {
        self::assertSame(Theme::Rose, PinnedTheme::current($this), 'Rose UI is the default theme.');
        $this->bootKernel();
        $this->pushRequest('/items', [], ['_route' => 'app_item_index', '_route_params' => []]);
    }

    public function testPaginationLinksAreDirectChildrenWithStateInAriaAttributes(): void
    {
        $crawler = $this->crawler($this->twig()->render('@PageRender/components/pagination.html.twig', ['pagination' => new Pagination(1, 10, 100)]));

        self::assertSame('card-footer justify-between', $crawler->filter('div')->first()->attr('class'));
        $nav = $crawler->filter('nav');
        self::assertSame('pagination', $nav->attr('class'));
        self::assertCount(0, $nav->filter('ul, li'));

        $children = $nav->children();
        self::assertGreaterThan(4, $children->count());
        foreach ($children as $child) {
            \assert($child instanceof \DOMElement);
            self::assertContains($child->getAttribute('class'), ['page-link', 'page-gap'], 'every pager item is a direct child of .pagination');
        }

        $previous = $children->first();
        self::assertSame('span', $previous->nodeName());
        self::assertSame('true', $previous->attr('aria-disabled'));
        self::assertSame('chevron-left', $previous->filter('svg')->attr('data-icon'));
        self::assertNull($previous->filter('svg')->attr('class'), 'Rose UI sizes the svg of .page-link');
        self::assertSame('sr-only', $previous->children('span')->attr('class'), 'icon-only previous link, the text stays for screen readers');

        $current = $nav->filter('a[aria-current="page"]');
        self::assertSame('page-link', $current->attr('class'));
        self::assertSame('1', $current->text());
        self::assertSame('page-gap', $nav->filter('span[aria-hidden="true"]')->attr('class'));

        $next = $children->last();
        self::assertSame('next', $next->attr('rel'));
        self::assertSame('chevron-right', $next->filter('svg')->attr('data-icon'));
    }

    public function testAlertBlockChildrenAreDirectChildrenOfTheAlert(): void
    {
        $alert = $this->crawler($this->render(AlertBlock::warning('Check the data', 'Attention')->dismissible()))->filter('[role="alert"]');

        self::assertSame('alert tone-warning', $alert->attr('class'));
        self::assertSame(['svg', 'div', 'button'], $alert->children()->each(static fn (Crawler $child): string => $child->nodeName()));

        $icon = $alert->children()->eq(0);
        self::assertSame('warning', $icon->attr('data-icon'));
        self::assertNull($icon->attr('class'), 'Rose UI sizes and colours the svg of .alert');

        $content = $alert->children()->eq(1);
        self::assertSame('alert-content', $content->attr('class'));
        self::assertSame('alert-title', $content->filter('p')->eq(0)->attr('class'));
        self::assertSame('Attention', $content->filter('p')->eq(0)->text());
        self::assertSame('alert-text', $content->filter('p')->eq(1)->attr('class'));

        $close = $alert->children()->eq(2);
        self::assertSame('alert-close', $close->attr('class'));
        self::assertNotNull($close->attr('data-pr-dismiss'));
        self::assertNull($close->filter('svg')->attr('class'));

        $plain = $this->crawler($this->render(AlertBlock::info('Only a message')))->filter('[role="status"]');
        self::assertSame('alert tone-info', $plain->attr('class'));
        self::assertNull($plain->filter('.alert-content > p')->attr('class'), 'without a title the message keeps the text colour');
    }

    public function testFlashMessagesAreRoseAlerts(): void
    {
        $crawler = $this->crawler($this->twig()->render('@PageRender/components/flashes.html.twig', ['flashes' => ['success' => ['Saved'], 'error' => ['Failed']]]));

        $alerts = $crawler->filter('[data-pr-flashes] > [data-pr-dismissible]');
        self::assertSame(['alert tone-success', 'alert tone-danger'], $alerts->each(static fn (Crawler $alert): ?string => $alert->attr('class')));
        foreach ($alerts as $alert) {
            $children = new Crawler($alert)->children();
            self::assertSame(['svg', 'div', 'button'], $children->each(static fn (Crawler $child): string => $child->nodeName()));
            self::assertSame('alert-content', $children->eq(1)->attr('class'));
            self::assertSame('alert-close', $children->eq(2)->attr('class'));
        }
        self::assertSame('Saved', $alerts->first()->filter('.alert-content')->text());
    }

    public function testDropdownIsARoseDropdownWithTheMenuAsDirectChild(): void
    {
        $html = $this->renderString(
            "{{ include('@PageRender/components/action.html.twig', {action: page_render_action(action)}, with_context = false) }}",
            ['action' => Dropdown::more(Action::link('Export', url: '/export'), Action::delete('app_item_delete', ['id' => 1]))],
        );
        $dropdown = $this->crawler($html)->filter('[data-pr-dropdown]');

        self::assertSame('dropdown', $dropdown->attr('class'));
        self::assertNull($dropdown->attr('data-state'), 'page-render.js sets data-state="open|closed"');
        self::assertSame(['button', 'div'], $dropdown->children()->each(static fn (Crawler $child): string => $child->nodeName()));

        $toggle = $dropdown->children()->eq(0);
        self::assertNotNull($toggle->attr('data-pr-dropdown-toggle'));
        self::assertStringStartsWith('btn ', (string) $toggle->attr('class'));

        $menu = $dropdown->children()->eq(1);
        self::assertSame('dropdown-menu', $menu->attr('class'));
        self::assertSame('menu', $menu->attr('role'));
        self::assertNotNull($menu->attr('hidden'));
        self::assertSame('dropdown-item', $menu->filter('a[role="menuitem"]')->attr('class'));
        self::assertSame('dropdown-item dropdown-item-danger', $menu->filter('button[role="menuitem"]')->attr('class'));
        self::assertNull($menu->filter('button[role="menuitem"] svg')->attr('class'), 'Rose UI sizes the svg of .dropdown-item');
    }

    public function testSortHeaderHasOneIconRotatedThroughAriaSort(): void
    {
        $sort = new Sort(['name' => 'i.name', 'email' => 'i.email'], 'name', Sort::DESC);
        $block = TableBlock::create([new Item(1, 'One')])
            ->sort($sort)
            ->column('Name', 'name')->sortable()
            ->column('Email', 'email')->sortable()
            ->column('Id', 'id');
        $html = $this->render($block);
        $headers = $this->crawler($html)->filter('thead th');

        $sorted = $headers->eq(0);
        self::assertSame('descending', $sorted->attr('aria-sort'));
        $link = $sorted->filter('a');
        self::assertSame('th-sort rounded-sm', $link->attr('class'));
        self::assertCount(1, $link->filter('svg'));
        self::assertSame('sort-asc', $link->filter('svg')->attr('data-icon'), 'one up arrow: th[aria-sort="descending"] .th-sort > svg rotates it');
        self::assertStringContainsString('stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">'.$this->roseInner('arrow-up').'</svg>', $html);
        self::assertNull($link->filter('svg')->attr('class'));

        $ascending = TableBlock::create([])->sort(new Sort(['name' => 'i.name'], 'name'))->column('Name', 'name')->sortable();
        self::assertSame('sort-asc', $this->crawler($this->render($ascending))->filter('th[aria-sort="ascending"] a svg')->attr('data-icon'));

        $unsorted = $headers->eq(1);
        self::assertNull($unsorted->attr('aria-sort'));
        self::assertSame('sort', $unsorted->filter('a.th-sort svg')->attr('data-icon'));
        self::assertCount(0, $headers->eq(2)->filter('a, svg'));
    }

    public function testTableIsARoseTableInACard(): void
    {
        $block = TableBlock::create([new Item(1, 'One')])
            ->title('Items')
            ->column('Name', 'name')
            ->rowActions(Action::edit('app_item_edit', ['id' => Row::path('id')])->iconOnly(), Action::delete('app_item_delete', ['id' => Row::path('id')])->iconOnly());
        $crawler = $this->crawler($this->render($block));

        self::assertSame('card overflow-hidden', $crawler->filter('#'.$block->getId())->attr('class'));
        self::assertSame('card-header', $crawler->filter('#'.$block->getId().' > div')->first()->attr('class'));
        self::assertSame('card-title', $crawler->filter('h2')->attr('class'));
        self::assertCount(1, $crawler->filter('div.table-wrap > table'));
        self::assertSame('table', $crawler->filter('table')->attr('class'));
        self::assertSame('cell-actions', $crawler->filter('tbody td[data-pr-no-row-link]')->attr('class'));
        self::assertSame(
            ['btn btn-ghost btn-sm btn-icon tone-neutral', 'btn btn-ghost btn-sm btn-icon tone-danger'],
            $crawler->filter('tbody td[data-pr-no-row-link] a, tbody td[data-pr-no-row-link] button')->each(static fn (Crawler $action): ?string => $action->attr('class')),
        );

        $empty = $this->crawler($this->render(TableBlock::create([])->column('Name', 'name')->emptyMessage('Nothing here')))->filter('tbody td');
        self::assertSame('p-0 bg-transparent', $empty->attr('class'));
        self::assertSame('empty pr-table-empty', $empty->filter('div')->attr('class'));
        self::assertSame('Nothing here', $empty->filter('div.empty')->text());
    }

    public function testBreadcrumbSeparatorsAreDrawnByCss(): void
    {
        $html = $this->twig()->render('@PageRender/components/breadcrumbs.html.twig', ['breadcrumbs' => [
            ['label' => 'Home', 'url' => '/', 'current' => false],
            ['label' => 'Items', 'url' => '/items', 'current' => false],
            ['label' => 'Item', 'url' => null, 'current' => true],
        ]]);
        $list = $this->crawler($html)->filter('nav > ol');

        self::assertSame('breadcrumb', $list->attr('class'));
        self::assertCount(3, $list->children()->filter('li'));
        self::assertCount(0, $list->filter('svg'), '.breadcrumb > li + li::before draws the separator');
        self::assertNull($list->filter('li')->first()->attr('class'));
        self::assertSame('Item', $list->filter('[aria-current="page"]')->text());
    }

    public function testTabsAndDetailsUseRoseClasses(): void
    {
        $details = DetailsBlock::create(new Item(1, 'One', 'one@example.com'))->title('Item')->field('Name', 'name')->field('Email', 'email');
        $tabs = TabsBlock::create()->id('tabs')->tab(
            TabPanel::create('main', 'Main')->add($details),
            TabPanel::create('more', 'More')->count(3),
        );
        $crawler = $this->crawler($this->render($tabs));

        $group = $crawler->filter('[data-pr-tabs]');
        self::assertSame('tabs', $group->attr('class'));
        self::assertSame('tab-list', $group->filter('[role="tablist"]')->attr('class'));
        self::assertSame(['tab', 'tab'], $group->filter('[role="tab"]')->each(static fn (Crawler $tab): ?string => $tab->attr('class')));
        self::assertSame('badge', $group->filter('[role="tab"]')->eq(1)->filter('span')->last()->attr('class'));
        self::assertSame('tab-panel space-y-6', $group->filter('[role="tabpanel"]')->first()->attr('class'));

        $list = $crawler->filter('section.card dl');
        self::assertSame('desc-list', $list->attr('class'));
        self::assertCount(2, $list->children()->filter('div'), '.desc-list > div > dt + dd');
        self::assertSame(['dt', 'dd'], $list->children()->first()->children()->each(static fn (Crawler $child): string => $child->nodeName()));

        $columns = $this->crawler($this->render(DetailsBlock::create(new Item(1, 'One'))->columns(2)->field('Name', 'name')));
        self::assertSame('desc-list pr-desc-list-2', $columns->filter('dl')->attr('class'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bundleIcons(): iterable
    {
        foreach (Icon::cases() as $icon) {
            yield $icon->value => [$icon->value, self::ALIASES[$icon->value] ?? $icon->value];
        }
        yield 'Rose UI name' => ['pencil', 'pencil'];
        yield 'Rose UI brand mark' => ['rose', 'rose'];
    }

    #[DataProvider('bundleIcons')]
    public function testIconsAreTheRoseIconsWithTheDataIconOfTheirName(string $name, string $rose): void
    {
        $html = trim($this->renderString("{% import '@PageRender/components/icons.html.twig' as icons %}{{ icons.icon(name, '') }}", ['name' => $name]));
        $svg = $this->crawler('<!DOCTYPE html><html><body>'.$html.'</body></html>')->filter('body > svg');

        self::assertCount(1, $svg);
        self::assertStringStartsWith('<svg data-icon="'.$name.'" aria-hidden="true" focusable="false" ', $html, 'the attributes of the icon macro come first');
        self::assertSame('0 0 24 24', $svg->attr('viewBox'));
        self::assertSame('1.75', $svg->attr('stroke-width'), 'Rose UI stroke');
        self::assertSame('round', $svg->attr('stroke-linecap'));
        self::assertSame($this->roseInner($rose), self::inner($html), 'the shapes of themes/rose/vendor/rose-ui/icons/svg/'.$rose.'.svg');
    }

    public function testEveryRoseIconAndEveryBundleIconHasARoseTemplate(): void
    {
        $templates = array_map(static fn (string $file): string => basename($file, '.svg.twig'), glob(Theme::Rose->templateDirs()[0].'/icons/*.svg.twig') ?: []);
        $rose = array_map(static fn (string $file): string => basename($file, '.svg'), glob(self::ROSE_ICONS.'/*.svg') ?: []);
        $bundle = array_map(static fn (Icon $icon): string => $icon->value, Icon::cases());
        $expected = array_values(array_unique([...$rose, ...$bundle]));
        sort($expected);
        sort($templates);

        self::assertCount(133, $rose);
        self::assertSame($expected, $templates, 'run npm run build:css (bin/build-rose-icons.mjs) after updating Rose UI');
    }

    private function render(BlockInterface $block): string
    {
        return $this->twig()->render($block->getTemplate(), ['block' => $block, 'page' => null, 'page_render' => null]);
    }

    private function roseInner(string $name): string
    {
        return self::inner((string) file_get_contents(self::ROSE_ICONS.'/'.$name.'.svg'));
    }

    private static function inner(string $svg): string
    {
        self::assertSame(1, preg_match('~^\s*<svg\b[^>]*>(.*)</svg>\s*$~s', $svg, $match), $svg);

        return $match[1];
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Table;

use PageRender\Block\TableBlock;
use PageRender\Pagination\Pagination;
use PageRender\Pagination\QueryUrlGenerator;
use PageRender\Table\Sort;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

final class PaginationRenderingTest extends KernelTestCase
{
    public function testPagerMarkupAndUrlsPreserveFilters(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items', ['filter' => ['status' => ['draft', 'archived'], 'q' => '"><svg onload=alert(1)>'], 'page' => '5'], ['_route' => 'app_item_index', '_route_params' => []]);

        $crawler = $this->crawler($this->renderPagination(new Pagination(5, 10, 195)));

        $nav = $crawler->filter('nav');
        self::assertCount(1, $nav);
        self::assertSame('Постраничная навигация', $nav->attr('aria-label'));
        self::assertSame('Показано 41–50 из 195', $crawler->filter('p')->text());
        self::assertCount(0, $crawler->filter('svg[onload]'));

        $current = $nav->filter('a[aria-current="page"]');
        self::assertCount(1, $current);
        self::assertSame('5', $current->text());
        self::assertSame('Страница 5', $current->attr('aria-label'));

        // 1, 2..7 (one-page gap shows page 2), ellipsis, 20
        self::assertSame(['1', '2', '3', '4', '5', '6', '7', '20'], $nav->filter('a:not([rel])')->each(static fn (Crawler $a): string => $a->text()));
        self::assertCount(1, $nav->filter('span[aria-hidden="true"]'));

        $filter = ['status' => ['draft', 'archived'], 'q' => '"><svg onload=alert(1)>'];
        $previous = $nav->filter('a[rel="prev"]');
        self::assertSame('Назад', $previous->filter('span')->text());
        self::assertSame('/items', parse_url((string) $previous->attr('href'), \PHP_URL_PATH));
        self::assertSame(['filter' => $filter, 'page' => '4'], self::query((string) $previous->attr('href')));
        self::assertSame(['filter' => $filter, 'page' => '6'], self::query((string) $nav->filter('a[rel="next"]')->attr('href')));
        self::assertSame('Вперёд', $nav->filter('a[rel="next"] span')->text());
        // Page 1 has no page parameter.
        self::assertSame(['filter' => $filter], self::query((string) $nav->filter('a[aria-label="Страница 1"]')->attr('href')));
        self::assertSame(['filter' => $filter, 'page' => '20'], self::query((string) $nav->filter('a[aria-label="Страница 20"]')->attr('href')));
    }

    public function testDisabledPreviousOnFirstPageAndNextOnLastPage(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items', [], ['_route' => 'app_item_index', '_route_params' => []]);

        $first = $this->crawler($this->renderPagination(new Pagination(1, 10, 30)))->filter('nav');
        self::assertCount(0, $first->filter('a[rel="prev"]'));
        $disabled = $first->filter('span[aria-disabled="true"]');
        self::assertCount(1, $disabled);
        self::assertSame('Назад', $disabled->text());
        self::assertSame('/items?page=2', $first->filter('a[rel="next"]')->attr('href'));

        $last = $this->crawler($this->renderPagination(new Pagination(3, 10, 30)))->filter('nav');
        self::assertCount(0, $last->filter('a[rel="next"]'));
        self::assertSame('Вперёд', $last->filter('span[aria-disabled="true"]')->text());
        self::assertSame('/items?page=2', $last->filter('a[rel="prev"]')->attr('href'));
    }

    public function testSinglePageShowsSummaryWithoutLinks(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items');

        $crawler = $this->crawler($this->renderPagination(new Pagination(1, 10, 7)));

        self::assertSame('Показано 1–7 из 7', $crawler->filter('p')->text());
        self::assertCount(0, $crawler->filter('nav'));
        self::assertCount(0, $crawler->filter('a'));
    }

    public function testEmptyAndUnknownTotal(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items');

        $empty = $this->crawler($this->renderPagination(new Pagination(1, 10, 0)));
        self::assertSame('Нет записей', $empty->filter('p')->text());
        self::assertCount(0, $empty->filter('nav'));

        self::assertSame('', trim($this->renderPagination(new Pagination(3, 10))));
    }

    public function testWindowComesFromConfiguration(): void
    {
        $this->bootKernel(['pagination' => ['window' => 1]]);
        $this->pushRequest('/items');

        $nav = $this->crawler($this->renderPagination(new Pagination(10, 10, 200)))->filter('nav');

        self::assertSame(['1', '10', '20'], $nav->filter('a:not([rel])')->each(static fn (Crawler $a): string => $a->text()));
        self::assertCount(2, $nav->filter('span[aria-hidden="true"]'));
    }

    public function testWindowCanBePassedToTheComponent(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items');

        $html = $this->twig()->render('@PageRender/components/pagination.html.twig', ['pagination' => new Pagination(10, 10, 200), 'window' => 3]);
        $nav = $this->crawler($html)->filter('nav');

        self::assertSame(['1', '9', '10', '11', '20'], $nav->filter('a:not([rel])')->each(static fn (Crawler $a): string => $a->text()));
    }

    public function testRouteParametersWinOverQueryParameters(): void
    {
        $this->bootKernel();
        $this->pushRequest('/table/posts/5/comments', ['postId' => '7', 'page' => '2'], ['_route' => 'test_table_post_comments', '_route_params' => ['postId' => '5']]);

        $nav = $this->crawler($this->renderPagination(new Pagination(2, 10, 50)))->filter('nav');

        self::assertSame('/table/posts/5/comments?page=3', $nav->filter('a[rel="next"]')->attr('href'));
        self::assertSame('/table/posts/5/comments', $nav->filter('a[rel="prev"]')->attr('href'));
    }

    public function testPageInRoutePath(): void
    {
        $this->bootKernel();
        $this->pushRequest('/table/archive/2', [], ['_route' => 'test_table_archive', '_route_params' => ['page' => '2']]);

        $nav = $this->crawler($this->renderPagination(new Pagination(2, 10, 50)))->filter('nav');

        self::assertSame('/table/archive/3', $nav->filter('a[rel="next"]')->attr('href'));
        self::assertSame('/table/archive', $nav->filter('a[rel="prev"]')->attr('href'));
    }

    public function testRequestWithoutRouteUsesCurrentPath(): void
    {
        $this->bootKernel();
        $this->pushRequest('/not/routed', ['q' => 'x']);

        $nav = $this->crawler($this->renderPagination(new Pagination(1, 10, 50)))->filter('nav');

        self::assertSame('/not/routed?q=x&page=2', $nav->filter('a[rel="next"]')->attr('href'));
    }

    public function testWithoutRequestUsesQueryStringOnly(): void
    {
        $this->bootKernel();

        self::assertSame('?page=2', $this->renderString('{{ page_render_pagination_url(p, 2) }}', ['p' => new Pagination(1, 10, 50)]));
        self::assertSame('?sort=name&amp;direction=asc', $this->renderString('{{ page_render_sort_url(null, "name") }}'));
    }

    public function testTwoTablesOnOnePageUseTheirOwnParameters(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items', ['users_page' => '2', 'orders_page' => '3', 'orders_sort' => 'total'], ['_route' => 'app_item_index', '_route_params' => []]);

        $users = TableBlock::create([new Item(1, 'A')])->id('users')->column('Name', 'name')->pagination(new Pagination(2, 10, 40, 'users_page'));
        $orders = TableBlock::create([new Item(2, 'B')])->id('orders')
            ->sort(new Sort(['total' => 'o.total'], 'total', Sort::ASC, 'orders_sort', 'orders_dir'))
            ->pagination(new Pagination(3, 10, 40, 'orders_page'))
            ->column('Total', 'id')->sortable('total');
        $html = $this->renderBlock($users).$this->renderBlock($orders);
        $crawler = $this->crawler($html);

        self::assertSame(
            ['users_page' => '3', 'orders_page' => '3', 'orders_sort' => 'total'],
            self::query((string) $crawler->filter('#users nav a[rel="next"]')->attr('href')),
        );
        self::assertSame(
            ['users_page' => '2', 'orders_page' => '4', 'orders_sort' => 'total'],
            self::query((string) $crawler->filter('#orders nav a[rel="next"]')->attr('href')),
        );
        // The sort link of the orders table resets only the orders page.
        self::assertSame(
            ['users_page' => '2', 'orders_sort' => 'total', 'orders_dir' => 'desc'],
            self::query((string) $crawler->filter('#orders thead a')->attr('href')),
        );
    }

    public function testTablePagerIsInsideTheTableCard(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items', [], ['_route' => 'app_item_index', '_route_params' => []]);

        $block = TableBlock::create([new Item(1, 'A')])->id('t')->column('Name', 'name')->pagination(new Pagination(1, 1, 3));
        $crawler = $this->crawler($this->renderBlock($block));

        self::assertCount(1, $crawler->filter('#t > div > nav'));
        self::assertSame('Показано 1–1 из 3', $crawler->filter('#t > div > p')->text());
    }

    public function testTableWithoutTotalOrWithEmptyResultHasNoPager(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items');

        $unknown = $this->crawler($this->renderBlock(TableBlock::create([new Item(1, 'A')])->column('Name', 'name')->pagination(new Pagination(1, 10))));
        self::assertCount(0, $unknown->filter('nav'));

        $empty = $this->crawler($this->renderBlock(TableBlock::create([])->column('Name', 'name')->pagination(new Pagination(1, 10, 0))));
        self::assertCount(0, $empty->filter('nav'));
        self::assertSame('Нет данных', $empty->filter('tbody td')->text());
        self::assertStringNotContainsString('Нет записей', $empty->html());
    }

    public function testQueryUrlGeneratorServiceIsAvailable(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items', ['q' => 'a'], ['_route' => 'app_item_index', '_route_params' => []]);

        self::assertSame('/items?q=a&tab=2', $this->service(QueryUrlGenerator::class)->generate(['tab' => 2]));
    }

    public function testComponentsInACustomTemplate(): void
    {
        $this->bootKernel();
        $this->pushRequest('/table/items', ['page' => '2', 'sort' => 'name', 'direction' => 'desc'], ['_route' => 'test_table_items', '_route_params' => []]);
        $sort = new Sort(['name' => 'i.name'], 'name', Sort::DESC);

        $html = $this->twig()->render('table/custom_list.html.twig', [
            'rows' => [new Item(1, '<b>One</b>'), new Item(2, 'Two')],
            'label' => '"><svg onload=alert(1)>',
            'sort' => $sort,
            'pagination' => new Pagination(2, 2, 10),
        ]);
        $crawler = $this->crawler($html);

        self::assertCount(0, $crawler->filter('svg[onload]'));
        self::assertSame(['<b>One</b>', 'Two'], $crawler->filter('#custom > ul > li')->each(static fn (Crawler $li): string => $li->text()));
        $sortLink = $crawler->filter('.list-header a');
        self::assertSame('"><svg onload=alert(1)>', $sortLink->filter('span')->text());
        self::assertSame('/table/items?sort=name&direction=asc', $sortLink->attr('href'));
        self::assertSame('custom-pager', $crawler->filter('#custom > div')->last()->attr('class'));
        self::assertSame('/table/items?page=3&sort=name&direction=desc', $crawler->filter('a[rel="next"]')->attr('href'));
        self::assertSame(['1', '2', '3', '4', '5'], $crawler->filter('nav a:not([rel])')->each(static fn (Crawler $a): string => $a->text()));
    }

    public function testFullRequestCycle(): void
    {
        $kernel = $this->bootKernel();
        $response = $kernel->handle(Request::create('/table/catalog/books', 'GET', ['page' => '9', 'category' => 'evil', 'filter' => ['q' => 'x'], 'sort' => 'name', 'direction' => 'desc']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $crawler = $this->crawler((string) $response->getContent());

        // Page 9 of 4 is clamped to the last page; the route parameter wins over ?category=evil.
        self::assertSame('Показано 31–35 из 35', $crawler->filter('#catalog > div > p')->text());
        self::assertSame('Всего: 35', $crawler->filter('[data-pr-table-total]')->text());
        self::assertSame(['books 05', 'books 04', 'books 03', 'books 02', 'books 01'], $crawler->filter('tbody tr')->each(static fn (Crawler $tr): string => $tr->filter('td')->eq(1)->text()));
        self::assertSame('/table/catalog/books?page=3&filter%5Bq%5D=x&sort=name&direction=desc', $crawler->filter('a[rel="prev"]')->attr('href'));
        self::assertCount(0, $crawler->filter('a[rel="next"]'));
        self::assertSame('descending', $crawler->filter('thead th')->eq(1)->attr('aria-sort'));
        self::assertSame('/table/catalog/books?filter%5Bq%5D=x&sort=name&direction=asc', $crawler->filter('thead th')->eq(1)->filter('a')->attr('href'));
        self::assertSame('/items/5', $crawler->filter('tbody tr')->first()->attr('data-pr-href'));
    }

    private function renderPagination(Pagination $pagination): string
    {
        return $this->twig()->render('@PageRender/components/pagination.html.twig', ['pagination' => $pagination]);
    }

    private function renderBlock(TableBlock $block): string
    {
        return $this->twig()->render($block->getTemplate(), ['block' => $block, 'page' => null, 'page_render' => null]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function query(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return $query;
    }
}

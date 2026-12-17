<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Table;

use PageRender\Action\Action;
use PageRender\Action\ActionResolver;
use PageRender\Action\Dropdown;
use PageRender\Block\TableBlock;
use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use PageRender\Pagination\Pagination;
use PageRender\Security\AccessChecker;
use PageRender\Table\Align;
use PageRender\Table\Column;
use PageRender\Table\Sort;
use PageRender\Table\Twig\TableRuntime;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\KernelTestCase;
use PageRender\Tests\PinnedTheme;
use PageRender\Tests\Unit\Table\Stub\StubAuthorizationChecker;
use PageRender\Theme\Theme;
use PageRender\Value\Html;
use PageRender\Value\Row;
use PageRender\Value\ValueRenderer;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

final class TableRenderingTest extends KernelTestCase
{
    private const array XSS = [
        '<script>alert(1)</script>',
        '"><svg onload=alert(1)>',
        'javascript:alert(1)',
        '<!--<script>',
    ];

    protected function setUp(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items', [], ['_route' => 'app_item_index', '_route_params' => []]);
    }

    public function testCellsTitleAndDescriptionAreEscaped(): void
    {
        $rows = [];
        foreach (self::XSS as $i => $payload) {
            $rows[] = new Item($i + 1, $payload, $payload);
        }
        $block = TableBlock::create($rows)
            ->title(self::XSS[0])
            ->description(self::XSS[1])
            ->column(self::XSS[1], 'name')
            ->column('Email', 'email');

        $html = $this->render($block);
        $crawler = $this->crawler($html);

        self::assertCount(0, $crawler->filter('script'));
        self::assertCount(0, $crawler->filter('svg[onload]'));
        self::assertCount(0, $crawler->filter('a[href^="javascript"]'));
        self::assertStringNotContainsString('<!--<script>', $html);
        self::assertSame(self::XSS[0], $crawler->filter('h2')->text());
        self::assertSame(self::XSS[1], $crawler->filter('thead th')->first()->text());
        self::assertSame(self::XSS, $crawler->filter('tbody tr')->each(static fn (Crawler $tr): string => $tr->filter('td')->first()->text()));
        self::assertSame(self::XSS, $crawler->filter('tbody tr')->each(static fn (Crawler $tr): string => $tr->filter('td')->eq(1)->text()));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testHeaderAndCellsAreAlignedWithDuplicatePaths(): void
    {
        $date = new \DateTimeImmutable('2024-05-06 07:08:00', new \DateTimeZone('UTC'));
        $block = TableBlock::create([new Item(1, 'First', createdAt: $date), new Item(2, 'Second', createdAt: $date)])
            ->column('Date', 'createdAt', self::formatWith(static fn (mixed $v): string => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : '-'))
            ->column('Time', 'createdAt', self::formatWith(static fn (mixed $v): string => $v instanceof \DateTimeInterface ? $v->format('H:i') : '-'))
            ->column('Name', 'name')
            ->column('Name', 'name')->align(Align::Right)->nowrap()->columnClass('w-40')
            ->rowActions(Action::edit('app_item_edit', ['id' => Row::path('id')]));

        $crawler = $this->crawler($this->render($block));

        $headers = $crawler->filter('thead th');
        self::assertCount(5, $headers);
        self::assertSame(['Date', 'Time', 'Name', 'Name'], \array_slice($headers->each(static fn (Crawler $th): string => $th->text()), 0, 4));
        foreach ($crawler->filter('tbody tr') as $tr) {
            self::assertCount(5, new Crawler($tr)->filter('td'));
        }
        self::assertSame(['2024-05-06', '07:08', 'First', 'First'], \array_slice($crawler->filter('tbody tr')->first()->filter('td')->each(static fn (Crawler $td): string => $td->text()), 0, 4));
        self::assertSame(['col', 'col', 'col', 'col', 'col'], $headers->each(static fn (Crawler $th): ?string => $th->attr('scope')));

        $lastHeader = $headers->eq(3);
        self::assertStringContainsString('text-right', (string) $lastHeader->attr('class'));
        self::assertStringContainsString('whitespace-nowrap', (string) $lastHeader->attr('class'));
        self::assertStringContainsString('w-40', (string) $lastHeader->attr('class'));
        self::assertStringContainsString('w-40', (string) $crawler->filter('tbody tr')->first()->filter('td')->eq(3)->attr('class'));
    }

    public function testSortableHeadersLinkToToggledSortAndResetThePage(): void
    {
        $this->pushRequest('/items', ['q' => 'lamp', 'filter' => ['status' => 'draft'], 'sort' => 'name', 'direction' => 'asc', 'page' => '3'], ['_route' => 'app_item_index', '_route_params' => []]);
        $sort = new Sort(['name' => 'i.name', 'created' => 'i.createdAt'], 'name');
        $block = TableBlock::create([new Item(1, 'A')])
            ->sort($sort)
            ->pagination(new Pagination(3, 10, 100))
            ->column('Name', 'name')->sortable()
            ->column('Created', 'createdAt')->sortable('created')
            ->column('Email', 'email');

        $crawler = $this->crawler($this->render($block));
        $headers = $crawler->filter('thead th');

        self::assertSame('ascending', $headers->eq(0)->attr('aria-sort'));
        self::assertNull($headers->eq(1)->attr('aria-sort'));
        self::assertNull($headers->eq(2)->attr('aria-sort'));
        self::assertCount(0, $headers->eq(2)->filter('a'));

        $nameLink = $headers->eq(0)->filter('a');
        self::assertSame('Name', trim($nameLink->text()));
        self::assertSame('Сортировать по «Name»', $nameLink->attr('title'));
        self::assertCount(1, $nameLink->filter('svg[aria-hidden="true"]'));
        self::assertSame(['q' => 'lamp', 'filter' => ['status' => 'draft'], 'sort' => 'name', 'direction' => 'desc'], self::query((string) $nameLink->attr('href')));
        self::assertSame('/items', parse_url((string) $nameLink->attr('href'), \PHP_URL_PATH));

        $createdLink = $headers->eq(1)->filter('a');
        self::assertSame(['q' => 'lamp', 'filter' => ['status' => 'draft'], 'sort' => 'created', 'direction' => 'asc'], self::query((string) $createdLink->attr('href')));
    }

    public function testDescendingSortSetsAriaSort(): void
    {
        $block = TableBlock::create([])
            ->sort(new Sort(['name' => 'i.name'], 'name', Sort::DESC))
            ->column('Name', 'name')->sortable();

        $th = $this->crawler($this->render($block))->filter('thead th');

        self::assertSame('descending', $th->attr('aria-sort'));
        self::assertSame(['sort' => 'name', 'direction' => 'asc'], self::query((string) $th->filter('a')->attr('href')));
    }

    public function testSortableColumnWithoutSortUsesDefaultParameters(): void
    {
        $block = TableBlock::create([])->column('Name', 'name')->sortable();

        $th = $this->crawler($this->render($block))->filter('thead th');

        self::assertNull($th->attr('aria-sort'));
        self::assertSame(['sort' => 'name', 'direction' => 'asc'], self::query((string) $th->filter('a')->attr('href')));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testRowActionsRenderStandaloneFormsWithOneCsrfToken(): void
    {
        $block = TableBlock::create([new Item(1, 'One'), new Item(2, 'Two'), new Item(3, 'Three')])
            ->column('Name', 'name')
            ->rowActions(
                Action::edit('app_item_edit', ['id' => Row::path('id')]),
                Action::delete('app_item_delete', ['id' => Row::path('id')]),
            );

        $crawler = $this->crawler($this->render($block));

        $actionsHeader = $crawler->filter('thead th')->last();
        self::assertSame('Действия', $actionsHeader->text());
        self::assertCount(1, $actionsHeader->filter('.sr-only'));

        $tokens = [];
        foreach ([1, 2, 3] as $index => $id) {
            $row = $crawler->filter('tbody tr')->eq($index);
            $cell = $row->filter('td')->last();
            self::assertNotNull($cell->attr('data-pr-no-row-link'));

            $edit = $cell->filter('a');
            self::assertCount(1, $edit);
            self::assertSame(\sprintf('/items/%d/edit', $id), $edit->attr('href'));
            self::assertSame('Изменить', $edit->filter('.sr-only')->text());
            self::assertCount(1, $edit->filter('svg'));

            $form = $cell->filter('form');
            self::assertCount(1, $form);
            self::assertSame(\sprintf('/items/%d/delete', $id), $form->attr('action'));
            self::assertSame('post', $form->attr('method'));
            self::assertNotNull($form->attr('data-pr-confirm'));
            self::assertSame('Удалить', $form->filter('button[type=submit] .sr-only')->text());
            $tokens[] = (string) $form->filter('input[name=_token]')->attr('value');
        }

        // Token values are randomized per call (BREACH mitigation): all of them belong to the one bundle token id.
        /** @var CsrfTokenManagerInterface $tokenManager */
        $tokenManager = $this->service('security.csrf.token_manager');
        foreach ($tokens as $token) {
            self::assertNotSame('', $token);
            self::assertTrue($tokenManager->isTokenValid(new CsrfToken('page_render_action', $token)));
        }
        self::assertCount(0, $crawler->filter('form form'));
    }

    public function testRowActionsHiddenForSomeRowsKeepTheColumn(): void
    {
        $block = TableBlock::create([new Item(1, 'Active'), new Item(2, 'Hidden', active: false)])
            ->column('Name', 'name')
            ->rowActions(
                Action::edit('app_item_edit', ['id' => Row::path('id')])->visibleIf(static fn (mixed $item): bool => Item::of($item)->active),
                Dropdown::create('More')->add(Action::show('app_item_show', ['id' => Row::path('id')])),
            );

        $crawler = $this->crawler($this->render($block));

        self::assertCount(2, $crawler->filter('thead th'));
        self::assertCount(2, $crawler->filter('tbody tr')->eq(0)->filter('td'));
        self::assertCount(2, $crawler->filter('tbody tr')->eq(1)->filter('td'));
        self::assertCount(1, $crawler->filter('tbody tr')->eq(0)->filter('a[href="/items/1/edit"]'));
        self::assertCount(0, $crawler->filter('tbody tr')->eq(1)->filter('a[href="/items/2/edit"]'));
        self::assertCount(2, $crawler->filter('[data-pr-dropdown]'));
        self::assertCount(1, $crawler->filter('tbody tr')->eq(1)->filter('[data-pr-dropdown-menu] a[href="/items/2"]'));
    }

    public function testWithoutRowActionsThereIsNoActionsColumn(): void
    {
        $crawler = $this->crawler($this->render(TableBlock::create([new Item(1, 'A')])->column('Name', 'name')));

        self::assertCount(1, $crawler->filter('thead th'));
        self::assertCount(1, $crawler->filter('tbody td'));
    }

    public function testRowLinkMakesRowsClickableAndAddsAnAccessibleLink(): void
    {
        $block = TableBlock::create([new Item(1, 'One'), new Item(2, '<b>Two</b>', active: false)])
            ->id('items')
            ->column('Name', 'name')
            ->column('Email', 'email')
            ->rowLink(Action::show('app_item_show', ['id' => Row::path('id')]));

        $crawler = $this->crawler($this->render($block));
        $rows = $crawler->filter('tbody tr');

        self::assertSame('/items/1', $rows->eq(0)->attr('data-pr-href'));
        self::assertSame('/items/2', $rows->eq(1)->attr('data-pr-href'));

        $firstCell = $rows->eq(1)->filter('td')->first();
        $link = $firstCell->filter('a');
        self::assertCount(1, $link);
        self::assertSame('/items/2', $link->attr('href'));
        self::assertSame('Просмотр', $link->text());
        self::assertSame('items-row-2-link items-row-2-cell', $link->attr('aria-labelledby'));
        self::assertSame('<b>Two</b>', $firstCell->filter('#items-row-2-cell')->text());
        self::assertCount(0, $rows->eq(1)->filter('td')->eq(1)->filter('a'));

        $ids = $crawler->filter('[id]')->each(static fn (Crawler $node): string => (string) $node->attr('id'));
        self::assertSame($ids, array_values(array_unique($ids)), 'DOM ids are unique.');
    }

    public function testRowLinkHiddenForARowLeavesItNotClickable(): void
    {
        $block = TableBlock::create([new Item(1, 'One'), new Item(2, 'Two', active: false)])
            ->column('Name', 'name')
            ->rowLink(Action::show('app_item_show', ['id' => Row::path('id')])->visibleIf(static fn (mixed $item): bool => Item::of($item)->active));

        $rows = $this->crawler($this->render($block))->filter('tbody tr');

        self::assertSame('/items/1', $rows->eq(0)->attr('data-pr-href'));
        self::assertNull($rows->eq(1)->attr('data-pr-href'));
        self::assertCount(0, $rows->eq(1)->filter('a'));
    }

    public function testEmptyStateSpansAllColumns(): void
    {
        $block = TableBlock::create([])
            ->column('Name', 'name')
            ->column('Email', 'email')
            ->rowActions(Action::edit('app_item_edit', ['id' => Row::path('id')]));

        $crawler = $this->crawler($this->render($block));
        $cell = $crawler->filter('tbody td');

        self::assertCount(1, $cell);
        self::assertSame('3', $cell->attr('colspan'));
        self::assertSame('Нет данных', $cell->text());
    }

    public function testCustomEmptyMessage(): void
    {
        $plain = $this->crawler($this->render(TableBlock::create([])->column('Name', 'name')->emptyMessage(self::XSS[0])));
        self::assertSame(self::XSS[0], $plain->filter('tbody td')->text());
        self::assertSame('1', $plain->filter('tbody td')->attr('colspan'));

        $translated = $this->crawler($this->render(TableBlock::create([])->column('Name', 'name')->emptyMessage(new TranslatableMessage('details.empty', [], 'PageRenderBundle'))));
        self::assertSame('Нет данных', $translated->filter('tbody td')->text());
    }

    public function testEmptyGeneratorShowsEmptyState(): void
    {
        $rows = (static function (): \Generator {
            yield from [];
        })();

        $crawler = $this->crawler($this->render(TableBlock::create($rows)->column('Name', 'name')));

        self::assertSame('Нет данных', $crawler->filter('tbody td')->text());
    }

    public function testGeneratorAndArrayRows(): void
    {
        $rows = (static function (): \Generator {
            yield ['name' => 'Array row', 'status' => Status::Published];
            yield ['name' => 'Second', 'status' => null];
        })();

        $crawler = $this->crawler($this->render(TableBlock::create($rows)->column('Name', 'name')->column('Status', 'status')->showTotal()));

        self::assertSame(['Array row', 'Second'], $crawler->filter('tbody tr')->each(static fn (Crawler $tr): string => $tr->filter('td')->first()->text()));
        self::assertSame(['published', '—'], $crawler->filter('tbody tr')->each(static fn (Crawler $tr): string => $tr->filter('td')->eq(1)->text()));
        // The total of a generator is unknown.
        self::assertCount(0, $crawler->filter('[data-pr-table-total]'));
    }

    public function testGrantedIfHidesTheWholeColumn(): void
    {
        $this->replaceTableRuntime(new StubAuthorizationChecker(['ROLE_HR' => false, 'ROLE_ADMIN' => true]));
        $block = TableBlock::create([new Item(1, 'One', 'one@example.com'), new Item(2, 'Two', 'two@example.com')])
            ->column('Name', 'name')
            ->column('Secret', 'secretLength')->grantedIf('ROLE_HR')
            ->column('Email', 'email')->grantedIf('ROLE_ADMIN')
            ->rowActions(Action::edit('app_item_edit', ['id' => Row::path('id')]));

        $crawler = $this->crawler($this->render($block));

        self::assertSame(['Name', 'Email', 'Действия'], $crawler->filter('thead th')->each(static fn (Crawler $th): string => $th->text()));
        foreach ($crawler->filter('tbody tr') as $tr) {
            self::assertCount(3, new Crawler($tr)->filter('td'));
        }
        self::assertSame(['One', 'one@example.com'], \array_slice($crawler->filter('tbody tr')->first()->filter('td')->each(static fn (Crawler $td): string => $td->text()), 0, 2));
        self::assertStringNotContainsString('Secret', $crawler->html());
    }

    public function testHeaderWithTitleTotalAndActions(): void
    {
        $block = TableBlock::create([new Item(1, 'A'), new Item(2, 'B')])
            ->id('items')
            ->title(new TranslatableMessage('table.actions', [], 'PageRenderBundle'))
            ->description('Description')
            ->showTotal()
            ->actions(Action::create('app_item_new'))
            ->column('Name', 'name');

        $crawler = $this->crawler($this->render($block));

        self::assertSame('items', $crawler->filter('div')->first()->attr('id'));
        self::assertSame('Действия', $crawler->filter('h2#items-title')->text());
        self::assertSame('items-title', $crawler->filter('table')->attr('aria-labelledby'));
        self::assertSame('Description', $crawler->filter('h2 + p')->text());
        self::assertSame('Всего: 2', $crawler->filter('[data-pr-table-total]')->text());
        self::assertSame('/items/new', $crawler->filter('a[href="/items/new"]')->attr('href'));
    }

    public function testNoHeaderWithoutTitleAndActions(): void
    {
        $crawler = $this->crawler($this->render(TableBlock::create([])->column('Name', 'name')));

        self::assertCount(0, $crawler->filter('h2'));
        self::assertNull($crawler->filter('table')->attr('aria-labelledby'));
        self::assertCount(0, $crawler->filter('nav'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testCardCanBeDisabledAndCssClassIsAdded(): void
    {
        $card = $this->crawler($this->render(TableBlock::create([])->cssClass('mt-6')->column('Name', 'name')))->filter('div')->first();
        self::assertStringContainsString('rounded-2xl', (string) $card->attr('class'));
        self::assertStringContainsString('mt-6', (string) $card->attr('class'));

        $plain = $this->crawler($this->render(TableBlock::create([])->card(false)->column('Name', 'name')))->filter('div')->first();
        self::assertStringNotContainsString('rounded-2xl', (string) $plain->attr('class'));
    }

    public function testColumnWithoutPathRendersFormatterMarkup(): void
    {
        $formatter = new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                \assert($context->row instanceof Item);

                return Html::tag('span', ['class' => 'badge', 'title' => $context->row->name], $context->row->name.' #'.$context->row->id);
            }
        };
        $block = TableBlock::create([new Item(4, self::XSS[1])])
            ->column('Summary', null, $formatter)
            ->column('Empty');

        $crawler = $this->crawler($this->render($block));

        $badge = $crawler->filter('tbody td span.badge');
        self::assertSame(self::XSS[1].' #4', $badge->text());
        self::assertSame(self::XSS[1], $badge->attr('title'));
        self::assertSame('', $crawler->filter('tbody td')->eq(1)->text());
    }

    public function testTwigCellFunction(): void
    {
        $html = $this->renderString('{{ page_render_cell(column, row) }}', ['column' => Column::create('Name', 'name'), 'row' => new Item(1, self::XSS[0])]);

        self::assertSame(htmlspecialchars(self::XSS[0]), $html);
    }

    public function testTableColumnsFunction(): void
    {
        $html = $this->renderString(
            '{% for column in page_render_table_columns(block) %}[{{ page_render_text(column.label) }}]{% endfor %}',
            ['block' => TableBlock::create([])->column('A', 'a')->column('B', 'b')->column('A', 'a')],
        );

        self::assertSame('[A][B][A]', $html);
    }

    private function render(TableBlock $block): string
    {
        return $this->twig()->render($block->getTemplate(), ['block' => $block, 'page' => null, 'page_render' => null]);
    }

    /**
     * Replaces the table runtime of the booked Twig environment with one using a stub authorization checker
     * (the test kernel has no security bundle).
     */
    private function replaceTableRuntime(StubAuthorizationChecker $checker): void
    {
        $twig = $this->twig();
        $runtime = new TableRuntime($this->service(ValueRenderer::class), $this->service(ActionResolver::class), new AccessChecker($checker));
        $property = new \ReflectionProperty(Environment::class, 'runtimes');
        /** @var array<class-string, object> $runtimes */
        $runtimes = $property->getValue($twig);
        $runtimes[TableRuntime::class] = $runtime;
        $property->setValue($twig, $runtimes);
    }

    /**
     * @param \Closure(mixed): mixed $callback
     */
    private static function formatWith(\Closure $callback): FormatterInterface
    {
        return new readonly class($callback) implements FormatterInterface {
            /**
             * @param \Closure(mixed): mixed $callback
             */
            public function __construct(private \Closure $callback)
            {
            }

            public function format(mixed $value, FormatContext $context): mixed
            {
                return ($this->callback)($value);
            }
        };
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

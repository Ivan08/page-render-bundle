<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Table;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Block\TableBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use PageRender\Pagination\PaginatedResult;
use PageRender\Pagination\Pagination;
use PageRender\Table\Align;
use PageRender\Table\Column;
use PageRender\Table\Sort;
use PageRender\Value\Row;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

final class TableBlockTest extends TestCase
{
    public function testColumnDefaults(): void
    {
        $column = Column::create('Name', 'name');

        self::assertSame('Name', $column->label);
        self::assertSame('name', $column->path);
        self::assertSame([], $column->formatters);
        self::assertNull($column->sortField);
        self::assertSame(Align::Left, $column->align);
        self::assertFalse($column->nowrap);
        self::assertNull($column->cssClass);
        self::assertNull($column->grantedAttribute);
    }

    public function testColumnBuilder(): void
    {
        $formatter = self::formatter();
        $column = Column::create(new TranslatableMessage('user.name'), 'author.name', $formatter)
            ->sortable()
            ->align('right')
            ->nowrap()
            ->cssClass('  w-32  ')
            ->grantedIf('ROLE_ADMIN');

        self::assertSame([$formatter], $column->formatters);
        self::assertSame('author.name', $column->sortField);
        self::assertSame(Align::Right, $column->align);
        self::assertTrue($column->nowrap);
        self::assertSame('w-32', $column->cssClass);
        self::assertSame('ROLE_ADMIN', $column->grantedAttribute);
        self::assertSame('user.name', $column->describe());

        self::assertNull($column->notSortable()->sortField);
        self::assertNull($column->cssClass('')->cssClass);
        self::assertNull($column->grantedIf(null)->grantedAttribute);
    }

    public function testColumnFormatAppends(): void
    {
        $a = self::formatter();
        $b = self::formatter();

        self::assertSame([$a, $b], Column::create('X', 'x', $a)->format($b)->formatters);
    }

    public function testSortableWithExplicitField(): void
    {
        self::assertSame('total', Column::create('Total', static fn (mixed $row): int => 1)->sortable('total')->sortField);
    }

    public function testSortableClosureColumnNeedsField(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Table column "Total" has no property path to sort by');

        Column::create('Total', static fn (mixed $row): int => 1)->sortable();
    }

    public function testSortableNullPathColumnNeedsField(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Column::create('Actions')->sortable();
    }

    public function testInvalidAlignIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid alignment "middle"');

        Column::create('X', 'x')->align('middle');
    }

    public function testEmptyPathIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Column::create('X', ' ');
    }

    public function testEmptyGrantedAttributeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Column::create('X', 'x')->grantedIf('');
    }

    public function testColumnsAreAnOrderedListWithDuplicates(): void
    {
        $block = TableBlock::create([])
            ->column('Date', 'createdAt')
            ->column('Time', 'createdAt')
            ->column('Date', 'createdAt');

        self::assertCount(3, $block->columns);
        self::assertSame(['Date', 'Time', 'Date'], array_map(static fn (Column $c): string => $c->describe(), $block->columns));
        self::assertNotSame($block->columns[0], $block->columns[2]);
    }

    public function testModifiersApplyToTheLastColumn(): void
    {
        $block = TableBlock::create([])
            ->column('Name', 'name')->sortable()->nowrap()
            ->column('Price', 'price')->align(Align::Right)->columnClass('tabular-nums')->grantedIf('ROLE_SALES')
            ->addColumn(Column::create('Created', 'createdAt'))->sortable('created');

        [$name, $price, $created] = $block->columns;
        self::assertSame('name', $name->sortField);
        self::assertTrue($name->nowrap);
        self::assertSame(Align::Left, $name->align);
        self::assertNull($price->sortField);
        self::assertSame(Align::Right, $price->align);
        self::assertSame('tabular-nums', $price->cssClass);
        self::assertSame('ROLE_SALES', $price->grantedAttribute);
        self::assertSame('created', $created->sortField);
    }

    public function testModifierWithoutColumnThrows(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('TableBlock::sortable() applies to the last added column: call column() or addColumn() first.');

        TableBlock::create([])->sortable();
    }

    public function testBuilderStoresConfiguration(): void
    {
        $edit = Action::edit('app_item_edit', ['id' => Row::path('id')]);
        $delete = Action::delete('app_item_delete', ['id' => Row::path('id')]);
        $more = Dropdown::create('More')->add(Action::link('Copy', 'app_item_new'));
        $create = Action::create('app_item_new');
        $show = Action::show('app_item_show', ['id' => Row::path('id')]);
        $pagination = new Pagination(1, 10, 3);
        $sort = new Sort(['name' => 'i.name'], 'name');

        $block = TableBlock::create([1, 2, 3])
            ->id('items')
            ->title('Items')
            ->description('All items')
            ->rowActions($edit)
            ->rowActions($delete, $more)
            ->rowLink($show)
            ->actions($create)
            ->pagination($pagination)
            ->sort($sort)
            ->emptyMessage('Nothing here')
            ->showTotal()
            ->card(false);

        self::assertSame('items', $block->getId());
        self::assertSame('Items', $block->title);
        self::assertSame('All items', $block->description);
        self::assertSame([$edit, $delete, $more], $block->rowActions);
        self::assertTrue($block->hasRowActions());
        self::assertSame($show, $block->rowLink);
        self::assertSame([$create], $block->actions);
        self::assertSame($pagination, $block->pagination);
        self::assertSame($sort, $block->sort);
        self::assertSame('Nothing here', $block->emptyMessage);
        self::assertTrue($block->showTotal);
        self::assertFalse($block->card);
        self::assertSame('@PageRender/blocks/table.html.twig', $block->getTemplate());
    }

    public function testDefaults(): void
    {
        $block = TableBlock::create();

        self::assertSame([], $block->rows);
        self::assertSame([], $block->columns);
        self::assertNull($block->title);
        self::assertNull($block->rowLink);
        self::assertFalse($block->hasRowActions());
        self::assertNull($block->emptyMessage);
        self::assertFalse($block->showTotal);
        self::assertTrue($block->card);
        self::assertMatchesRegularExpression('/^pr-table-[0-9a-f]{10}$/', $block->getId());
    }

    public function testRowLinkRejectsPostActions(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('rowLink() needs a GET action');

        TableBlock::create([])->rowLink(Action::delete('app_item_delete', ['id' => Row::path('id')]));
    }

    public function testRowLinkCanBeRemoved(): void
    {
        self::assertNull(TableBlock::create([])->rowLink(Action::show('app_item_show'))->rowLink(null)->rowLink);
    }

    public function testFromResult(): void
    {
        $sort = new Sort(['name' => 'p.name'], 'name');
        $result = new PaginatedResult(['a', 'b'], new Pagination(2, 2, 5), $sort);

        $block = TableBlock::fromResult($result);

        self::assertSame(['a', 'b'], $block->rows);
        self::assertSame($result->pagination, $block->pagination);
        self::assertSame($sort, $block->sort);
        self::assertSame(5, $block->getTotal());
    }

    public function testTotal(): void
    {
        self::assertSame(3, TableBlock::create([1, 2, 3])->getTotal());
        self::assertSame(2, TableBlock::create(new \ArrayObject([1, 2]))->getTotal());
        self::assertNull(TableBlock::create((static fn (): \Generator => yield 1)())->getTotal());
        self::assertSame(120, TableBlock::create([1, 2, 3])->pagination(new Pagination(1, 3, 120))->getTotal());
        // A pagination without total falls back to the rows.
        self::assertSame(3, TableBlock::create([1, 2, 3])->pagination(new Pagination(1, 3))->getTotal());
    }

    public function testRowsCanBeReplaced(): void
    {
        self::assertSame([4], TableBlock::create([1])->rows([4])->rows);
    }

    public function testPaginatedResultRequiresTotal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('withTotal');

        new PaginatedResult([], new Pagination());
    }

    public function testPaginatedResultIsIterableAndCountable(): void
    {
        $result = new PaginatedResult(new \ArrayIterator(['x' => 1, 'y' => 2]), new Pagination(1, 2, 10));

        self::assertSame([1, 2], $result->items);
        self::assertSame([1, 2], iterator_to_array($result));
        self::assertCount(2, $result);
        self::assertSame(10, $result->getTotal());
        self::assertNull($result->sort);
    }

    private static function formatter(): FormatterInterface
    {
        return new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                return $value;
            }
        };
    }
}

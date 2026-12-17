<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Details;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Block\DetailsBlock;
use PageRender\Details\DetailsItem;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use PageRender\Tests\Fixtures\Model\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DetailsBlockTest extends TestCase
{
    public function testDefaults(): void
    {
        $item = new Item(1, 'One');
        $block = DetailsBlock::create($item);

        self::assertSame($item, $block->subject);
        self::assertSame('@PageRender/blocks/details.html.twig', $block->getTemplate());
        self::assertSame(1, $block->columns);
        self::assertNull($block->title);
        self::assertNull($block->description);
        self::assertNull($block->emptyMessage);
        self::assertSame([], $block->items);
        self::assertSame([], $block->actions);
        self::assertNull(DetailsBlock::create()->subject);
    }

    public function testFieldsAndRowsKeepOrder(): void
    {
        $formatter = new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                return $value;
            }
        };
        $closure = static fn (mixed $item): string => Item::of($item)->name;
        $block = DetailsBlock::create(new Item(1, 'One'))
            ->field('Name', 'name', $formatter)
            ->row('Explicit', 42)
            ->field('Computed', $closure)
            ->addItem(DetailsItem::value('Added', null));

        self::assertCount(4, $block->items);
        [$name, $explicit, $computed, $added] = $block->items;

        self::assertTrue($name->hasPath());
        self::assertSame('name', $name->path);
        self::assertSame([$formatter], $name->formatters);

        self::assertFalse($explicit->hasPath());
        self::assertSame(42, $explicit->value);
        self::assertSame([], $explicit->formatters);

        self::assertSame($closure, $computed->path);
        self::assertSame('Added', $added->label);
    }

    public function testHelpAndGrantedIfApplyToLastItem(): void
    {
        $subject = new \stdClass();
        $block = DetailsBlock::create(new Item(1, 'One'))
            ->field('Name', 'name')
            ->field('Email', 'email')->help('Used to log in')->grantedIf('ROLE_ADMIN')
            ->row('Other', 1)->grantedIf('VIEW', $subject);

        [$name, $email, $other] = $block->items;
        self::assertNull($name->help);
        self::assertNull($name->grantedAttribute);
        self::assertSame('Used to log in', $email->help);
        self::assertSame('ROLE_ADMIN', $email->grantedAttribute);
        self::assertFalse($email->hasGrantedSubject);
        self::assertSame('VIEW', $other->grantedAttribute);
        self::assertTrue($other->hasGrantedSubject);
        self::assertSame($subject, $other->grantedSubject);
    }

    public function testHelpWithoutItemIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('DetailsBlock::help() applies to the last added item: call field() or row() first.');
        DetailsBlock::create()->help('x');
    }

    public function testGrantedIfWithoutItemIsRejected(): void
    {
        $this->expectException(LogicException::class);
        DetailsBlock::create()->grantedIf('ROLE_ADMIN');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'empty segment' => ['author..name'];
        yield 'trailing dot' => ['author.'];
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidPathIsRejected(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid details field path');
        DetailsBlock::create()->field('Label', $path);
    }

    public function testColumns(): void
    {
        self::assertSame(2, DetailsBlock::create()->columns(2)->columns);
        self::assertSame(1, DetailsBlock::create()->columns(2)->columns(1)->columns);
    }

    #[DataProvider('invalidColumns')]
    public function testInvalidColumns(int $columns): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('use 1 or 2');
        DetailsBlock::create()->columns($columns);
    }

    /**
     * @return iterable<array{int}>
     */
    public static function invalidColumns(): iterable
    {
        yield [0];
        yield [3];
        yield [-2];
    }

    public function testHeaderOptions(): void
    {
        $edit = Action::edit('app_item_edit', ['id' => 1]);
        $more = Dropdown::create('More')->add(Action::link('Log', 'app_item_index'));
        $block = DetailsBlock::create()
            ->title('Title')
            ->description('Description')
            ->emptyMessage('Nothing')
            ->actions($edit)
            ->actions($more);

        self::assertSame('Title', $block->title);
        self::assertSame('Description', $block->description);
        self::assertSame('Nothing', $block->emptyMessage);
        self::assertSame([$edit, $more], $block->actions);
    }
}

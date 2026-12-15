<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Details;

use PageRender\Block\ContainerBlockInterface;
use PageRender\Block\GridBlock;
use PageRender\Details\GridItem;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Tests\Unit\Details\Fixture\TextBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GridBlockTest extends TestCase
{
    public function testDefaults(): void
    {
        $grid = GridBlock::create();

        self::assertContains(ContainerBlockInterface::class, class_implements(GridBlock::class));
        self::assertSame(2, $grid->columns);
        self::assertSame('@PageRender/blocks/grid.html.twig', $grid->getTemplate());
        self::assertSame([], iterator_to_array($grid->getChildren(), false));
    }

    #[DataProvider('validColumns')]
    public function testValidColumns(int $columns): void
    {
        self::assertSame($columns, GridBlock::create($columns)->columns);
    }

    /**
     * @return iterable<array{int}>
     */
    public static function validColumns(): iterable
    {
        yield [1];
        yield [2];
        yield [3];
        yield [4];
    }

    #[DataProvider('invalidColumns')]
    public function testInvalidColumns(int $columns): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('use 1 to 4');
        GridBlock::create($columns);
    }

    /**
     * @return iterable<array{int}>
     */
    public static function invalidColumns(): iterable
    {
        yield [0];
        yield [-1];
        yield [5];
        yield [12];
    }

    public function testSpanUpToColumns(): void
    {
        $a = new TextBlock('a');
        $b = new TextBlock('b');
        $c = new TextBlock('c');
        $grid = GridBlock::create(3)->add($a)->addSpanning($b, 3)->addSpanning($c, 2);

        self::assertSame([1, 3, 2], array_map(static fn (GridItem $item): int => $item->span, $grid->items));
        self::assertSame([$a, $b, $c], iterator_to_array($grid->getChildren(), false));
    }

    public function testAddTakesSeveralBlocks(): void
    {
        $a = new TextBlock('a');
        $b = new TextBlock('b');

        self::assertSame([$a, $b], iterator_to_array(GridBlock::create()->add($a, $b)->getChildren(), false));
    }

    #[DataProvider('invalidSpans')]
    public function testInvalidSpan(int $columns, int $span): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf('Invalid grid span %d', $span));
        GridBlock::create($columns)->addSpanning(new TextBlock('x'), $span);
    }

    /**
     * @return iterable<array{int, int}>
     */
    public static function invalidSpans(): iterable
    {
        yield [2, 0];
        yield [2, -1];
        yield [2, 3];
        yield [1, 2];
        yield [4, 5];
    }

    public function testGridItemRejectsInvalidSpan(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new GridItem(new TextBlock('x'), 0);
    }
}

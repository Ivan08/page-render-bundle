<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Value;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Exception\UnreadablePathException;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Value\Row;
use PageRender\Value\ValueAccessor;
use PHPUnit\Framework\TestCase;

final class ValueAccessorTest extends TestCase
{
    private ValueAccessor $accessor;

    protected function setUp(): void
    {
        $this->accessor = new ValueAccessor();
    }

    public function testReadsPublicPropertiesGettersAndIssers(): void
    {
        $item = new Item(1, 'Name');
        self::assertSame('Name', $this->accessor->get($item, 'name'));
        self::assertSame(6, $this->accessor->get($item, 'secretLength'));
        self::assertTrue($this->accessor->get($item, 'published'));
    }

    public function testNestedPathsAndNullIntermediate(): void
    {
        $item = new Item(1, 'Child');
        self::assertNull($this->accessor->get($item, 'parent.name'));
        $item->parent = new Item(2, 'Parent');
        self::assertSame('Parent', $this->accessor->get($item, 'parent.name'));
    }

    public function testArraysAndArrayAccess(): void
    {
        $row = ['a' => ['b' => 'c'], 'n' => null];
        self::assertSame('c', $this->accessor->get($row, 'a.b'));
        self::assertNull($this->accessor->get($row, 'missing'));
        self::assertNull($this->accessor->get($row, 'n.deep'));
        self::assertSame('v', $this->accessor->get(new \ArrayObject(['k' => 'v']), 'k'));
        self::assertNull($this->accessor->get(new \ArrayObject([]), 'k'));
    }

    public function testUninitializedPropertyGivesNull(): void
    {
        self::assertNull($this->accessor->get(new Item(1, 'x'), 'uninitialized'));
    }

    public function testUnreadablePropertyThrows(): void
    {
        $this->expectException(UnreadablePathException::class);
        $this->expectExceptionMessage('"nmae"');
        $this->accessor->get(new Item(1, 'x'), 'nmae');
    }

    public function testPrivatePropertyIsNotReadable(): void
    {
        $this->expectException(UnreadablePathException::class);
        $this->accessor->get(new Item(1, 'x'), 'secret');
    }

    public function testScalarSourceThrows(): void
    {
        $this->expectException(UnreadablePathException::class);
        $this->accessor->get('string', 'length');
    }

    public function testClosurePath(): void
    {
        self::assertSame('X!', $this->accessor->get(new Item(1, 'X'), static fn (mixed $i): string => Item::of($i)->name.'!'));
    }

    public function testEmptyPathsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->accessor->get([], 'a..b');
    }

    public function testResolveRowReferences(): void
    {
        $item = new Item(7, 'x');
        self::assertSame(['id' => 7, 'slug' => 'x-7', 'static' => 'v'], $this->accessor->resolveAll(
            ['id' => Row::path('id'), 'slug' => static fn (Item $i): string => $i->name.'-'.$i->id, 'static' => 'v'],
            $item,
        ));
    }

    public function testRowPathOutsideOfRowThrows(): void
    {
        $this->expectException(LogicException::class);
        $this->accessor->resolve(Row::path('id'), null, false);
    }

    public function testEmptyRowPathIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Row::path(' ');
    }
}

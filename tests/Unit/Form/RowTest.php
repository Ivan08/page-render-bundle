<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Form;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\Row;
use PHPUnit\Framework\TestCase;

final class RowTest extends TestCase
{
    public function testStringsBecomeFields(): void
    {
        $city = Field::create('city');
        $row = Row::create('street', $city);

        self::assertCount(2, $row->fields);
        self::assertSame('street', $row->fields[0]->name);
        self::assertSame($city, $row->fields[1]);
    }

    public function testEmptyRowIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one field');
        Row::create();
    }

    public function testOfNormalizesLayoutItems(): void
    {
        $row = Row::create('a');
        self::assertSame($row, Row::of($row));
        self::assertSame('b', Row::of('b')->fields[0]->name);
        $field = Field::create('c');
        self::assertSame($field, Row::of($field)->fields[0]);
    }

    public function testAttributes(): void
    {
        $row = Row::create('a')->attr(['class' => 'x', 'data-controller' => 'price']);
        self::assertSame(['class' => 'x', 'data-controller' => 'price'], $row->attr);

        $this->expectException(InvalidArgumentException::class);
        $row->attr(['bad name' => 'x']);
    }
}

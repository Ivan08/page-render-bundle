<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Form;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\Width;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\TranslatableMessage;

final class FieldTest extends TestCase
{
    public function testDefaults(): void
    {
        $field = Field::create('title');

        self::assertSame('title', $field->name);
        self::assertSame(['title'], $field->getPath());
        self::assertNull($field->widget);
        self::assertNull($field->label);
        self::assertNull($field->help);
        self::assertNull($field->width);
        self::assertNull($field->template);
        self::assertSame([], $field->attr);
        self::assertSame([], $field->rowAttr);
        self::assertFalse($field->isConfigured());
    }

    public function testFluentConfiguration(): void
    {
        $label = new TranslatableMessage('item.title');
        $field = Field::create('address.city')
            ->widget('code')
            ->label($label)
            ->help('Help')
            ->width(Width::Half)
            ->template('admin/city.html.twig')
            ->attr(['class' => 'a', 'data-x' => 1])
            ->attr(['data-y' => true])
            ->rowAttr(['class' => 'row']);

        self::assertSame(['address', 'city'], $field->getPath());
        self::assertSame('code', $field->widget);
        self::assertSame($label, $field->label);
        self::assertSame('Help', $field->help);
        self::assertSame(Width::Half, $field->width);
        self::assertSame('admin/city.html.twig', $field->template);
        self::assertSame(['class' => 'a', 'data-x' => 1, 'data-y' => true], $field->attr);
        self::assertSame(['class' => 'row'], $field->rowAttr);
        self::assertTrue($field->isConfigured());
    }

    public function testLabelFalseHidesTheLabel(): void
    {
        self::assertFalse(Field::create('a')->label(false)->label);
        self::assertTrue(Field::create('a')->label(false)->isConfigured());
    }

    public function testAutoWidgetMeansNoWidget(): void
    {
        self::assertNull(Field::create('a')->widget('switch')->widget('auto')->widget);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'space' => ['first name'];
        yield 'leading dot' => ['.title'];
        yield 'double dot' => ['address..city'];
        yield 'trailing dot' => ['address.'];
        yield 'brackets' => ['tags[0]'];
        yield 'html' => ['<script>'];
    }

    #[DataProvider('invalidNames')]
    public function testInvalidNameIsRejected(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid form field name');
        Field::create($name);
    }

    public function testInvalidWidgetNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid widget name "Bad-Widget"');
        Field::create('a')->widget('Bad-Widget');
    }

    public function testInvalidAttributeNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Field::create('a')->attr(['onclick="x"' => 'y']);
    }

    public function testEmptyTemplateIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Field::create('a')->template('');
    }
}

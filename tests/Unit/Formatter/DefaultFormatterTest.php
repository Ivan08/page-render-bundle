<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Formatter\DefaultFormatter;
use PageRender\Formatter\Format;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class DefaultFormatterTest extends FormatterTestCase
{
    /**
     * @return iterable<string, array{mixed}>
     */
    public static function emptyValues(): iterable
    {
        yield 'null' => [null];
        yield 'empty string' => [''];
        yield 'empty array' => [[]];
        yield 'empty countable' => [new \ArrayObject()];
        yield 'empty markup' => [new Markup('', 'UTF-8')];
    }

    #[DataProvider('emptyValues')]
    public function testEmptyValuesAreReplaced(mixed $value): void
    {
        self::assertSame('Не указано', $this->apply(new DefaultFormatter('Не указано'), $value));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function filledValues(): iterable
    {
        yield 'zero' => [0];
        yield 'zero string' => ['0'];
        yield 'false' => [false];
        yield 'space' => [' '];
        yield 'list' => [['a']];
    }

    #[DataProvider('filledValues')]
    public function testOtherValuesAreKept(mixed $value): void
    {
        self::assertSame($value, $this->apply(Format::default('x'), $value));
    }

    public function testMarkupIsKept(): void
    {
        $markup = new Markup('<b>x</b>', 'UTF-8');

        self::assertSame($markup, $this->apply(Format::default('x'), $markup));
    }

    public function testTranslatableText(): void
    {
        self::assertSame('Нет тегов', $this->render(null, Format::default(new TranslatableMessage('tags.none'))));
    }

    public function testTextIsEscaped(): void
    {
        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $this->render(null, Format::default('<script>alert(1)</script>')));
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Formatter\Format;
use PageRender\Formatter\TemplateFormatter;
use PageRender\Tests\Fixtures\Model\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Markup;

final class TemplateFormatterTest extends FormatterTestCase
{
    public function testTemplateReceivesValueOriginalRowAndVars(): void
    {
        $row = new Item(1, 'Строка');
        $html = $this->render('значение', Format::template('cell.html.twig', ['size' => 32]), $row, true);
        $cell = $this->crawler($html)->filter('body > span.cell');

        self::assertCount(1, $cell);
        self::assertSame('32', $cell->attr('data-size'));
        self::assertSame('значение|set|Строка', $cell->text());
    }

    public function testNullIsRenderedToo(): void
    {
        self::assertSame('missing', $this->render(null, Format::template('null.html.twig')));
    }

    public function testValueIsTheOutputOfThePreviousFormatter(): void
    {
        $html = $this->render('иван', [Format::capitalize(), new TemplateFormatter('cell.html.twig', ['size' => 1])]);

        self::assertSame('Иван|set|no row', $this->crawler($html)->filter('span.cell')->text());
    }

    public function testMarkupValueIsPrintedAsIs(): void
    {
        $html = $this->render('очень длинный текст', [Format::truncate(5), Format::template('cell.html.twig', ['size' => 1])]);

        self::assertSame('очень длинный текст', $this->crawler($html)->filter('span.cell > span')->attr('title'));
    }

    public function testReturnsMarkup(): void
    {
        self::assertInstanceOf(Markup::class, $this->apply(Format::template('null.html.twig'), 'x'));
    }

    public function testReservedVariablesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"value", "row" are reserved');
        Format::template('cell.html.twig', ['value' => 1, 'row' => 2, 'size' => 3]);
    }

    public function testEmptyTemplateIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Format::template('');
    }

    public function testRequiresTwig(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Cannot render "cell.html.twig"');
        Format::template('cell.html.twig')->format('x', $this->context('x', withTwig: false));
    }

    #[DataProvider('xssVectors')]
    public function testXssIsEscapedByAutoescape(string $vector): void
    {
        $row = new Item(1, $vector);
        $html = $this->render($vector, Format::template('cell.html.twig', ['size' => $vector]), $row, true);

        $this->assertNoInjection($html);
        $cell = $this->crawler($html)->filter('span.cell');
        self::assertSame($vector, $cell->attr('data-size'));
        self::assertSame($vector.'|set|'.$vector, $cell->text(normalizeWhitespace: false));
    }
}

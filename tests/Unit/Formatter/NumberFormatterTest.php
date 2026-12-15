<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\Format;
use PageRender\Formatter\NumberFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class NumberFormatterTest extends FormatterTestCase
{
    private const string NBSP = "\u{00A0}";

    public function testRussianDefaults(): void
    {
        self::assertSame('1'.self::NBSP.'234'.self::NBSP.'568', $this->apply(new NumberFormatter(), 1234567.89));
        self::assertSame('1'.self::NBSP.'234'.self::NBSP.'567,89', $this->apply(Format::number(2), 1234567.891));
        self::assertSame('0', $this->apply(Format::number(), 0));
        self::assertSame('-1'.self::NBSP.'000,50', $this->apply(Format::number(2), -1000.5));
    }

    public function testNoNegativeZero(): void
    {
        self::assertSame('0,00', $this->apply(Format::number(2), -0.001));
    }

    public function testCustomSeparatorsAndSuffix(): void
    {
        self::assertSame('12,345.6%', $this->apply(Format::number(1, '.', ',', '%'), 12345.64));
        self::assertSame('1'.self::NBSP.'000'.self::NBSP.'₽', $this->apply(Format::number(suffix: self::NBSP.'₽'), 1000));
    }

    public function testTranslatableSuffix(): void
    {
        self::assertSame('5 руб.', $this->apply(Format::number(suffix: new TranslatableMessage('unit.rub')), 5));
    }

    public function testNumericStrings(): void
    {
        // Doctrine DECIMAL columns are strings.
        self::assertSame('1'.self::NBSP.'234,50', $this->apply(Format::number(2), '1234.5'));
        self::assertSame('42', $this->apply(Format::number(), ' 42'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function passThroughValues(): iterable
    {
        yield 'null' => [null];
        yield 'text' => ['abc'];
        yield 'xss' => ['"><svg onload=alert(1)>'];
        yield 'bool' => [true];
        yield 'array' => [[1, 2]];
        yield 'inf' => [\INF];
    }

    #[DataProvider('passThroughValues')]
    public function testNonNumbersArePassedThrough(mixed $value): void
    {
        self::assertSame($value, $this->apply(Format::number(2), $value));
    }

    public function testNanIsPassedThrough(): void
    {
        self::assertNan($this->apply(Format::number(2), \NAN));
    }

    public function testMarkupIsReturnedUnchanged(): void
    {
        $markup = new Markup('<b>1</b>', 'UTF-8');

        self::assertSame($markup, $this->apply(Format::number(), $markup));
    }

    public function testOutputIsEscaped(): void
    {
        // A malicious separator or suffix configured from data still goes through the escaping boundary.
        self::assertSame('1&lt;b&gt;000', $this->render(1000, Format::number(thousandsSep: '<b>')));
        self::assertSame('&quot;&gt;&lt;svg onload=alert(1)&gt;', $this->render('"><svg onload=alert(1)>', Format::number()));
        self::assertSame('5&lt;script&gt;', $this->render(5, Format::number(suffix: '<script>')));
    }

    public function testNegativeDecimalsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('decimals must be 0 or greater');
        Format::number(-1);
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Formatter\CapitalizeFormatter;
use PageRender\Formatter\Format;
use PageRender\Tests\Fixtures\Model\Priority;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\Unit\Formatter\Fixture\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class CapitalizeFormatterTest extends FormatterTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function strings(): iterable
    {
        yield 'cyrillic' => ['иван петров', 'Иван петров'];
        yield 'yo' => ['ёлка', 'Ёлка'];
        yield 'latin' => ['hello World', 'Hello World'];
        yield 'already capitalized' => ['Москва', 'Москва'];
        yield 'empty' => ['', ''];
        yield 'digit first' => ['1-й этаж', '1-й этаж'];
        yield 'greek' => ['αλφα', 'Αλφα'];
    }

    #[DataProvider('strings')]
    public function testMultibyteSafe(string $input, string $expected): void
    {
        self::assertSame($expected, $this->apply(new CapitalizeFormatter(), $input));
    }

    public function testTextOfObjects(): void
    {
        self::assertSame('Draft', $this->apply(Format::capitalize(), Status::Draft));
        self::assertSame('Low', $this->apply(Format::capitalize(), Priority::Low));
        self::assertSame('Abc', $this->apply(Format::capitalize(), new Money('abc')));
        $this->translator()->addResource('array', ['lower' => 'черновик'], 'ru', 'messages');
        self::assertSame('Черновик', $this->apply(Format::capitalize(), new TranslatableMessage('lower')));
    }

    public function testPassThrough(): void
    {
        $markup = new Markup('<b>x</b>', 'UTF-8');
        $date = new \DateTimeImmutable();

        self::assertNull($this->apply(Format::capitalize(), null));
        self::assertSame($markup, $this->apply(Format::capitalize(), $markup));
        self::assertSame(5, $this->apply(Format::capitalize(), 5));
        self::assertFalse($this->apply(Format::capitalize(), false));
        self::assertSame(['a'], $this->apply(Format::capitalize(), ['a']));
        self::assertSame($date, $this->apply(Format::capitalize(), $date));
    }

    public function testOutputIsEscaped(): void
    {
        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $this->render('<script>alert(1)</script>', Format::capitalize()));
        self::assertSame('Ж&quot;&gt;&lt;svg onload=alert(1)&gt;', $this->render('ж"><svg onload=alert(1)>', Format::capitalize()));
    }
}

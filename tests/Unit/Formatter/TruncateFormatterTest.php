<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\Format;
use PageRender\Formatter\TruncateFormatter;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\Unit\Formatter\Fixture\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class TruncateFormatterTest extends FormatterTestCase
{
    public function testShortTextIsUnchanged(): void
    {
        self::assertSame('Привет', $this->apply(Format::truncate(6), 'Привет'));
        self::assertSame(Status::Draft, $this->apply(Format::truncate(10), Status::Draft));
        self::assertSame(12345, $this->apply(Format::truncate(5), 12345));
    }

    public function testCyrillicIsCutByCharactersWithTitle(): void
    {
        $result = $this->apply(Format::truncate(8), 'Съешь же ещё этих мягких французских булок');

        self::assertInstanceOf(Markup::class, $result);
        $span = $this->crawler((string) $result)->filter('body > span');
        self::assertSame('Съешь же ещё этих мягких французских булок', $span->attr('title'));
        // 7 characters + ellipsis
        self::assertSame('Съешь ж…', $span->text(normalizeWhitespace: false));
        // the cut ends with a space: it is removed before the ellipsis
        self::assertSame('Съешь…', $this->apply(Format::truncate(7, title: false), 'Съешь же ещё этих мягких французских булок'));
    }

    public function testLengthIncludesTheEllipsis(): void
    {
        self::assertSame('абвг…', $this->apply(Format::truncate(5, title: false), 'абвгдеёж'));
        self::assertSame('аб...', $this->apply(Format::truncate(5, '...', false), 'абвгдеёж'));
    }

    public function testTrailingWhitespaceIsRemovedBeforeTheEllipsis(): void
    {
        self::assertSame('ab…', $this->apply(Format::truncate(4, title: false), 'ab  cdef'));
        self::assertSame('ab…', $this->apply(Format::truncate(4, title: false), "ab\u{00A0}\u{00A0}cdef"));
    }

    public function testEmojiAreNotBroken(): void
    {
        $result = $this->apply(Format::truncate(3, title: false), '😀😃😄😁');

        self::assertSame('😀😃…', $result);
        self::assertTrue(mb_check_encoding((string) $result, 'UTF-8'));
    }

    public function testTextOfNonStrings(): void
    {
        self::assertSame('12…', $this->apply(Format::truncate(3, title: false), 123456));
        self::assertSame('pub…', $this->apply(Format::truncate(4, title: false), Status::Published));
        self::assertSame('9.9…', $this->apply(Format::truncate(4, title: false), new Money('9.99999')));
        self::assertSame('Чер…', $this->apply(Format::truncate(4, title: false), new TranslatableMessage('status.draft')));
        self::assertSame('15.1…', $this->apply(Format::truncate(5, title: false), new \DateTimeImmutable('2026-12-15 10:00', new \DateTimeZone('UTC'))));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function passThroughValues(): iterable
    {
        yield 'null' => [null];
        yield 'bool' => [true];
        yield 'array' => [['a very long item', 'another long item']];
    }

    #[DataProvider('passThroughValues')]
    public function testPassThrough(mixed $value): void
    {
        self::assertSame($value, $this->apply(Format::truncate(3), $value));
    }

    public function testMarkupIsUnchanged(): void
    {
        $markup = new Markup('<b>very long markup</b>', 'UTF-8');

        self::assertSame($markup, $this->apply(Format::truncate(3), $markup));
    }

    public function testInvalidConfiguration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TruncateFormatter(0);
    }

    public function testEllipsisMustBeShorterThanTheLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must be shorter than the length');
        Format::truncate(3, '...');
    }

    #[DataProvider('xssVectors')]
    public function testXss(string $vector): void
    {
        $long = $vector.str_repeat(' padding', 10);
        $html = $this->render($long, Format::truncate(12));

        $this->assertNoInjection($html);
        $span = $this->crawler($html)->filter('body > span');
        self::assertSame($long, $span->attr('title'));
        self::assertSame(12, mb_strlen($span->text(normalizeWhitespace: false)));

        $plain = $this->render($long, Format::truncate(12, title: false));
        $this->assertNoInjection($plain);
        self::assertCount(0, $this->crawler($plain)->filter('body *'));
    }
}

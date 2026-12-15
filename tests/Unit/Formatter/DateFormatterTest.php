<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\DateFormatter;
use PageRender\Formatter\Format;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Markup;

final class DateFormatterTest extends FormatterTestCase
{
    public function testDefaultFormatInTwigTimezone(): void
    {
        $date = new \DateTimeImmutable('2026-12-15 10:31:07', new \DateTimeZone('UTC'));

        // UTC 10:31 -> Europe/Moscow 13:31, default "page_render.date_format" d.m.Y H:i
        self::assertSame('15.12.2026 13:31', $this->apply(new DateFormatter(), $date));
    }

    public function testCustomFormatIsApplied(): void
    {
        $date = new \DateTimeImmutable('2026-12-15 10:31:07', new \DateTimeZone('UTC'));

        self::assertSame('15.12.2026', $this->apply(Format::date('d.m.Y'), $date));
        self::assertSame('13:31:07', $this->apply(Format::date('H:i:s'), $date));
    }

    public function testTimezoneConversionAcrossMidnight(): void
    {
        // 22:30 UTC is already the next day in Moscow (UTC+3).
        $date = new \DateTimeImmutable('2026-12-31 22:30:00', new \DateTimeZone('UTC'));

        self::assertSame('01.01.2027 01:30', $this->apply(Format::date(), $date));
    }

    public function testExplicitTimezone(): void
    {
        $date = new \DateTimeImmutable('2026-12-15 10:31:00', new \DateTimeZone('Europe/Moscow'));

        self::assertSame('07:31', $this->apply(Format::date('H:i', 'UTC'), $date));
        self::assertSame('14:31', $this->apply(Format::date('H:i', new \DateTimeZone('Asia/Novosibirsk')), $date));
    }

    public function testTimezoneFalseKeepsTheTimezoneOfTheValue(): void
    {
        $date = new \DateTimeImmutable('2026-12-15 00:00:00', new \DateTimeZone('America/New_York'));

        self::assertSame('15.12.2026 00:00', $this->apply(Format::date(timezone: false), $date));
    }

    public function testMutableDateIsNotModified(): void
    {
        $date = new \DateTime('2026-12-15 10:00:00', new \DateTimeZone('UTC'));

        self::assertSame('15.12.2026 13:00', $this->apply(Format::date(), $date));
        self::assertSame('UTC', $date->getTimezone()->getName());
        self::assertSame('10:00', $date->format('H:i'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function passThroughValues(): iterable
    {
        yield 'null' => [null];
        yield 'date string (not parsed)' => ['2026-12-15 10:00:00'];
        yield 'xss string' => ['<script>alert(1)</script>'];
        yield 'timestamp' => [1765793460];
        yield 'bool' => [true];
        yield 'array' => [['2026-12-15']];
    }

    #[DataProvider('passThroughValues')]
    public function testNonDatesArePassedThrough(mixed $value): void
    {
        self::assertSame($value, $this->apply(Format::date('d.m.Y'), $value));
    }

    public function testMarkupIsReturnedUnchanged(): void
    {
        $markup = new Markup('<b>x</b>', 'UTF-8');

        self::assertSame($markup, $this->apply(Format::date(), $markup));
    }

    public function testRenderedStringIsEscaped(): void
    {
        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $this->render('<script>alert(1)</script>', Format::date()));
        self::assertSame('—', $this->render(null, Format::date()));
    }

    public function testInvalidTimezoneIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown timezone "Mars/Olympus"');
        Format::date('d.m.Y', 'Mars/Olympus');
    }

    public function testEmptyFormatIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DateFormatter(' ');
    }

    public function testTimezoneIsExposed(): void
    {
        $formatter = Format::date('d.m.Y', 'UTC');

        self::assertSame('d.m.Y', $formatter->format);
        self::assertInstanceOf(\DateTimeZone::class, $formatter->timezone);
        self::assertSame('UTC', $formatter->timezone->getName());
    }
}

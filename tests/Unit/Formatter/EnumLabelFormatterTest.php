<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\EnumLabelFormatter;
use PageRender\Formatter\Format;
use PageRender\Tests\Fixtures\Model\Priority;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\Unit\Formatter\Fixture\ArgumentLabel;
use PageRender\Tests\Unit\Formatter\Fixture\BrokenLabel;
use PageRender\Tests\Unit\Formatter\Fixture\LabeledStatus;
use PageRender\Tests\Unit\Formatter\Fixture\Level;
use PageRender\Tests\Unit\Formatter\Fixture\TranslatableColor;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class EnumLabelFormatterTest extends FormatterTestCase
{
    public function testLabelsMapByCaseNameOrValue(): void
    {
        $formatter = Format::enumLabel(['Draft' => 'Черновик', 'published' => new TranslatableMessage('status.draft'), 'High' => 'Высокий']);

        self::assertSame('Черновик', $this->apply($formatter, Status::Draft));
        self::assertSame('Черновик', $this->apply($formatter, Status::Published));
        self::assertSame('archived', $this->apply($formatter, Status::Archived));
        self::assertSame('Высокий', $this->apply($formatter, Priority::High));
        self::assertSame('Low', $this->apply($formatter, Priority::Low));
    }

    public function testMapWinsOverEnumLabels(): void
    {
        self::assertSame('Свой', $this->apply(Format::enumLabel(['active' => 'Свой']), LabeledStatus::Active));
        self::assertSame('Свой', $this->apply(Format::enumLabel(['Red' => 'Свой']), TranslatableColor::Red));
    }

    public function testTranslatableEnumIsTranslated(): void
    {
        self::assertSame('Зелёный', $this->apply(new EnumLabelFormatter(), TranslatableColor::Green));
    }

    public function testLabelMethod(): void
    {
        self::assertSame('Активен', $this->apply(Format::enumLabel(), LabeledStatus::Active));
    }

    public function testGetLabelMethodReturningTranslatable(): void
    {
        self::assertSame('Низкий', $this->apply(Format::enumLabel(), Level::Low));
    }

    public function testLabelMethodWithRequiredArgumentIsIgnored(): void
    {
        self::assertSame('alpha', $this->apply(Format::enumLabel(), ArgumentLabel::Alpha));
    }

    public function testInvalidLabelMethodResultIsReported(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('BrokenLabel::label()" must return a string or a TranslatableInterface');
        $this->apply(Format::enumLabel(), BrokenLabel::One);
    }

    public function testDefaultTextOfEnums(): void
    {
        self::assertSame('draft', $this->apply(Format::enumLabel(), Status::Draft));
        self::assertSame('Low', $this->apply(Format::enumLabel(), Priority::Low));
    }

    public function testScalarsAreLookedUp(): void
    {
        $formatter = Format::enumLabel(['draft' => 'Черновик', 3 => 'Три']);

        self::assertSame('Черновик', $this->apply($formatter, 'draft'));
        self::assertSame('Три', $this->apply($formatter, 3));
        self::assertSame('other', $this->apply($formatter, 'other'));
    }

    public function testPassThrough(): void
    {
        $markup = new Markup('<b>x</b>', 'UTF-8');

        self::assertNull($this->apply(Format::enumLabel(), null));
        self::assertSame($markup, $this->apply(Format::enumLabel(), $markup));
        self::assertTrue($this->apply(Format::enumLabel(['1' => 'x']), true));
        self::assertSame([Status::Draft], $this->apply(Format::enumLabel(), [Status::Draft]));
        self::assertSame('—', $this->render(null, Format::enumLabel()));
    }

    public function testLabelsAreEscaped(): void
    {
        self::assertSame('Заблокирован &lt;b&gt;', $this->render(LabeledStatus::Blocked, Format::enumLabel()));
        self::assertSame('&quot;&gt;&lt;svg onload=alert(1)&gt;', $this->render(Status::Draft, Format::enumLabel(['Draft' => '"><svg onload=alert(1)>'])));
    }

    public function testInvalidLabelsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        /* @phpstan-ignore argument.type */
        Format::enumLabel(['Draft' => Status::Draft]);
    }
}

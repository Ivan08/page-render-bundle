<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Formatter\BooleanFormatter;
use PageRender\Formatter\Format;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class BooleanFormatterTest extends FormatterTestCase
{
    public function testDefaultLabelsAreTranslated(): void
    {
        self::assertSame('Да', $this->apply(new BooleanFormatter(), true));
        self::assertSame('Нет', $this->apply(new BooleanFormatter(), false));
    }

    public function testDefaultLabelsInEnglish(): void
    {
        $this->translator()->setLocale('en');

        self::assertSame('Yes', $this->apply(Format::boolean(), true));
        self::assertSame('No', $this->apply(Format::boolean(), false));
    }

    public function testCustomLabels(): void
    {
        $formatter = Format::boolean('Активен', new TranslatableMessage('yes.custom'));

        self::assertSame('Активен', $this->apply($formatter, true));
        self::assertSame('Включено', $this->apply($formatter, false));
        self::assertSame('Да', $this->apply(Format::boolean(false: 'Выкл'), true));
    }

    public function testNonBooleansArePassedThrough(): void
    {
        $markup = new Markup('<i>x</i>', 'UTF-8');

        self::assertNull($this->apply(Format::boolean(), null));
        self::assertSame(1, $this->apply(Format::boolean(), 1));
        self::assertSame('0', $this->apply(Format::boolean(), '0'));
        self::assertSame($markup, $this->apply(Format::boolean(), $markup));
        self::assertSame('—', $this->render(null, Format::boolean()));
    }

    public function testLabelsAreEscaped(): void
    {
        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $this->render(true, Format::boolean('<script>alert(1)</script>')));
    }
}

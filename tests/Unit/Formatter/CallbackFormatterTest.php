<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Formatter\CallbackFormatter;
use PageRender\Formatter\Format;
use PageRender\Formatter\FormatContext;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Value\Html;

final class CallbackFormatterTest extends FormatterTestCase
{
    public function testReceivesValueAndContext(): void
    {
        $row = new Item(4, 'row');
        $seen = [];
        $formatter = new CallbackFormatter(static function (mixed $value, FormatContext $context) use (&$seen): string {
            $seen = [$value, $context->original, $context->row, $context->hasRow];

            return 'x';
        });

        self::assertSame('x', $this->render('v', [Format::capitalize(), $formatter], $row, true));
        self::assertSame(['V', 'v', $row, true], $seen);
    }

    public function testIsCalledForNull(): void
    {
        self::assertSame('пусто', $this->render(null, Format::callback(static fn (mixed $v): string => \is_string($v) ? $v : 'пусто')));
    }

    public function testTextResultIsEscaped(): void
    {
        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $this->render('x', Format::callback(static fn (): string => '<script>alert(1)</script>')));
    }

    public function testMarkupResultIsTrusted(): void
    {
        $html = $this->render('<i>', Format::callback(static fn (mixed $v, FormatContext $ctx): \Twig\Markup => Html::tag('strong', [], $ctx->text($v))));

        self::assertSame('<strong>&lt;i&gt;</strong>', $html);
    }

    public function testContextHelpers(): void
    {
        $formatter = Format::callback(static fn (mixed $v, FormatContext $ctx): string => $ctx->text($v).'|'.$ctx->emptyValue().'|'.$ctx->generateUrl('item_show', ['id' => 3]));

        self::assertSame('Да|—|/items/3', $this->render(true, $formatter));
    }
}

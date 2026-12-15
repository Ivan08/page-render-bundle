<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Action\Variant;
use PageRender\Formatter\BadgeFormatter;
use PageRender\Formatter\Format;
use PHPUnit\Framework\TestCase;

final class FormatTest extends TestCase
{
    public function testFactoriesCreateConfiguredFormatters(): void
    {
        $date = Format::date('d.m.Y', false);
        self::assertSame('d.m.Y', $date->format);
        self::assertFalse($date->timezone);

        $number = Format::number(2, '.', ',', '%');
        self::assertSame([2, '.', ',', '%'], [$number->decimals, $number->decPoint, $number->thousandsSep, $number->suffix]);
        self::assertSame([0, ',', "\u{00A0}", null], [Format::number()->decimals, Format::number()->decPoint, Format::number()->thousandsSep, Format::number()->suffix]);

        $boolean = Format::boolean('on', 'off');
        self::assertSame(['on', 'off'], [$boolean->true, $boolean->false]);

        $badge = Format::badge(['a' => 'success'], ['a' => 'A'], 'info');
        self::assertSame(['a' => Variant::Success], $badge->variants);
        self::assertSame(['a' => 'A'], $badge->labels);
        self::assertSame(Variant::Info, $badge->default);

        $booleanBadge = Format::booleanBadge('on', 'off', 'primary', Variant::Danger);
        self::assertSame([1 => Variant::Primary, 0 => Variant::Danger], $booleanBadge->variants);
        self::assertSame([1 => 'on', 0 => 'off'], $booleanBadge->labels);

        self::assertSame(['X' => 'x'], Format::enumLabel(['X' => 'x'])->labels);

        $route = Format::route('app', ['id' => 1]);
        self::assertSame(['app', ['id' => 1]], [$route->route, $route->params]);
        self::assertSame('/u/{value}', Format::url('/u/{value}')->url);
        $link = Format::linkValue()->external()->title('t')->label('l');
        self::assertSame([true, 't', 'l'], [$link->external, $link->title, $link->label]);

        $truncate = Format::truncate(10, '...', false);
        self::assertSame([10, '...', false], [$truncate->length, $truncate->ellipsis, $truncate->title]);

        $item = Format::capitalize();
        $list = Format::list($item, ' / ');
        self::assertSame([$item, ' / ', false], [$list->item, $list->separator, $list->badgeList]);
        $badges = Format::badges(['php' => 'info']);
        self::assertTrue($badges->badgeList);
        self::assertInstanceOf(BadgeFormatter::class, $badges->item);

        $keyValue = Format::keyValue(['a' => 'A'], $item);
        self::assertSame([['a' => 'A'], $item], [$keyValue->labels, $keyValue->item]);

        self::assertFalse(Format::json(false)->pretty);

        $template = Format::template('t.html.twig', ['a' => 1]);
        self::assertSame(['t.html.twig', ['a' => 1]], [$template->template, $template->vars]);


        $image = Format::image('/i/{value}', 10, 20, 'alt');
        self::assertSame(['/i/{value}', 10, 20, 'alt'], [$image->url, $image->width, $image->height, $image->alt]);

        self::assertSame([null, [], null], [Format::linkValue()->route, Format::email()->params, Format::tel()->url]);

        $default = Format::default('—');
        self::assertSame('—', $default->text);
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Formatter\Format;
use PageRender\Formatter\LinkFormatter;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\PinnedTheme;
use PageRender\Tests\Unit\Formatter\Fixture\Money;
use PageRender\Theme\Theme;
use PageRender\Value\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class LinkFormatterTest extends FormatterTestCase
{
    #[PinnedTheme(Theme::TailAdmin)]
    public function testRouteWithRowPath(): void
    {
        $row = new Item(7, 'Первый <b>');
        $html = $this->render($row->name, Format::route('item_show', ['id' => Row::path('id')]), $row, true);

        $link = $this->assertLink($html, '/items/7', 'Первый <b>');
        self::assertStringContainsString('Первый &lt;b&gt;', $html);
        self::assertNull($link->attr('target'));
        self::assertNull($link->attr('rel'));
        self::assertStringContainsString('text-brand-500', (string) $link->attr('class'));
    }

    public function testRouteWithClosureAndStaticParams(): void
    {
        $row = new Item(3, 'x');
        $html = $this->render('Открыть', Format::route('post_show', ['slug' => static fn (Item $item): string => 'post-'.$item->id, 'page' => 2]), $row, true);

        $this->assertLink($html, '/posts/post-3?page=2', 'Открыть');
    }

    public function testRouteParamsAreNormalized(): void
    {
        $html = $this->render('s', Format::route('status_index', ['status' => Status::Published, 'amount' => new Money('10.5')]), null, true);

        $this->assertLink($html, '/statuses/published?amount=10.5', 's');
    }

    public function testRouteParamResolvingToNullRendersPlainText(): void
    {
        $row = new Item(1, 'Child');
        $html = $this->render('Родитель <i>', Format::route('item_show', ['id' => Row::path('parent.id')]), $row, true);

        self::assertSame('Родитель &lt;i&gt;', $html);
    }

    public function testStaticNullParamIsPassedToTheRouter(): void
    {
        $html = $this->render('s', Format::route('item_show', ['id' => 4, 'tab' => null]), null, true);

        $this->assertLink($html, '/items/4', 's');
    }

    public function testDotSegmentValueRendersPlainText(): void
    {
        self::assertSame('..', $this->render('..', Format::url('/files/{value}')));
    }

    public function testRowPathOutsideOfARowIsReported(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('outside of a row context');
        $this->render('x', Format::route('item_show', ['id' => Row::path('id')]));
    }

    public function testEmptyRouteIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Format::route(' ');
    }

    public function testCustomLabelAndTitle(): void
    {
        $row = new Item(5, 'x');
        $html = $this->render(null, Format::route('item_show', ['id' => Row::path('id')])->label('Открыть')->title(new TranslatableMessage('link.title', ['%name%' => 'x'])), $row, true);

        $link = $this->assertLink($html, '/items/5', 'Открыть');
        self::assertSame('Подробнее о «x»', $link->attr('title'));
    }

    public function testNullWithoutLabelStaysNull(): void
    {
        self::assertNull($this->apply(Format::route('search'), null));
        self::assertSame('—', $this->render(null, Format::linkValue()));
    }

    public function testEmptyTextRendersNoLink(): void
    {
        self::assertSame('', $this->apply(Format::route('search'), ''));
        self::assertSame('x', $this->render('x', Format::route('search')->label('')));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testExternal(): void
    {
        $html = $this->render('docs', Format::url('https://example.com/docs')->external());

        $link = $this->assertLink($html, 'https://example.com/docs', 'docs (откроется в новой вкладке)');
        self::assertSame('_blank', $link->attr('target'));
        self::assertSame('noopener noreferrer', $link->attr('rel'));
        self::assertSame('true', $link->filter('svg')->attr('aria-hidden'));
        self::assertSame(' (откроется в новой вкладке)', $link->filter('span.sr-only')->text(normalizeWhitespace: false));
        self::assertFalse(Format::url('/x')->external()->external(false)->external);
    }

    public function testUrlTemplateEncodesTheValue(): void
    {
        $html = $this->render('Иван Петров/?#&', Format::url('https://example.com/u/{value}?ref=list'));

        $this->assertLink($html, 'https://example.com/u/%D0%98%D0%B2%D0%B0%D0%BD%20%D0%9F%D0%B5%D1%82%D1%80%D0%BE%D0%B2%2F%3F%23%26?ref=list', 'Иван Петров/?#&');
    }

    public function testUrlTemplateWithoutPlaceholderIsStatic(): void
    {
        $this->assertLink($this->render('x', Format::url('/static')), '/static', 'x');
    }

    public function testUrlTemplateCannotBeUnsafe(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unsafe URL "javascript:{value}"');
        Format::url('javascript:{value}');
    }

    public function testUrlTemplateCannotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Format::url('');
    }

    public function testUrlClosureReceivesValueAndRow(): void
    {
        $row = new Item(9, 'name');
        $formatter = Format::url(static fn (mixed $value, mixed $item): string => '/custom/'.Item::of($item)->id.'/'.(\is_string($value) ? $value : ''));

        $this->assertLink($this->render('abc', $formatter, $row, true), '/custom/9/abc', 'abc');
    }

    public function testUrlClosureReturningNullOrUnsafeRendersPlainText(): void
    {
        self::assertSame('x', $this->render('x', Format::url(static fn (): ?string => null)));
        self::assertSame('x', $this->render('x', Format::url(static fn (): string => 'javascript:alert(1)')));
        self::assertSame('x', $this->render('x', Format::url(static fn (): string => '  ')));
    }

    public function testUrlClosureMustReturnAString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must return a string or null');
        $this->render('x', Format::url(static fn (): int => 1));
    }

    public function testValueIsTheUrl(): void
    {
        $this->assertLink($this->render('https://example.com/?a=1&b=2', Format::linkValue()), 'https://example.com/?a=1&b=2', 'https://example.com/?a=1&b=2');
        $this->assertLink($this->render('/relative', LinkFormatter::value()), '/relative', '/relative');
        self::assertStringContainsString('href="https://example.com/?a=1&amp;b=2"', $this->render('https://example.com/?a=1&b=2', Format::linkValue()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'javascript upper case' => ['JAVASCRIPT:alert(1)'];
        yield 'javascript with control chars' => ["java\tscript:alert(1)"];
        yield 'data' => ['data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg=='];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'backslash host' => ['\\\\evil.example/x'];
    }

    #[DataProvider('unsafeUrls')]
    public function testUnsafeValueUrlRendersPlainText(string $url): void
    {
        $html = $this->render($url, Format::linkValue());

        self::assertCount(0, $this->crawler($html)->filter('a'));
        self::assertSame($url, $this->crawler($html)->filter('body')->text(normalizeWhitespace: false));
    }

    public function testEmail(): void
    {
        $this->assertLink($this->render('ivan@example.com', Format::email()), 'mailto:ivan@example.com', 'ivan@example.com');
        $this->assertLink($this->render('Иван+tag@пример.рф', Format::email()), 'mailto:%D0%98%D0%B2%D0%B0%D0%BD%2Btag@%D0%BF%D1%80%D0%B8%D0%BC%D0%B5%D1%80.%D1%80%D1%84', 'Иван+tag@пример.рф');
    }

    public function testEmailCannotInjectHeaders(): void
    {
        $html = $this->render('a@b.c?bcc=victim@x.y&body=hi', Format::email());

        // Two "@" -> not an email: plain text.
        self::assertCount(0, $this->crawler($html)->filter('a'));

        $html = $this->render('a@b.c?subject=x&body=y', Format::email());
        $this->assertLink($html, 'mailto:a@b.c%3Fsubject%3Dx%26body%3Dy', 'a@b.c?subject=x&body=y');
    }

    public function testInvalidEmailRendersPlainText(): void
    {
        self::assertSame('not an email', $this->render('not an email', Format::email()));
        self::assertSame('a b@c.d', $this->render('a b@c.d', Format::email()));
    }

    public function testTel(): void
    {
        $this->assertLink($this->render('+7 (495) 123-45-67', Format::tel()), 'tel:+74951234567', '+7 (495) 123-45-67');
        $this->assertLink($this->render('8 800 555 35 35', Format::tel()), 'tel:88005553535', '8 800 555 35 35');
        self::assertSame('нет', $this->render('нет', Format::tel()));
        self::assertSame('12', $this->render('12', Format::tel()));
    }

    public function testIntValue(): void
    {
        $this->assertLink($this->render(42, Format::url('/items/{value}')), '/items/42', '42');
    }

    public function testMarkupInputIsKeptAndUrlComesFromTheOriginalValue(): void
    {
        $url = 'https://example.com/a/very/long/path/to/the/page';
        $html = $this->render($url, [Format::truncate(20), Format::linkValue()]);

        $link = $this->assertLink($html, $url, 'https://example.com…');
        self::assertSame($url, $link->filter('span')->attr('title'));
    }

    public function testTextFormattersOnlyChangeTheVisibleText(): void
    {
        $html = $this->render('ivan', [Format::capitalize(), Format::url('https://github.com/{value}')]);

        $this->assertLink($html, 'https://github.com/ivan', 'Ivan');
    }

    public function testRequiresTwig(): void
    {
        $this->expectException(LogicException::class);
        Format::linkValue()->format('/x', $this->context('/x', withTwig: false));
    }

    public function testReturnsMarkup(): void
    {
        self::assertInstanceOf(Markup::class, $this->apply(Format::linkValue(), '/x'));
    }

    #[DataProvider('xssVectors')]
    public function testXssInLinkText(string $vector): void
    {
        $row = new Item(1, $vector);
        $html = $this->render($vector, Format::route('item_show', ['id' => Row::path('id')]), $row, true);

        $this->assertNoInjection($html);
        $this->assertLink($html, '/items/1', $vector);
    }

    #[DataProvider('xssVectors')]
    public function testXssInUrlTemplate(string $vector): void
    {
        $html = $this->render($vector, Format::url('/search?q={value}'));

        $this->assertNoInjection($html);
        $this->assertLink($html, '/search?q='.rawurlencode(trim($vector)), $vector);
    }

    #[DataProvider('xssVectors')]
    public function testXssInValueUrlAndLabels(string $vector): void
    {
        foreach ([Format::linkValue(), Format::email(), Format::tel(), Format::url('/x')->title($vector)->label($vector)->external()] as $formatter) {
            $html = $this->render($vector, $formatter);
            $this->assertNoInjection($html);
            self::assertStringContainsString(trim($vector), $this->crawler($html)->filter('body')->text(normalizeWhitespace: false));
        }
    }

    private function assertLink(string $html, string $href, string $text): Crawler
    {
        $link = $this->crawler($html)->filter('body > a');
        self::assertCount(1, $link, $html);
        self::assertSame($href, $link->attr('href'));
        self::assertSame($text, $link->text(normalizeWhitespace: false));

        return $link;
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Value;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\Html;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Markup;

final class HtmlTest extends TestCase
{
    public function testEscapeEscapesQuotesAndTags(): void
    {
        self::assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; &apos;', Html::escape('<script>alert("x")</script> & \''));
        self::assertSame('', Html::escape(null));
        self::assertSame('5', Html::escape(5));
    }

    public function testEscapePassesMarkupThrough(): void
    {
        self::assertSame('<b>ok</b>', Html::escape(new Markup('<b>ok</b>', 'UTF-8')));
    }

    public function testInvalidUtf8IsSubstituted(): void
    {
        self::assertStringContainsString("\u{FFFD}", Html::escape("a\xC3\x28b"));
    }

    public function testTextReturnsEscapedMarkup(): void
    {
        $markup = Html::text('<i>');
        self::assertSame('&lt;i&gt;', (string) $markup);
    }

    public function testAttributes(): void
    {
        self::assertSame(
            ' class="a b" data-x="&quot;&gt;&lt;svg onload=alert(1)&gt;" disabled',
            Html::attributes(['class' => ['a', '', 'b'], 'data-x' => '"><svg onload=alert(1)>', 'disabled' => true, 'hidden' => false, 'title' => null]),
        );
    }

    public function testUnsafeUrlAttributesAreDropped(): void
    {
        self::assertSame('', Html::attributes(['href' => 'javascript:alert(1)']));
        self::assertSame('', Html::attributes(['HREF' => " java\nscript:alert(1)", 'src' => 'data:text/html,x', 'formaction' => 'vbscript:x']));
        self::assertSame('', Html::attributes(['data-pr-href' => 'javascript:alert(1)', 'action' => '\\\\evil.example']));
        self::assertSame(' title="javascript:x"', Html::attributes(['title' => 'javascript:x']), 'only URL attributes are checked');
    }

    #[DataProvider('scriptAttributeNames')]
    public function testEventHandlerAttributesAreRejected(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        Html::attributes([$name => 'alert(1)']);
    }

    /** @return iterable<array{string}> */
    public static function scriptAttributeNames(): iterable
    {
        yield ['onclick'];
        yield ['ONLOAD'];
        yield ['onmouseover'];
        yield ['srcdoc'];
    }

    public function testSafeUrlAttributesAreKept(): void
    {
        self::assertSame(
            ' href="/admin?a=1&amp;b=2" src="https://example.com/x.png" action="mailto:a@example.com" data-pr-href="#top"',
            Html::attributes(['href' => '/admin?a=1&b=2', 'src' => 'https://example.com/x.png', 'action' => 'mailto:a@example.com', 'data-pr-href' => '#top']),
        );
    }

    public function testEmptyClassIsSkippedButOtherEmptyValuesAreKept(): void
    {
        self::assertSame(' alt=""', Html::attributes(['class' => '', 'alt' => '']));
        self::assertSame('', Html::attributes(['class' => ' ']));
        self::assertSame('', Html::attributes(['class' => ['', '']]));
    }

    #[DataProvider('invalidAttributeNames')]
    public function testInvalidAttributeNamesAreRejected(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        Html::attributes([$name => 'x']);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function invalidAttributeNames(): iterable
    {
        yield ['onclick="x" a'];
        yield ['a b'];
        yield ['"x'];
        yield ['x>'];
        yield [''];
    }

    public function testTag(): void
    {
        self::assertSame('<a href="/x?a=1&amp;b=2">&lt;b&gt;</a>', (string) Html::tag('a', ['href' => '/x?a=1&b=2'], '<b>'));
        self::assertSame('<img src="/i.png">', (string) Html::tag('img', ['src' => '/i.png'], null, true));
        self::assertSame('<span><b>trusted</b></span>', (string) Html::tag('span', [], new Markup('<b>trusted</b>', 'UTF-8')));
    }

    public function testTagNameIsValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Html::tag('script onload=x');
    }

    #[DataProvider('urls')]
    public function testSafeUrl(?string $url, ?string $expected): void
    {
        self::assertSame($expected, Html::safeUrl($url));
    }

    /**
     * @return iterable<array{?string, ?string}>
     */
    public static function urls(): iterable
    {
        yield 'relative' => ['/items/1', '/items/1'];
        yield 'query only' => ['?page=2', '?page=2'];
        yield 'fragment' => ['#top', '#top'];
        yield 'https' => ['https://example.com/a', 'https://example.com/a'];
        yield 'mailto' => ['mailto:a@b.c', 'mailto:a@b.c'];
        yield 'tel' => ['tel:+7000', 'tel:+7000'];
        yield 'javascript' => ['javascript:alert(1)', null];
        yield 'javascript mixed case' => ['JaVaScRiPt:alert(1)', null];
        yield 'javascript with whitespace' => [" \tjava\nscript:alert(1)", null];
        yield 'javascript with control chars' => ["java\x00script:alert(1)", null];
        yield 'data' => ['data:text/html;base64,PHNjcmlwdD4=', null];
        yield 'vbscript' => ['vbscript:x', null];
        yield 'backslash' => ['\\\\evil.com', null];
        yield 'protocol relative' => ['//evil.com/x', '//evil.com/x'];
        yield 'slash backslash' => ['/\\evil.com/x', null];
        yield 'backslash slash' => ['\\/evil.com/x', null];
        yield 'slash tab slash' => ["/\t/evil.com/x", null];
        yield 'slash newline slash' => ["/\n/evil.com/x", null];
        yield 'relative with backslash later' => ['/files\\a.txt', '/files\\a.txt'];
        yield 'empty' => ['', null];
        yield 'null' => [null, null];
    }

    public function testJsonEscapesHtmlSensitiveCharacters(): void
    {
        $json = Html::json(['a' => '</script><b>&\'"', 'u' => 'Привет']);
        self::assertStringNotContainsString('<', $json);
        self::assertStringNotContainsString('>', $json);
        self::assertStringNotContainsString('&', $json);
        self::assertStringNotContainsString("'", $json);
        self::assertStringContainsString('Привет', $json);
        self::assertSame(['a' => '</script><b>&\'"', 'u' => 'Привет'], json_decode($json, true));
    }
}

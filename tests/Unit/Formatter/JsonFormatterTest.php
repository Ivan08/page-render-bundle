<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\Format;
use PageRender\Formatter\JsonFormatter;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Priority;
use PageRender\Tests\Fixtures\Model\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Markup;

final class JsonFormatterTest extends FormatterTestCase
{
    public function testPrettyJsonInPre(): void
    {
        $html = $this->render(['name' => 'Иван', 'path' => '/a/b', 'n' => [1, 2]], new JsonFormatter());
        $pre = $this->crawler($html)->filter('body > pre');

        self::assertCount(1, $pre);
        self::assertSame('0', $pre->attr('tabindex'));
        self::assertSame(['name' => 'Иван', 'path' => '/a/b', 'n' => [1, 2]], json_decode($pre->text(normalizeWhitespace: false), true, 512, \JSON_THROW_ON_ERROR));
        self::assertStringContainsString("\n    \"name\": \"Иван\"", $pre->text(normalizeWhitespace: false));
    }

    public function testCompactJson(): void
    {
        $html = $this->render(['a' => 1], Format::json(false));

        self::assertSame('{"a":1}', $this->crawler($html)->filter('pre')->text(normalizeWhitespace: false));
    }

    public function testJsonStringIsReformatted(): void
    {
        $html = $this->render('{"a":{"b":true}}', Format::json());

        self::assertSame("{\n    \"a\": {\n        \"b\": true\n    }\n}", $this->crawler($html)->filter('pre')->text(normalizeWhitespace: false));
    }

    public function testScalarsAndEnums(): void
    {
        self::assertSame('"text"', $this->crawler($this->render('text', Format::json()))->filter('pre')->text());
        self::assertSame('42', $this->crawler($this->render(42, Format::json()))->filter('pre')->text());
        self::assertSame('"draft"', $this->crawler($this->render(Status::Draft, Format::json()))->filter('pre')->text());
        self::assertSame('{"s":"draft"}', $this->crawler($this->render(['s' => Status::Draft], Format::json(false)))->filter('pre')->text());
    }

    public function testJsonSerializable(): void
    {
        $value = new class implements \JsonSerializable {
            public function jsonSerialize(): mixed
            {
                return ['x' => 1];
            }
        };

        self::assertSame('{"x":1}', $this->crawler($this->render($value, Format::json(false)))->filter('pre')->text());
    }

    public function testPassThrough(): void
    {
        $markup = new Markup('<b>x</b>', 'UTF-8');
        $item = new Item(1, 'x');

        self::assertNull($this->apply(Format::json(), null));
        self::assertSame($markup, $this->apply(Format::json(), $markup));
        // Arbitrary objects are not dumped (private data, "{}" for entities).
        self::assertSame($item, $this->apply(Format::json(), $item));
        self::assertSame(Priority::Low, $this->apply(Format::json(), Priority::Low));
    }

    public function testEncodingErrorsAreReported(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('JsonFormatter cannot encode the value');
        $this->render(['bad' => "\xB1\x31"], Format::json());
    }

    #[DataProvider('xssVectors')]
    public function testXss(string $vector): void
    {
        $html = $this->render([$vector => $vector], Format::json());

        $this->assertNoInjection($html);
        $pre = $this->crawler($html)->filter('body > pre');
        self::assertCount(1, $pre);
        self::assertSame([$vector => $vector], json_decode($pre->text(normalizeWhitespace: false), true, 512, \JSON_THROW_ON_ERROR));
    }

    public function testClosingPreCannotBeInjected(): void
    {
        $html = $this->render(['x' => '</pre><script>alert(1)</script>'], Format::json());

        $this->assertNoInjection($html);
        self::assertCount(1, $this->crawler($html)->filter('pre'));
    }
}

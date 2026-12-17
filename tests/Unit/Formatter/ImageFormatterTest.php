<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Formatter\Format;
use PageRender\Formatter\ImageFormatter;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class ImageFormatterTest extends FormatterTestCase
{
    #[PinnedTheme(Theme::TailAdmin)]
    public function testValueIsTheUrl(): void
    {
        $img = $this->assertImage($this->render('https://cdn.example.com/a.png', new ImageFormatter()), 'https://cdn.example.com/a.png');

        self::assertSame('', $img->attr('alt'));
        self::assertSame('lazy', $img->attr('loading'));
        self::assertSame('async', $img->attr('decoding'));
        self::assertNull($img->attr('width'));
        self::assertNull($img->attr('height'));
        self::assertStringContainsString('object-cover', (string) $img->attr('class'));
    }

    public function testUrlTemplateKeepsSlashesAndEncodesSegments(): void
    {
        $img = $this->assertImage($this->render('2024/01/фото 1.png', Format::image('/uploads/{value}', 40, 30, 'Фото')), '/uploads/2024/01/%D1%84%D0%BE%D1%82%D0%BE%201.png');

        self::assertSame('40', $img->attr('width'));
        self::assertSame('30', $img->attr('height'));
        self::assertSame('Фото', $img->attr('alt'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dotSegments(): iterable
    {
        yield 'parent' => ['../../logout'];
        yield 'bare parent' => ['..'];
        yield 'current' => ['./x.png'];
        yield 'inner' => ['a/../../b'];
        yield 'trailing' => ['a/..'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dotSegments')]
    public function testDotSegmentsCannotLeaveTheTemplatePath(string $value): void
    {
        $html = $this->render($value, Format::image('/uploads/avatars/{value}'));
        self::assertStringNotContainsString('<img', $html);
    }

    public function testLeadingSlashCannotMakeTheUrlProtocolRelative(): void
    {
        self::assertStringNotContainsString('<img', $this->render('/evil.example/x.png', Format::image('/{value}')));
        self::assertStringNotContainsString('<img', $this->render('//evil.example/x.png', Format::image('{value}?w=40')));
        // percent-encoded dots in the value are encoded again and stay inside the path
        $this->assertImage($this->render('%2e%2e/x', Format::image('/u/{value}')), '/u/%252e%252e/x');
    }

    public function testValueCannotChangeTheSchemeThroughTheTemplate(): void
    {
        $this->assertImage($this->render('javascript:alert(1)', Format::image('/img/{value}')), '/img/javascript%3Aalert%281%29');
    }

    public function testClosureResolversReceiveValueAndRow(): void
    {
        $row = new Item(5, 'Иван');
        $formatter = Format::image(
            static fn (mixed $file, mixed $item): string => '/avatars/'.Item::of($item)->id.'/'.(\is_string($file) ? $file : ''),
            alt: static fn (mixed $file, mixed $item): string => 'Аватар '.Item::of($item)->name,
        );

        $img = $this->assertImage($this->render('a.png', $formatter, $row, true), '/avatars/5/a.png');
        self::assertSame('Аватар Иван', $img->attr('alt'));
    }

    public function testTranslatableAlt(): void
    {
        $img = $this->assertImage($this->render('/a.png', Format::image(alt: new TranslatableMessage('status.draft'))), '/a.png');

        self::assertSame('Черновик', $img->attr('alt'));
    }

    public function testCssClass(): void
    {
        $formatter = Format::image()->cssClass('size-10 rounded-full');
        $img = $this->assertImage($this->render('/a.png', $formatter), '/a.png');

        self::assertSame('size-10 rounded-full', $img->attr('class'));
        self::assertSame('size-10 rounded-full', $formatter->cssClass);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data svg' => ['data:image/svg+xml,<svg onload=alert(1)>'];
        yield 'data png' => ['data:image/png;base64,iVBORw0KGgo='];
        yield 'mailto' => ['mailto:a@b.c'];
        yield 'empty' => ['  '];
    }

    #[DataProvider('unsafeUrls')]
    public function testUnsafeUrlsRenderPlainText(string $url): void
    {
        $html = $this->render($url, Format::image());

        self::assertCount(0, $this->crawler($html)->filter('img'));
        $this->assertNoInjection($html);
    }

    public function testUnsafeClosureUrlRendersPlainText(): void
    {
        self::assertSame('a.png', $this->render('a.png', Format::image(static fn (): string => 'javascript:alert(1)')));
        self::assertSame('a.png', $this->render('a.png', Format::image(static fn (): ?string => null)));
    }

    public function testClosureMustReturnAString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('URL callback must return a string or null');
        $this->render('a.png', Format::image(static fn (): int => 1));
    }

    public function testAltClosureMustReturnAString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('alt callback');
        $this->render('a.png', Format::image(alt: static fn (): int => 1));
    }

    public function testInvalidConfiguration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('width must be a positive number');
        Format::image(width: 0);
    }

    public function testUnsafeTemplateIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ImageFormatter('data:{value}');
    }

    public function testPassThrough(): void
    {
        $markup = new Markup('<img src="/x">', 'UTF-8');

        self::assertNull($this->apply(Format::image(), null));
        self::assertSame($markup, $this->apply(Format::image(), $markup));
        self::assertSame('—', $this->render(null, Format::image()));
        self::assertSame(['a.png'], $this->apply(Format::image(), ['a.png']));
    }

    public function testRequiresTwig(): void
    {
        $this->expectException(LogicException::class);
        Format::image()->format('/a.png', $this->context('/a.png', withTwig: false));
    }

    #[DataProvider('xssVectors')]
    public function testXss(string $vector): void
    {
        $row = new Item(1, $vector);
        foreach ([Format::image(), Format::image('/img/{value}', alt: $vector), Format::image('/x.png', alt: static fn (mixed $v, mixed $i): string => Item::of($i)->name)->cssClass($vector)] as $formatter) {
            $html = $this->render($vector, $formatter, $row, true);
            $this->assertNoInjection($html);
            foreach ($this->crawler($html)->filter('img') as $img) {
                \assert($img instanceof \DOMElement);
                self::assertSame(['src', 'alt', 'loading', 'decoding', 'class'], array_values(array_map(static fn (\DOMAttr $a): string => $a->name, iterator_to_array($img->attributes ?? []))));
            }
        }
    }

    private function assertImage(string $html, string $src): Crawler
    {
        $img = $this->crawler($html)->filter('body > img');
        self::assertCount(1, $img, $html);
        self::assertSame($src, $img->attr('src'));

        return $img;
    }
}

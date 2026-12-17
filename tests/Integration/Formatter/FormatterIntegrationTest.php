<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Formatter;

use PageRender\Action\Variant;
use PageRender\Formatter\Format;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\KernelTestCase;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use PageRender\Value\Row;
use PageRender\Value\ValueRenderer;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * Formatters through the real bundle: page_render_value()/page_render_path(), router, translator (locale ru),
 * Twig timezone Europe/Moscow, strict_variables, bundle templates.
 */
final class FormatterIntegrationTest extends KernelTestCase
{
    private const string VALUE = '{{ page_render_value(value, formatters, row) }}';
    private const string PATH = '{{ page_render_path(row, path, formatters) }}';

    public function testDateUsesTwigTimezoneAndConfiguredFormat(): void
    {
        $this->bootKernel();
        $date = new \DateTimeImmutable('2026-12-15 21:30:00', new \DateTimeZone('UTC'));

        self::assertSame('16.12.2026 00:30', $this->renderString(self::VALUE, ['value' => $date, 'formatters' => [Format::date()], 'row' => null]));
        self::assertSame('16.12.2026', $this->renderString(self::VALUE, ['value' => $date, 'formatters' => Format::date('d.m.Y'), 'row' => null]));
        self::assertSame('21:30', $this->renderString(self::VALUE, ['value' => $date, 'formatters' => Format::date('H:i', 'UTC'), 'row' => null]));
    }

    public function testConfiguredDateFormatAndEmptyValue(): void
    {
        $this->bootKernel(['date_format' => 'Y-m-d', 'empty_value' => 'n/a']);
        $date = new \DateTimeImmutable('2026-12-15 10:00:00', new \DateTimeZone('UTC'));

        self::assertSame('2026-12-15', $this->renderString(self::VALUE, ['value' => $date, 'formatters' => Format::date(), 'row' => null]));
        self::assertSame('n/a', $this->renderString(self::VALUE, ['value' => null, 'formatters' => Format::date(), 'row' => null]));
        self::assertSame('n/a', $this->renderString(self::VALUE, ['value' => [], 'formatters' => Format::badges(), 'row' => null]));
    }

    public function testRouteLinkWithRowPath(): void
    {
        $this->bootKernel();
        $this->pushRequest('/');
        $row = new Item(7, '<script>alert(1)</script>', status: Status::Published);

        $html = $this->renderString(self::PATH, ['row' => $row, 'path' => 'name', 'formatters' => [Format::route('test_formatter_item', ['id' => Row::path('id')])]]);
        $link = $this->crawler($html)->filter('a');
        self::assertCount(1, $link);
        self::assertSame('/formatter/items/7', $link->attr('href'));
        self::assertSame('<script>alert(1)</script>', $link->text());
        self::assertCount(0, $this->crawler($html)->filter('script'));

        $html = $this->renderString(self::PATH, ['row' => $row, 'path' => 'status', 'formatters' => [Format::enumLabel(['Published' => 'Опубликовано']), Format::route('test_formatter_status', ['status' => Row::path('status')])]]);
        $link = $this->crawler($html)->filter('a');
        self::assertSame('/formatter/statuses/published', $link->attr('href'));
        self::assertSame('Опубликовано', $link->text());
    }

    public function testRouteParamNullRendersPlainText(): void
    {
        $this->bootKernel();
        $this->pushRequest('/');
        $row = new Item(1, 'Без родителя');

        $html = $this->renderString(self::PATH, ['row' => $row, 'path' => 'name', 'formatters' => [Format::route('test_formatter_item', ['id' => Row::path('parent.id')])]]);

        self::assertSame('Без родителя', $html);
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testExternalLinkHintIsTranslated(): void
    {
        $this->bootKernel();

        $html = $this->renderString(self::VALUE, ['value' => 'https://example.com', 'formatters' => [Format::linkValue()->external()], 'row' => null]);
        self::assertSame(' (откроется в новой вкладке)', $this->crawler($html)->filter('a .sr-only')->text(normalizeWhitespace: false));

        $translator = $this->service('translator');
        self::assertInstanceOf(LocaleAwareInterface::class, $translator);
        $translator->setLocale('en');
        $html = $this->renderString(self::VALUE, ['value' => 'https://example.com', 'formatters' => [Format::linkValue()->external()], 'row' => null]);
        self::assertSame(' (opens in a new tab)', $this->crawler($html)->filter('a .sr-only')->text(normalizeWhitespace: false));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testBooleanLabelsComeFromTheBundleTranslations(): void
    {
        $this->bootKernel();

        $html = $this->renderString(self::VALUE, ['value' => true, 'formatters' => [Format::booleanBadge()], 'row' => null]);
        $badge = $this->crawler($html)->filter('span');
        self::assertSame('Да', $badge->text());
        self::assertStringContainsString('bg-success-50', (string) $badge->attr('class'));
        self::assertSame('Нет', $this->renderString(self::VALUE, ['value' => false, 'formatters' => [Format::boolean()], 'row' => null]));
    }

    public function testTranslatableLabels(): void
    {
        $this->bootKernel();

        $html = $this->renderString(self::VALUE, ['value' => Status::Draft, 'formatters' => [Format::badge(['draft' => Variant::Warning], ['draft' => new TranslatableMessage('value.no', [], ValueRenderer::TRANSLATION_DOMAIN)])], 'row' => null]);

        self::assertSame('Нет', $this->crawler($html)->filter('span')->text());
    }

    public function testApplicationTemplate(): void
    {
        $this->bootKernel();
        $row = new Item(3, 'x');

        $html = $this->renderString(self::PATH, ['row' => $row, 'path' => 'name', 'formatters' => [Format::template('formatter/cell.html.twig', ['extra' => '"><svg onload=alert(1)>'])]]);
        $cell = $this->crawler($html)->filter('span.app-cell');

        self::assertCount(1, $cell);
        self::assertSame('3', $cell->attr('data-id'));
        self::assertSame('"><svg onload=alert(1)>', $cell->attr('data-extra'));
        self::assertCount(0, $this->crawler($html)->filter('svg'));
    }

    public function testHtmlFormattersRenderWithStrictVariables(): void
    {
        $this->bootKernel();
        $row = new Item(1, 'x', tags: ['php', '<b>symfony</b>']);

        $html = $this->renderString(self::PATH, ['row' => $row, 'path' => 'tags', 'formatters' => [Format::badges(['php' => 'info'])]]);
        self::assertCount(2, $this->crawler($html)->filter('span > span'));

        $html = $this->renderString(self::VALUE, ['value' => ['a' => ['b' => 1]], 'formatters' => [Format::keyValue()], 'row' => null]);
        self::assertCount(2, $this->crawler($html)->filter('dl'));

        $html = $this->renderString(self::VALUE, ['value' => ['a' => '</pre><script>alert(1)</script>'], 'formatters' => [Format::json()], 'row' => null]);
        self::assertCount(1, $this->crawler($html)->filter('pre'));
        self::assertCount(0, $this->crawler($html)->filter('script'));

        $html = $this->renderString(self::VALUE, ['value' => 'a.png', 'formatters' => [Format::image('/media/{value}', 32, 32)], 'row' => null]);
        self::assertSame('/media/a.png', $this->crawler($html)->filter('img')->attr('src'));

        $html = $this->renderString(self::VALUE, ['value' => str_repeat('я', 60), 'formatters' => [Format::truncate(10)], 'row' => null]);
        self::assertSame(str_repeat('я', 9).'…', $this->crawler($html)->filter('span[title]')->text());
    }

    public function testUnsafeUrlsInRealPipeline(): void
    {
        $this->bootKernel();

        foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>'] as $url) {
            $html = $this->renderString(self::VALUE, ['value' => $url, 'formatters' => [Format::linkValue()], 'row' => null]);
            self::assertCount(0, $this->crawler($html)->filter('a'));
            self::assertCount(0, $this->crawler($html)->filter('script'));

            $html = $this->renderString(self::VALUE, ['value' => $url, 'formatters' => [Format::image()], 'row' => null]);
            self::assertCount(0, $this->crawler($html)->filter('img'));
        }
    }
}

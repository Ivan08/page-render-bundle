<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Action\Variant;
use PageRender\Formatter\Format;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\PinnedTheme;
use PageRender\Tests\Unit\Formatter\Fixture\LabeledStatus;
use PageRender\Theme\Theme;
use PageRender\Value\Row;

/**
 * Formatters composed the way columns and details rows use them.
 */
final class ChainingTest extends FormatterTestCase
{
    #[PinnedTheme(Theme::TailAdmin)]
    public function testTruncateThenBadge(): void
    {
        $html = $this->render(Status::Published, [Format::truncate(4), Format::badge([Status::Published->value => Variant::Success])]);
        $badge = $this->crawler($html)->filter('body > span');

        self::assertSame('pub…', $badge->text());
        self::assertStringContainsString('bg-success-50', (string) $badge->attr('class'));
        self::assertSame('published', $badge->filter('span[title]')->attr('title'));
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testEnumLabelThenBadgeKeepsTheVariantOfTheEnum(): void
    {
        $html = $this->render(LabeledStatus::Active, [Format::enumLabel(), Format::badge(['active' => Variant::Success])]);
        $badge = $this->crawler($html)->filter('body > span');

        self::assertSame('Активен', $badge->text());
        self::assertStringContainsString('bg-success-50', (string) $badge->attr('class'));
    }

    public function testDateThenLink(): void
    {
        $row = new Item(12, 'x', createdAt: new \DateTimeImmutable('2026-12-15 21:30:00', new \DateTimeZone('UTC')));
        $html = $this->renderer()->renderPath($row, 'createdAt', [Format::date('d.m.Y'), Format::route('item_show', ['id' => Row::path('id')])], $this->twig());
        $link = $this->crawler((string) $html)->filter('body > a');

        // 21:30 UTC is already 16.12 in Moscow
        self::assertSame('16.12.2026', $link->text());
        self::assertSame('/items/12', $link->attr('href'));
    }

    public function testCapitalizeThenTruncateThenLink(): void
    {
        $html = $this->render('щука-рыба-длинное-имя', [Format::capitalize(), Format::truncate(8), Format::url('/fish/{value}')]);
        $link = $this->crawler($html)->filter('body > a');

        self::assertSame('Щука-ры…', $link->text());
        self::assertSame('Щука-рыба-длинное-имя', $link->filter('span')->attr('title'));
        self::assertSame('/fish/'.rawurlencode('щука-рыба-длинное-имя'), $link->attr('href'));
    }

    public function testChainAsListItemFormatter(): void
    {
        $html = $this->render(['ru', 'en'], Format::list(Format::chain(Format::capitalize(), Format::badge(['ru' => Variant::Info]), Format::url('https://{value}.example.com/'))));
        $links = $this->crawler($html)->filter('a');

        self::assertCount(2, $links);
        self::assertSame('https://ru.example.com/', $links->eq(0)->attr('href'));
        self::assertSame('Ru', trim($links->eq(0)->text()));
        self::assertCount(1, $links->eq(0)->filter('span'), 'badge inside the link');
        self::assertSame('https://en.example.com/', $links->eq(1)->attr('href'));
    }

    public function testEmptyChainIsRejected(): void
    {
        $this->expectException(\PageRender\Exception\InvalidArgumentException::class);
        Format::chain();
    }

    public function testNumberThenDefault(): void
    {
        self::assertSame('Нет данных', $this->render(null, [Format::number(2), Format::default('Нет данных')]));
        self::assertSame('1,50', $this->render(1.5, [Format::number(2), Format::default('Нет данных')]));
    }

    public function testListOfEnumLabelsThenDefault(): void
    {
        $formatters = [Format::list(Format::enumLabel(['Draft' => 'Черновик'])), Format::default('Нет статусов')];

        self::assertSame('Черновик, published', $this->render([Status::Draft, Status::Published], $formatters));
        self::assertSame('Нет статусов', $this->render([], $formatters));
    }

    public function testBooleanThenCapitalize(): void
    {
        self::assertSame('Включён', $this->render(true, [Format::boolean('включён'), Format::capitalize()]));
    }

    public function testTextFormattersLeaveHtmlUntouched(): void
    {
        $badge = $this->render('x', [Format::badge(), Format::capitalize(), Format::date(), Format::number(), Format::boolean(), Format::enumLabel(), Format::truncate(2), Format::default('d')]);

        self::assertSame($this->render('x', Format::badge()), $badge);
    }

    public function testCallbackExtractionThenEmail(): void
    {
        $row = new Item(1, 'x', 'ivan@example.com');
        $html = $this->renderer()->renderPath($row, static fn (mixed $item): Item => Item::of($item), [Format::callback(static fn (mixed $item): ?string => Item::of($item)->email), Format::email()], $this->twig());
        $link = $this->crawler((string) $html)->filter('a');

        // The original value is an object: the URL comes from the incoming value.
        self::assertSame('mailto:ivan@example.com', $link->attr('href'));
    }
}

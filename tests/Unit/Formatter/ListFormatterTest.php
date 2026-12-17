<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Action\Variant;
use PageRender\Formatter\Format;
use PageRender\Formatter\ListFormatter;
use PageRender\Tests\Fixtures\Model\Priority;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\PinnedTheme;
use PageRender\Tests\Unit\Formatter\Fixture\LabeledStatus;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Markup;

final class ListFormatterTest extends FormatterTestCase
{
    public function testJoinsEscapedItems(): void
    {
        $result = $this->apply(new ListFormatter(), ['a', '<b>', 3]);

        self::assertInstanceOf(Markup::class, $result);
        self::assertSame('a, &lt;b&gt;, 3', (string) $result);
    }

    public function testSeparatorIsEscaped(): void
    {
        self::assertSame('a &lt;br&gt; b', (string) $this->apply(Format::list(separator: ' <br> '), ['a', 'b']));
    }

    public function testItemFormatter(): void
    {
        $result = $this->apply(Format::list(Format::enumLabel(['Draft' => 'Черновик']), ' / '), [Status::Draft, Status::Published, LabeledStatus::Active]);

        self::assertSame('Черновик / published / Активен', (string) $result);
    }

    public function testItemFormattersGetAPerItemContext(): void
    {
        $row = new \stdClass();
        $seen = [];
        $formatter = Format::list(Format::callback(static function (mixed $value, \PageRender\Formatter\FormatContext $context) use (&$seen): mixed {
            $seen[] = [$context->original, $context->row];

            return $value;
        }));

        $this->apply($formatter, ['a', 'b'], $row, true);

        self::assertSame([['a', $row], ['b', $row]], $seen);
    }

    public function testItemsOfAnyIterable(): void
    {
        $generator = (static function (): \Generator {
            yield 'x' => 'один';
            yield 'x' => 'два'; // duplicate keys are not lost
        })();

        self::assertSame('один, два', (string) $this->apply(Format::list(), $generator));
        self::assertSame('Low, High', (string) $this->apply(Format::list(), new \ArrayIterator([Priority::Low, Priority::High])));
    }

    public function testNullItemsAreSkipped(): void
    {
        self::assertSame('a, b', (string) $this->apply(Format::list(), ['a', null, 'b']));
        self::assertSame('a, нет, b', (string) $this->apply(Format::list(Format::default('нет')), ['a', null, 'b']));
    }

    public function testEmptyIterableGivesNull(): void
    {
        self::assertNull($this->apply(Format::list(), []));
        self::assertNull($this->apply(Format::list(), [null]));
        self::assertSame('—', $this->render([], Format::list()));
        self::assertSame('Нет тегов', $this->render([], [Format::list(), Format::default('Нет тегов')]));
    }

    public function testNonIterablesArePassedThrough(): void
    {
        $markup = new Markup('<b>x</b>', 'UTF-8');

        self::assertSame('a, b', $this->apply(Format::list(), 'a, b'));
        self::assertSame($markup, $this->apply(Format::list(), $markup));
        self::assertNull($this->apply(Format::list(), null));
    }

    public function testListOfLinksUsesEachItemAsUrlSource(): void
    {
        $html = $this->render(['ivan', 'петр'], Format::list(Format::url('https://example.com/u/{value}')));
        $links = $this->crawler($html)->filter('a');

        self::assertCount(2, $links);
        self::assertSame('https://example.com/u/ivan', $links->eq(0)->attr('href'));
        self::assertSame('https://example.com/u/%D0%BF%D0%B5%D1%82%D1%80', $links->eq(1)->attr('href'));
        self::assertSame('ivan, петр', $this->crawler($html)->filter('body')->text());
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testBadges(): void
    {
        $html = $this->render(['php', 'symfony', Status::Draft], Format::badges(['php' => Variant::Info, 'draft' => Variant::Warning], ['symfony' => 'Symfony']));
        $group = $this->crawler($html)->filter('body > span');

        self::assertCount(1, $group);
        self::assertStringContainsString('flex-wrap', (string) $group->attr('class'));
        $badges = $group->children('span');
        self::assertCount(3, $badges);
        self::assertSame(['php', 'Symfony', 'draft'], $badges->each(static fn ($b): string => $b->text()));
        self::assertStringContainsString('bg-blue-light-50', (string) $badges->eq(0)->attr('class'));
        self::assertStringContainsString('bg-gray-100', (string) $badges->eq(1)->attr('class'));
        self::assertStringContainsString('bg-warning-50', (string) $badges->eq(2)->attr('class'));
        self::assertTrue(ListFormatter::badges()->badgeList);
        self::assertFalse(Format::list()->badgeList);
    }

    public function testBadgesOfEmptyListGiveTheEmptyValue(): void
    {
        self::assertSame('—', $this->render([], Format::badges()));
    }

    #[DataProvider('xssVectors')]
    public function testXss(string $vector): void
    {
        foreach ([Format::list(separator: $vector), Format::badges([$vector => Variant::Danger], ['x' => $vector])] as $formatter) {
            $html = $this->render([$vector, 'x', $vector], $formatter);
            $this->assertNoInjection($html);
            self::assertStringContainsString($vector, $this->crawler($html)->filter('body')->text(normalizeWhitespace: false));
        }
    }
}

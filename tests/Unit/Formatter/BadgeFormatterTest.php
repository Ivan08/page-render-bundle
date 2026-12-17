<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Action\Variant;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Formatter\BadgeFormatter;
use PageRender\Formatter\Format;
use PageRender\Tests\Fixtures\Model\Priority;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Tests\PinnedTheme;
use PageRender\Tests\Unit\Formatter\Fixture\LabeledStatus;
use PageRender\Tests\Unit\Formatter\Fixture\Level;
use PageRender\Tests\Unit\Formatter\Fixture\TranslatableColor;
use PageRender\Theme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

#[PinnedTheme(Theme::TailAdmin)]
final class BadgeFormatterTest extends FormatterTestCase
{
    /** Distinctive classes of the variants in components/_theme.html.twig. */
    private const array VARIANT_CLASSES = [
        'primary' => 'bg-brand-50',
        'secondary' => 'bg-gray-100',
        'success' => 'bg-success-50',
        'danger' => 'bg-error-50',
        'warning' => 'bg-warning-50',
        'info' => 'bg-blue-light-50',
    ];

    public function testStringKeys(): void
    {
        $formatter = Format::badge(['active' => Variant::Success, 'blocked' => 'danger']);

        $this->assertBadge($this->render('active', $formatter), 'active', 'success');
        $this->assertBadge($this->render('blocked', $formatter), 'blocked', 'danger');
        $this->assertBadge($this->render('unknown', $formatter), 'unknown', 'secondary');
    }

    public function testUnknownValuesGetTheDefaultVariant(): void
    {
        $this->assertBadge($this->render('x', Format::badge([], [], Variant::Info)), 'x', 'info');
        $this->assertBadge($this->render('x', new BadgeFormatter(default: 'warning')), 'x', 'warning');
    }

    public function testIntKeys(): void
    {
        $formatter = Format::badge([1 => Variant::Success, 2 => Variant::Danger]);

        $this->assertBadge($this->render(2, $formatter), '2', 'danger');
        $this->assertBadge($this->render('1', $formatter), '1', 'success');
    }

    public function testBackedEnumByValueOrCaseName(): void
    {
        $formatter = Format::badge([Status::Published->value => Variant::Success, 'Archived' => Variant::Danger]);

        $this->assertBadge($this->render(Status::Published, $formatter), 'published', 'success');
        $this->assertBadge($this->render(Status::Archived, $formatter), 'archived', 'danger');
        $this->assertBadge($this->render(Status::Draft, $formatter), 'draft', 'secondary');
    }

    public function testIntBackedEnum(): void
    {
        $formatter = Format::badge([Level::High->value => Variant::Danger]);

        $this->assertBadge($this->render(Level::High, $formatter), 'Высокий', 'danger');
        $this->assertBadge($this->render(Level::Low, $formatter), 'Низкий', 'secondary');
    }

    public function testPureEnumByCaseName(): void
    {
        $formatter = Format::badge(['High' => Variant::Warning], ['Low' => 'Низкий']);

        $this->assertBadge($this->render(Priority::High, $formatter), 'High', 'warning');
        $this->assertBadge($this->render(Priority::Low, $formatter), 'Низкий', 'secondary');
    }

    public function testBooleanKeys(): void
    {
        $formatter = Format::badge([true => Variant::Success, false => Variant::Danger]);
        $this->assertBadge($this->render(true, $formatter), 'Да', 'success');
        $this->assertBadge($this->render(false, $formatter), 'Нет', 'danger');

        $named = Format::badge(['true' => Variant::Info, 'false' => Variant::Warning]);
        $this->assertBadge($this->render(true, $named), 'Да', 'info');
        $this->assertBadge($this->render(false, $named), 'Нет', 'warning');
    }

    public function testBooleanBadge(): void
    {
        $this->assertBadge($this->render(true, Format::booleanBadge()), 'Да', 'success');
        $this->assertBadge($this->render(false, Format::booleanBadge()), 'Нет', 'secondary');

        $custom = Format::booleanBadge('Активен', new TranslatableMessage('yes.custom'), Variant::Primary, Variant::Danger);
        $this->assertBadge($this->render(true, $custom), 'Активен', 'primary');
        $this->assertBadge($this->render(false, $custom), 'Включено', 'danger');

        self::assertSame('—', $this->render(null, BadgeFormatter::boolean()));
    }

    public function testLabelsMap(): void
    {
        $formatter = Format::badge(['draft' => Variant::Warning], ['draft' => 'Черновик', 'published' => new TranslatableMessage('status.draft')]);

        $this->assertBadge($this->render(Status::Draft, $formatter), 'Черновик', 'warning');
        $this->assertBadge($this->render('draft', $formatter), 'Черновик', 'warning');
        $this->assertBadge($this->render(Status::Published, $formatter), 'Черновик', 'secondary');
    }

    public function testEnumLabels(): void
    {
        $formatter = Format::badge(['active' => Variant::Success, 'Red' => Variant::Danger]);

        // label() method
        $this->assertBadge($this->render(LabeledStatus::Active, $formatter), 'Активен', 'success');
        // TranslatableInterface enum is translated (and wins over label())
        $this->assertBadge($this->render(TranslatableColor::Red, $formatter), 'Красный', 'danger');
        // label() output is escaped
        $html = $this->render(LabeledStatus::Blocked, $formatter);
        self::assertStringContainsString('Заблокирован &lt;b&gt;', $html);
        $this->assertBadge($html, 'Заблокирован <b>', 'secondary');
    }

    public function testVariantResolverClosure(): void
    {
        $formatter = Format::badge(static fn (mixed $value): ?Variant => $value instanceof Status ? match ($value) {
            Status::Published => Variant::Success,
            Status::Archived => Variant::Danger,
            Status::Draft => null,
        } : null);

        $this->assertBadge($this->render(Status::Published, $formatter), 'published', 'success');
        $this->assertBadge($this->render(Status::Draft, $formatter), 'draft', 'secondary');
        $this->assertBadge($this->render('x', Format::badge(static fn (): string => 'info')), 'x', 'info');
    }

    public function testVariantResolverMustReturnAVariant(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must return a');
        /* @phpstan-ignore argument.type (an invalid resolver is the point of this test) */
        $this->render('x', Format::badge(static fn (): int => 1));
    }

    public function testNullAndEmptyStringAreNotBadges(): void
    {
        self::assertNull($this->apply(Format::badge(), null));
        self::assertSame('', $this->apply(Format::badge(), ''));
        self::assertSame('—', $this->render(null, Format::badge()));
        $this->assertBadge($this->render('', Format::badge([], ['' => 'Пусто'])), 'Пусто', 'secondary');
    }

    public function testFalsyLabelsAreKept(): void
    {
        // v2 BadgeArrayStyle dropped "0" (if ($label)).
        $this->assertBadge($this->render('0', Format::badge(['0' => Variant::Info])), '0', 'info');
        $this->assertBadge($this->render(0, Format::badge()), '0', 'secondary');
    }

    public function testArrayValueDoesNotBreakTheLookup(): void
    {
        // v2 StatusStyle: isset($map[$array]) was a TypeError.
        $this->assertBadge($this->render(['a', 'b'], Format::badge(['a' => Variant::Danger])), 'a, b', 'secondary');
    }

    public function testCyrillic(): void
    {
        $this->assertBadge($this->render('Опубликовано', Format::badge(['Опубликовано' => Variant::Success])), 'Опубликовано', 'success');
    }

    public function testMarkupInputIsUsedAsContentAndOriginalValueKeepsTheVariant(): void
    {
        $html = $this->render('Очень длинный статус записи', [Format::truncate(10), Format::badge(['Очень длинный статус записи' => Variant::Danger])]);

        $badge = $this->assertBadge($html, 'Очень дли…', 'danger');
        self::assertSame('Очень длинный статус записи', $badge->filter('span[title]')->attr('title'));
    }

    public function testReturnsMarkup(): void
    {
        self::assertInstanceOf(Markup::class, $this->apply(Format::badge(), 'x'));
    }

    public function testInvalidVariantIsRejectedWithTheListOfVariants(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown badge variant "bg-red-500 onload"');
        Format::badge(['x' => 'bg-red-500 onload']);
    }

    public function testInvalidDefaultVariantIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Format::badge(default: 'neutral');
    }

    public function testInvalidLabelIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('label for key "x"');
        /* @phpstan-ignore argument.type */
        Format::badge([], ['x' => 1]);
    }

    public function testInvalidVariantTypeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        /* @phpstan-ignore argument.type */
        Format::badge(['x' => 1]);
    }

    public function testRequiresTwig(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('no Twig environment');
        Format::badge()->format('x', $this->context('x', withTwig: false));
    }

    #[DataProvider('xssVectors')]
    public function testXss(string $vector): void
    {
        $html = $this->render($vector, Format::badge([$vector => Variant::Danger]));

        $this->assertNoInjection($html);
        $this->assertBadge($html, $vector, 'danger');

        $labelled = $this->render('x', Format::badge([], ['x' => $vector]));
        $this->assertNoInjection($labelled);
        $this->assertBadge($labelled, $vector, 'secondary');
    }

    private function assertBadge(string $html, string $text, string $variant): Crawler
    {
        $badge = $this->crawler($html)->filter('body > span');
        self::assertCount(1, $badge, $html);
        self::assertSame($text, $badge->text(normalizeWhitespace: false));
        $classes = explode(' ', (string) $badge->attr('class'));
        self::assertContains(self::VARIANT_CLASSES[$variant], $classes, $html);
        foreach (self::VARIANT_CLASSES as $name => $class) {
            if ($name !== $variant) {
                self::assertNotContains($class, $classes);
            }
        }

        return $badge;
    }
}

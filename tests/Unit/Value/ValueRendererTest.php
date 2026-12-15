<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Value;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\UnrenderableValueException;
use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Priority;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Value\Html;
use PageRender\Value\ValueRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\CoreExtension;
use Twig\Loader\ArrayLoader as TwigArrayLoader;
use Twig\Markup;

final class ValueRendererTest extends TestCase
{
    private ValueRenderer $renderer;

    protected function setUp(): void
    {
        $translator = new Translator('ru');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['value.yes' => 'Да', 'value.no' => 'Нет'], 'ru', ValueRenderer::TRANSLATION_DOMAIN);
        $translator->addResource('array', ['status.draft' => 'Черновик'], 'ru', 'messages');
        $this->renderer = new ValueRenderer($translator);
    }

    public function testDefaultTextRepresentation(): void
    {
        self::assertSame('—', $this->renderer->toText(null));
        self::assertSame('Да', $this->renderer->toText(true));
        self::assertSame('Нет', $this->renderer->toText(false));
        self::assertSame('42', $this->renderer->toText(42));
        self::assertSame('1.5', $this->renderer->toText(1.5));
        self::assertSame('published', $this->renderer->toText(Status::Published));
        self::assertSame('High', $this->renderer->toText(Priority::High));
        self::assertSame('Черновик', $this->renderer->toText(new TranslatableMessage('status.draft')));
        self::assertSame('a, Да, —, draft', $this->renderer->toText(['a', true, null, Status::Draft]));
        self::assertSame('—', $this->renderer->toText([]));
        self::assertSame('x', $this->renderer->toText(new class implements \Stringable {
            public function __toString(): string
            {
                return 'x';
            }
        }));
    }

    public function testDatesUseTheGivenTimezone(): void
    {
        $date = new \DateTimeImmutable('2026-01-01 21:30:00', new \DateTimeZone('UTC'));
        self::assertSame('02.01.2026 00:30', $this->renderer->toText($date, null, new \DateTimeZone('Europe/Moscow')));
        self::assertSame('01.01.2026 21:30', $this->renderer->toText($date, null, new \DateTimeZone('UTC')));
    }

    public function testRenderUsesTwigTimezone(): void
    {
        $twig = new Environment(new TwigArrayLoader());
        $twig->getExtension(CoreExtension::class)->setTimezone('Asia/Tokyo');
        $date = new \DateTime('2026-01-01 00:00:00', new \DateTimeZone('UTC'));

        self::assertSame('01.01.2026 09:00', (string) $this->renderer->render($date, [], null, false, null, $twig));
    }

    public function testUnrenderableObjectThrowsWithPath(): void
    {
        $this->expectException(UnrenderableValueException::class);
        $this->expectExceptionMessage('author');
        $this->renderer->toText(new \stdClass(), 'author');
    }

    public function testRenderEscapesText(): void
    {
        $result = $this->renderer->render('<script>alert(1)</script>');
        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', (string) $result);
    }

    public function testFormattersReceiveOriginalAndRow(): void
    {
        $item = new Item(3, '<b>name</b>');
        $upper = new class implements FormatterInterface {
            public ?FormatContext $context = null;

            public function format(mixed $value, FormatContext $context): mixed
            {
                $this->context = $context;

                return \is_string($value) ? mb_strtoupper($value) : $value;
            }
        };

        $result = $this->renderer->renderPath($item, 'name', [$upper]);

        self::assertSame('&lt;B&gt;NAME&lt;/B&gt;', (string) $result);
        self::assertSame('<b>name</b>', $upper->context?->original);
        self::assertSame($item, $upper->context->row);
        self::assertTrue($upper->context->hasRow);
        self::assertSame('name', $upper->context->path);
    }

    public function testMarkupFromFormattersIsTrusted(): void
    {
        $bold = new class implements FormatterInterface {
            public function format(mixed $value, FormatContext $context): mixed
            {
                return Html::tag('b', [], $context->text($value));
            }
        };

        self::assertSame('<b>&lt;i&gt;</b>', (string) $this->renderer->render('<i>', [$bold]));
    }

    public function testInvalidFormatterIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        /** @phpstan-ignore argument.type */
        $this->renderer->render('x', ['strtoupper']);
    }

    public function testTranslate(): void
    {
        self::assertSame('', $this->renderer->translate(null));
        self::assertSame('Plain %x%', $this->renderer->translate('Plain %x%'));
        self::assertSame('Plain 1', $this->renderer->translate('Plain %x%', ['%x%' => 1]));
        self::assertSame('Черновик', $this->renderer->translate(new TranslatableMessage('status.draft')));
        self::assertSame('Да', $this->renderer->translate('value.yes', [], ValueRenderer::TRANSLATION_DOMAIN));
    }
}

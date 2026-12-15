<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter;

use PageRender\Exception\LogicException;
use PageRender\Exception\UnrenderableValueException;
use PageRender\Formatter\Format;
use PageRender\Formatter\KeyValueFormatter;
use PageRender\Tests\Fixtures\Model\Status;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Markup;

final class KeyValueFormatterTest extends FormatterTestCase
{
    public function testAssociativeArrayAsDescriptionList(): void
    {
        $html = $this->render(['utm_source' => 'яндекс', 'clicks' => 5, 'paid' => true, 'status' => Status::Draft, 'note' => null], new KeyValueFormatter());

        self::assertSame([
            'utm_source' => 'яндекс',
            'clicks' => '5',
            'paid' => 'Да',
            'status' => 'draft',
            'note' => '—',
        ], $this->entries($this->crawler($html)->filter('body > dl')));
    }

    public function testLabelsMap(): void
    {
        $html = $this->render(['utm_source' => 'a', 'utm_medium' => 'b', 'other' => 'c'], Format::keyValue(['utm_source' => 'Источник', 'utm_medium' => new TranslatableMessage('status.draft')]));

        self::assertSame(['Источник' => 'a', 'Черновик' => 'b', 'other' => 'c'], $this->entries($this->crawler($html)->filter('body > dl')));
    }

    public function testItemFormatter(): void
    {
        $html = $this->render(['a' => 'длинное значение', 'b' => 'ok'], Format::keyValue(item: Format::truncate(5, title: false)));

        self::assertSame(['a' => 'длин…', 'b' => 'ok'], $this->entries($this->crawler($html)->filter('body > dl')));
    }

    public function testNestedAssociativeArraysAndLists(): void
    {
        $html = $this->render(['user' => ['name' => 'Иван', 'roles' => ['admin', 'editor']], 'tags' => ['a', 'b']], Format::keyValue());
        $root = $this->crawler($html)->filter('body > dl');

        self::assertCount(1, $root);
        self::assertSame('a, b', $root->children('dd')->eq(1)->text());
        $nested = $root->children('dd')->eq(0)->filter('dl');
        self::assertCount(1, $nested);
        self::assertSame(['name' => 'Иван', 'roles' => 'admin, editor'], $this->entries($nested));
    }

    public function testStdClassAndTraversable(): void
    {
        $object = json_decode('{"a": 1, "b": {"c": "d"}}', false, 512, \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $object);
        $html = $this->render($object, Format::keyValue());
        $root = $this->crawler($html)->filter('body > dl');
        self::assertSame('a', $root->children('dt')->eq(0)->text());
        self::assertCount(1, $root->filter('dd dl'));

        $html = $this->render(new \ArrayIterator(['x' => 'y']), Format::keyValue());
        self::assertSame(['x' => 'y'], $this->entries($this->crawler($html)->filter('body > dl')));
    }

    public function testDeepNestingIsLimited(): void
    {
        $value = 'leaf';
        for ($i = 0; $i < 20; ++$i) {
            $value = ['k' => $value];
        }

        $html = $this->render($value, Format::keyValue());

        self::assertLessThanOrEqual(9, $this->crawler($html)->filter('dl')->count());
    }

    public function testEmptyAndNonMaps(): void
    {
        $markup = new Markup('<b>x</b>', 'UTF-8');

        self::assertNull($this->apply(Format::keyValue(), []));
        self::assertNull($this->apply(Format::keyValue(), null));
        self::assertSame('text', $this->apply(Format::keyValue(), 'text'));
        self::assertSame($markup, $this->apply(Format::keyValue(), $markup));
        self::assertSame('—', $this->render([], Format::keyValue()));
    }

    public function testUnrenderableValuesAreReported(): void
    {
        $this->expectException(UnrenderableValueException::class);
        $this->render(['a' => new \ArrayObject()], Format::keyValue(item: Format::callback(static fn (mixed $v): mixed => new \stdClass())));
    }

    public function testRequiresTwig(): void
    {
        $this->expectException(LogicException::class);
        Format::keyValue()->format(['a' => 1], $this->context(['a' => 1], withTwig: false));
    }

    #[DataProvider('xssVectors')]
    public function testXss(string $vector): void
    {
        $html = $this->render([$vector => $vector, 'nested' => [$vector => $vector]], Format::keyValue(['nested' => $vector]));

        $this->assertNoInjection($html);
        $crawler = $this->crawler($html);
        self::assertSame($vector, $crawler->filter('body > dl > dt')->eq(0)->text(normalizeWhitespace: false));
        self::assertSame($vector, $crawler->filter('body > dl > dd')->eq(0)->text(normalizeWhitespace: false));
        self::assertSame($vector, $crawler->filter('body > dl > dt')->eq(1)->text(normalizeWhitespace: false));
    }

    /**
     * @return array<string, string>
     */
    private function entries(Crawler $dl): array
    {
        self::assertCount(1, $dl);
        $keys = $dl->children('dt')->each(static fn (Crawler $c): string => $c->text());
        $values = $dl->children('dd')->each(static fn (Crawler $c): string => $c->text());
        self::assertCount(\count($keys), $values);

        return array_combine($keys, $values);
    }
}

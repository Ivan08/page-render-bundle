<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Details;

use PageRender\Block\TemplateBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Page\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TemplateBlockTest extends TestCase
{
    public function testCreate(): void
    {
        $block = TemplateBlock::create('admin/_stats.html.twig', ['stats' => [1, 2], '_private' => true]);

        self::assertSame('@PageRender/blocks/template.html.twig', $block->getTemplate());
        self::assertSame('admin/_stats.html.twig', $block->templateName);
        self::assertSame(['stats' => [1, 2], '_private' => true], $block->vars);
    }

    public function testWithAddsAndReplacesVariables(): void
    {
        $block = TemplateBlock::create('a.html.twig', ['a' => 1])->with('b', 2)->with('a', 3);

        self::assertSame(['a' => 3, 'b' => 2], $block->vars);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reservedNames(): iterable
    {
        foreach (Page::RESERVED_VARIABLES as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('reservedNames')]
    public function testReservedVariableIsRejectedInCreate(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(\sprintf('"%s" cannot be used as a TemplateBlock variable name', $name));
        TemplateBlock::create('a.html.twig', [$name => 'x']);
    }

    #[DataProvider('reservedNames')]
    public function testReservedVariableIsRejectedInWith(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        TemplateBlock::create('a.html.twig')->with($name, 'x');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'leading digit' => ['1a'];
        yield 'dash' => ['a-b'];
        yield 'dot' => ['a.b'];
        yield 'space' => ['a b'];
    }

    #[DataProvider('invalidNames')]
    public function testInvalidVariableNameIsRejected(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        TemplateBlock::create('a.html.twig')->with($name, 'x');
    }

    public function testIntegerKeysAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TemplateBlock::create('a.html.twig', ['x']); // @phpstan-ignore argument.type
    }

    public function testEmptyTemplateIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A TemplateBlock needs a template name');
        TemplateBlock::create(' ');
    }
}

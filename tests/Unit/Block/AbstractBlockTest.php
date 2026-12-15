<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Block;

use PageRender\Block\AbstractBlock;
use PageRender\Exception\InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AbstractBlockTest extends TestCase
{
    public function testGeneratedIdIsStableAndTyped(): void
    {
        $block = new SampleTableBlock();
        self::assertMatchesRegularExpression('/^pr-sample-table-[0-9a-f]{10}$/', $block->getId());
        self::assertSame($block->getId(), $block->getId());
        self::assertNotSame($block->getId(), new SampleTableBlock()->getId());
        self::assertMatchesRegularExpression(AbstractBlock::ID_PATTERN, $block->getId());
    }

    public function testExplicitIdIsValidated(): void
    {
        self::assertSame('users_table-1', new SampleTableBlock()->id('users_table-1')->getId());
        $this->expectException(InvalidArgumentException::class);
        new SampleTableBlock()->id('1users');
    }

    public function testCssClass(): void
    {
        $block = new SampleTableBlock();
        self::assertNull($block->getCssClass());
        self::assertSame('mt-4', $block->cssClass(' mt-4 ')->getCssClass());
        self::assertNull($block->cssClass('  ')->getCssClass());
    }
}

final class SampleTableBlock extends AbstractBlock
{
    public function getTemplate(): string
    {
        return 'x.html.twig';
    }
}

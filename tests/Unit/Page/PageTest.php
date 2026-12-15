<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Page;

use PageRender\Action\Action;
use PageRender\Block\AbstractBlock;
use PageRender\Block\BlockInterface;
use PageRender\Block\ContainerBlockInterface;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Page\BreadcrumbItem;
use PageRender\Page\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageTest extends TestCase
{
    public function testDefaultsAreInitialized(): void
    {
        $page = Page::create('Title');

        self::assertSame('Title', $page->title);
        self::assertNull($page->activeMenu);
        self::assertCount(0, $page->breadcrumbs);
        self::assertTrue($page->rootBreadcrumb);
        self::assertSame([], $page->actions);
        self::assertSame([], $page->blocks);
        self::assertNull($page->turboFrame);
        self::assertNull($page->template);
        self::assertNull($page->status);
    }

    public function testBreadcrumbsKeepDuplicatesAndOrder(): void
    {
        $page = Page::create('x')->breadcrumb('Items', 'app_item_index')->breadcrumb('Items')->breadcrumb('Edit', url: '/e');
        $items = $page->breadcrumbs->all();

        self::assertCount(3, $items);
        self::assertSame(['Items', 'Items', 'Edit'], array_map(static fn (BreadcrumbItem $i): mixed => $i->label, $items));
        self::assertTrue($items[0]->hasLink());
        self::assertFalse($items[1]->hasLink());
        self::assertSame('/e', $items[2]->url);
    }

    public function testBreadcrumbWithRouteAndUrlIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BreadcrumbItem('x', 'route', [], '/url');
    }

    public function testAssetsAreDeduplicated(): void
    {
        $page = Page::create('x')->stylesheet('a.css', 'a.css')->stylesheet('b.css')->script('a.js')->script('a.js');
        self::assertSame(['a.css', 'b.css'], $page->stylesheets);
        self::assertSame(['a.js'], $page->scripts);
    }

    #[DataProvider('reservedNames')]
    public function testReservedVariablesAreRejected(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        Page::create('x')->with($name, 1);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function reservedNames(): iterable
    {
        yield ['page'];
        yield ['block'];
        yield ['page_render'];
        yield ['app'];
        yield ['_self'];
        yield ['bad-name'];
        yield ['1x'];
    }

    public function testVariables(): void
    {
        self::assertSame(['user' => 'u'], Page::create('x')->with('user', 'u')->vars);
    }

    public function testStatusIsValidated(): void
    {
        self::assertSame(201, Page::create('x')->status(201)->status);
        $this->expectException(InvalidArgumentException::class);
        Page::create('x')->status(99);
    }

    public function testTurboFrameIdIsValidated(): void
    {
        self::assertSame('items', Page::create('x')->turboFrame('items')->turboFrame);
        $this->expectException(InvalidArgumentException::class);
        Page::create('x')->turboFrame('"><script>');
    }

    public function testActions(): void
    {
        self::assertCount(2, Page::create('x')->actions(Action::create('a'), Action::back('b'))->actions);
    }

    public function testWalkBlocksIsDepthFirstAndFindBlockWorks(): void
    {
        $leaf1 = new TestBlock('leaf1');
        $leaf2 = new TestBlock('leaf2');
        $inner = new TestContainer('inner', [$leaf2]);
        $outer = new TestContainer('outer', [$leaf1, $inner]);
        $last = new TestBlock('last');

        $page = Page::create('x')->add($outer, $last);

        self::assertSame(['outer', 'leaf1', 'inner', 'leaf2', 'last'], array_map(static fn (BlockInterface $b): string => $b->getId(), iterator_to_array($page->walkBlocks(), false)));
        self::assertSame($leaf2, $page->findBlock('leaf2'));
        self::assertNull($page->findBlock('missing'));
    }
}

final class TestBlock extends AbstractBlock
{
    public function __construct(?string $id = null)
    {
        if (null !== $id) {
            $this->id($id);
        }
    }

    public function getTemplate(): string
    {
        return 'test.html.twig';
    }
}

final class TestContainer extends AbstractBlock implements ContainerBlockInterface
{
    /**
     * @param list<BlockInterface> $children
     */
    public function __construct(string $id, private readonly array $children)
    {
        $this->id($id);
    }

    public function getTemplate(): string
    {
        return 'container.html.twig';
    }

    public function getChildren(): iterable
    {
        return $this->children;
    }
}

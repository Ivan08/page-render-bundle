<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Details;

use PageRender\Block\ContainerBlockInterface;
use PageRender\Block\SectionBlock;
use PageRender\Block\TabPanel;
use PageRender\Block\TabsBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Page\Page;
use PageRender\Tests\Unit\Details\Fixture\FormViewBlock;
use PageRender\Tests\Unit\Details\Fixture\TextBlock;
use PHPUnit\Framework\TestCase;

final class TabsBlockTest extends TestCase
{
    public function testDefaults(): void
    {
        $tabs = TabsBlock::create();

        self::assertContains(ContainerBlockInterface::class, class_implements(TabsBlock::class));
        self::assertSame('@PageRender/blocks/tabs.html.twig', $tabs->getTemplate());
        self::assertTrue($tabs->syncHash, 'Hash synchronization is on by default.');
        self::assertNull($tabs->activeTab);
        self::assertNull($tabs->label);
        self::assertSame([], $tabs->panels);
        self::assertNull($tabs->selectedId());
        self::assertMatchesRegularExpression('/^pr-tabs-[0-9a-f]{10}$/', $tabs->getId());
    }

    public function testTabsAreAppendedInOrder(): void
    {
        $tabs = TabsBlock::create()
            ->tab(TabPanel::create('a', 'A'), TabPanel::create('b', 'B'))
            ->tab(TabPanel::create('c', 'C'));

        self::assertSame(['a', 'b', 'c'], $tabs->getPanelIds());
        self::assertSame('b', $tabs->getPanel('b')?->id);
        self::assertNull($tabs->getPanel('missing'));
    }

    public function testDuplicateTabIdIsRejected(): void
    {
        $tabs = TabsBlock::create()->id('land')->tab(TabPanel::create('info', 'Info'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate tab id "info" in tabs "land"');
        $tabs->tab(TabPanel::create('info', 'Other'));
    }

    public function testDuplicateTabIdInOneCallIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TabsBlock::create()->tab(TabPanel::create('x', 'X'), TabPanel::create('x', 'Y'));
    }

    public function testActiveMustExistWhenRendered(): void
    {
        $tabs = TabsBlock::create()->id('t')->tab(TabPanel::create('info', 'Info'), TabPanel::create('log', 'Log'))->active('missing');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('TabsBlock::active("missing") in tabs "t": there is no such tab. Known tabs: "info", "log".');
        $tabs->selectedId();
    }

    public function testActiveMayBeSetBeforeTheTabs(): void
    {
        $tabs = TabsBlock::create()->active('log')->tab(TabPanel::create('info', 'Info'), TabPanel::create('log', 'Log'));
        self::assertSame('log', $tabs->selectedId());
    }

    public function testActiveIdFormatIsCheckedEarly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TabsBlock::create()->active('1 bad');
    }

    public function testActiveCanBeReset(): void
    {
        $tabs = TabsBlock::create()->tab(TabPanel::create('a', 'A'), TabPanel::create('b', 'B'))->active('b');
        self::assertSame('b', $tabs->activeTab);

        $tabs->active(null);
        self::assertNull($tabs->activeTab);
        self::assertSame('a', $tabs->selectedId());
    }

    public function testSelectedIdIsActiveOrFirst(): void
    {
        $tabs = TabsBlock::create()->tab(TabPanel::create('a', 'A'), TabPanel::create('b', 'B'), TabPanel::create('c', 'C'));
        self::assertSame('a', $tabs->selectedId());

        $tabs->active('c');
        self::assertSame('c', $tabs->selectedId());
    }

    public function testSelectedIdOnlyConsidersVisibleTabs(): void
    {
        $tabs = TabsBlock::create()->tab(TabPanel::create('a', 'A'), TabPanel::create('b', 'B'), TabPanel::create('c', 'C'))->active('a');

        self::assertSame('b', $tabs->selectedId(['b', 'c']), 'A hidden active tab falls back to the first visible one.');
        self::assertSame('a', $tabs->selectedId(['c', 'a']), 'Visible ids do not change the tab order.');
        self::assertNull($tabs->selectedId([]));
        self::assertNull($tabs->selectedId(['unknown']));
    }

    public function testTabWithInvalidFormIsSelectedFirst(): void
    {
        $tabs = TabsBlock::create()->tab(
            TabPanel::create('a', 'A')->add(new TextBlock('a')),
            TabPanel::create('b', 'B')->add(FormViewBlock::withValidity(true)),
            TabPanel::create('c', 'C')->add(SectionBlock::create('Nested')->add(FormViewBlock::withValidity(false))),
        )->active('a');

        self::assertSame('c', $tabs->selectedId());
        self::assertSame('a', $tabs->selectedId(['a', 'b']), 'Errors of hidden tabs are ignored.');
    }

    public function testSyncHashAndLabel(): void
    {
        $tabs = TabsBlock::create()->syncHash(false)->label('Sections');
        self::assertFalse($tabs->syncHash);
        self::assertSame('Sections', $tabs->label);

        self::assertTrue($tabs->syncHash()->syncHash);
    }

    public function testChildrenOfAllPanelsInOrder(): void
    {
        $a1 = new TextBlock('a1');
        $a2 = new TextBlock('a2');
        $c1 = new TextBlock('c1');
        $tabs = TabsBlock::create()->tab(
            TabPanel::create('a', 'A')->add($a1, $a2),
            TabPanel::create('b', 'B')->lazy('/lazy'),
            TabPanel::create('c', 'C')->add($c1),
        );

        self::assertSame([$a1, $a2, $c1], iterator_to_array($tabs->getChildren(), false));
    }

    public function testPageWalksIntoTabs(): void
    {
        $nested = new TextBlock('nested');
        $nested->id('deep');
        $tabs = TabsBlock::create()->id('tabs')->tab(
            TabPanel::create('a', 'A')->add(SectionBlock::create('S')->id('section')->add($nested)),
        );
        $page = Page::create('Page')->add($tabs);

        self::assertSame(['tabs', 'section', 'deep'], array_map(static fn ($b): string => $b->getId(), iterator_to_array($page->walkBlocks(), false)));
        self::assertSame($nested, $page->findBlock('deep'));
    }
}

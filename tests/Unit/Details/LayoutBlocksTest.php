<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Details;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Icon;
use PageRender\Action\Variant;
use PageRender\Block\ActionBarBlock;
use PageRender\Block\AlertBlock;
use PageRender\Block\ContainerBlockInterface;
use PageRender\Block\SectionBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Tests\Unit\Details\Fixture\TextBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * SectionBlock, ActionBarBlock and AlertBlock builders.
 */
final class LayoutBlocksTest extends TestCase
{
    public function testSection(): void
    {
        $a = new TextBlock('a');
        $b = new TextBlock('b');
        $action = Action::link('Export', 'app_item_index');
        $section = SectionBlock::create('Billing')->description('Invoices')->actions($action)->add($a)->add($b);

        self::assertContains(ContainerBlockInterface::class, class_implements(SectionBlock::class));
        self::assertSame('@PageRender/blocks/section.html.twig', $section->getTemplate());
        self::assertSame('Billing', $section->title);
        self::assertSame('Invoices', $section->description);
        self::assertSame([$action], $section->actions);
        self::assertSame([$a, $b], $section->getChildren());
        self::assertNull(SectionBlock::create()->title);
        self::assertSame('New', SectionBlock::create()->title('New')->title);
    }

    public function testActionBarGroups(): void
    {
        $back = Action::back('app_item_index');
        $edit = Action::edit('app_item_edit', ['id' => 1]);
        $more = Dropdown::create('More');
        $bar = ActionBarBlock::create()->start($back)->end($edit)->end($more);

        self::assertSame('@PageRender/blocks/action_bar.html.twig', $bar->getTemplate());
        self::assertSame([$back], $bar->startActions);
        self::assertSame([$edit, $more], $bar->endActions);
        self::assertSame([], ActionBarBlock::create()->startActions);
    }

    /**
     * @return iterable<string, array{string, Variant, string, Icon}>
     */
    public static function alerts(): iterable
    {
        yield 'info' => ['info', Variant::Info, 'status', Icon::Info];
        yield 'success' => ['success', Variant::Success, 'status', Icon::Check];
        yield 'warning' => ['warning', Variant::Warning, 'alert', Icon::Warning];
        yield 'danger' => ['danger', Variant::Danger, 'alert', Icon::Warning];
    }

    #[DataProvider('alerts')]
    public function testAlertFactories(string $factory, Variant $variant, string $role, Icon $icon): void
    {
        $alert = AlertBlock::{$factory}('Message', 'Title');
        \assert($alert instanceof AlertBlock);

        self::assertSame($variant, $alert->variant);
        self::assertSame($role, $alert->getRole());
        self::assertSame($icon, $alert->icon);
        self::assertSame('Message', $alert->message);
        self::assertSame('Title', $alert->title);
        self::assertFalse($alert->dismissible);
        self::assertSame('@PageRender/blocks/alert.html.twig', $alert->getTemplate());
    }

    public function testAlertOptions(): void
    {
        $alert = AlertBlock::info('Message')->dismissible()->icon('custom-icon');

        self::assertNull($alert->title);
        self::assertTrue($alert->dismissible);
        self::assertSame('custom-icon', $alert->icon);
        self::assertFalse($alert->dismissible(false)->dismissible);
        self::assertNull($alert->icon(null)->icon);
    }

    public function testAlertRejectsInvalidIconName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AlertBlock::info('Message')->icon('<svg>');
    }
}

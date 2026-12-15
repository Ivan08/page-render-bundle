<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Core;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\WidgetRegistry;
use PHPUnit\Framework\TestCase;

final class WidgetRegistryTest extends TestCase
{
    public function testBuiltinAndApplicationWidgets(): void
    {
        $registry = new WidgetRegistry(['editorjs' => ['template' => 'admin/editorjs.html.twig', 'scripts' => ['js/editor.js']]]);

        self::assertTrue($registry->has(WidgetRegistry::SWITCH));
        self::assertNull($registry->get(WidgetRegistry::AUTO)->template);
        self::assertSame('admin/editorjs.html.twig', $registry->get('editorjs')->template);
        self::assertSame(['js/editor.js'], $registry->get('editorjs')->scripts);
        self::assertSame([], $registry->get('editorjs')->stylesheets);
        self::assertContains('editorjs', $registry->names());
    }

    public function testUnknownWidgetListsKnownOnes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"switch"');
        new WidgetRegistry()->get('unknown');
    }

    public function testInvalidNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WidgetRegistry(['Bad Name' => ['template' => 'x']]);
    }
}

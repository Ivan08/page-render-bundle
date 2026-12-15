<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Form;

use PageRender\Action\Action;
use PageRender\Action\Icon;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Form\Field;
use PageRender\Form\LinkTab;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use PageRender\Form\VerticalTab;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TabTest extends TestCase
{
    public function testTabWithRows(): void
    {
        $tab = Tab::create('main', 'Main')->icon(Icon::Edit)->rows('title', Row::create('a', 'b'), Field::create('c')->widget('code'));

        self::assertSame('main', $tab->id);
        self::assertSame('Main', $tab->label);
        self::assertSame(Icon::Edit, $tab->icon);
        self::assertCount(3, $tab->rows);
        self::assertSame('title', $tab->rows[0]->fields[0]->name);
        self::assertCount(2, $tab->rows[1]->fields);
        self::assertSame('code', $tab->rows[2]->fields[0]->widget);
        self::assertSame([], $tab->tabs);
    }

    public function testTabWithVerticalTabs(): void
    {
        $tab = Tab::create('i18n', 'Translations')->tabs(
            VerticalTab::create('ru', 'RU')->rows('titleRu'),
            VerticalTab::create('en', 'EN')->icon('flag-en')->rows('titleEn', 'bodyEn'),
        );

        self::assertCount(2, $tab->tabs);
        self::assertSame('flag-en', $tab->tabs[1]->icon);
        self::assertCount(2, $tab->tabs[1]->rows);
    }

    public function testRowsAfterSubTabsAreRejected(): void
    {
        $tab = Tab::create('a', 'A')->tabs(VerticalTab::create('b', 'B'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Tab "a" already has vertical sub-tabs');
        $tab->rows('title');
    }

    public function testSubTabsAfterRowsAreRejected(): void
    {
        $tab = Tab::create('a', 'A')->rows('title');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Tab "a" already has rows');
        $tab->tabs(VerticalTab::create('b', 'B'));
    }

    public function testDuplicateSubTabIdIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already has a sub-tab with id "b"');
        Tab::create('a', 'A')->tabs(VerticalTab::create('b', 'B'), VerticalTab::create('b', 'Other'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'digit first' => ['1tab'];
        yield 'space' => ['my tab'];
        yield 'quote' => ["a'b"];
        yield 'html' => ['"><svg onload=alert(1)>'];
        yield 'hash' => ['tab#1'];
    }

    #[DataProvider('invalidIds')]
    public function testInvalidTabIdIsRejected(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        Tab::create($id, 'Label');
    }

    #[DataProvider('invalidIds')]
    public function testInvalidVerticalTabIdIsRejected(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        VerticalTab::create($id, 'Label');
    }

    public function testInvalidIconIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Tab::create('a', 'A')->icon('Bad Icon');
    }

    public function testLinkTab(): void
    {
        $action = Action::link('History', 'app_history');
        self::assertSame($action, LinkTab::create('history', 'History', $action)->link);
        self::assertSame('/help', LinkTab::create('help', 'Help', '/help')->link);
    }

    public function testLinkTabRejectsPostActions(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('needs a GET action');
        LinkTab::create('delete', 'Delete', Action::delete('app_delete'));
    }

    public function testLinkTabRejectsUnsafeUrls(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsafe URL');
        LinkTab::create('x', 'X', 'javascript:alert(1)');
    }

    public function testTemplateTab(): void
    {
        $tab = TemplateTab::create('preview', 'Preview', 'admin/preview.html.twig', ['item' => 1]);
        self::assertSame('admin/preview.html.twig', $tab->template);
        self::assertSame(['item' => 1], $tab->vars);
    }

    public function testTemplateTabNeedsATemplate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TemplateTab::create('preview', 'Preview', ' ');
    }

    public function testTemplateTabRejectsInvalidVariableNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid variable name "my-var"');
        TemplateTab::create('preview', 'Preview', 'a.html.twig', ['my-var' => 1]);
    }
}

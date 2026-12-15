<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Form;

use PageRender\Action\Action;
use PageRender\Block\TabbedFormBlock;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\LinkTab;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use PageRender\Form\VerticalTab;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;

final class TabbedFormBlockTest extends TestCase
{
    private function view(): FormView
    {
        return Forms::createFormFactory()->createNamedBuilder('profile', FormType::class)
            ->add('name', TextType::class)
            ->getForm()
            ->createView();
    }

    public function testBuilder(): void
    {
        $main = Tab::create('main', 'Main')->rows('name');
        $link = LinkTab::create('history', 'History', Action::link('History', url: '/history'));
        $template = TemplateTab::create('preview', 'Preview', 'preview.html.twig');
        $block = TabbedFormBlock::create($this->view())
            ->header(Row::create('name'), 'other')
            ->tab($main, $link)
            ->tab($template)
            ->active('preview')
            ->syncHash(false);

        self::assertSame(TabbedFormBlock::TEMPLATE, $block->getTemplate());
        self::assertCount(2, $block->header);
        self::assertSame([$main, $link, $template], $block->tabs);
        self::assertSame('preview', $block->activeTab);
        self::assertFalse($block->syncHash);
        self::assertStringStartsWith('pr-tabbed-form-', $block->getId());
    }

    public function testHashSyncIsEnabledByDefault(): void
    {
        self::assertTrue(TabbedFormBlock::create($this->view())->syncHash);
    }

    public function testDuplicateTabIdIsRejected(): void
    {
        $block = TabbedFormBlock::create($this->view())->tab(Tab::create('main', 'Main'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already has a tab with id "main"');
        $block->tab(LinkTab::create('main', 'Other', '/other'));
    }

    public function testInvalidActiveIdIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TabbedFormBlock::create($this->view())->active('"><script>alert(1)</script>');
    }

    public function testWidgetsOfHeaderTabsAndSubTabs(): void
    {
        $block = TabbedFormBlock::create($this->view())
            ->header(Field::create('a')->widget('switch'))
            ->tab(
                Tab::create('one', 'One')->rows(Row::create(Field::create('b')->widget('code'), Field::create('c')->widget('switch'))),
                Tab::create('two', 'Two')->tabs(VerticalTab::create('sub', 'Sub')->rows(Field::create('d')->widget('rating'))),
                LinkTab::create('three', 'Three', '/three'),
            );

        self::assertSame(['switch', 'code', 'rating'], $block->getWidgets());
        self::assertSame(['a', 'b', 'c', 'd'], array_map(static fn (Field $field): string => $field->name, iterator_to_array($block->getConfiguredFields(), false)));
    }
}

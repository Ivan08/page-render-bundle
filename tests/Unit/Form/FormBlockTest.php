<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Form;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Variant;
use PageRender\Block\FormAwareBlockInterface;
use PageRender\Block\FormBlock;
use PageRender\Block\WidgetAwareBlockInterface;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\Field;
use PageRender\Form\Row;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\TranslatableMessage;

final class FormBlockTest extends TestCase
{
    /**
     * @return FormInterface<covariant mixed>
     */
    private function form(): FormInterface
    {
        return Forms::createFormFactory()->createNamedBuilder('item', FormType::class)
            ->add('title', TextType::class)
            ->add('body', TextType::class)
            ->getForm();
    }

    public function testCreateFromFormCreatesTheViewOnce(): void
    {
        $form = $this->form();
        $block = FormBlock::create($form);

        self::assertContains(FormAwareBlockInterface::class, class_implements($block));
        self::assertContains(WidgetAwareBlockInterface::class, class_implements($block));
        self::assertSame($form, $block->getForm());
        $view = $block->getFormView();
        self::assertSame($view, $block->getFormView());
        self::assertArrayHasKey('title', $view->children);
    }

    public function testCreateFromView(): void
    {
        $view = $this->form()->createView();
        $block = FormBlock::create($view);

        self::assertSame($view, $block->getFormView());
        self::assertNull($block->getForm());
    }

    public function testChildFormIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pass the root form, not its child "title"');
        FormBlock::create($this->form()->get('title'));
    }

    public function testChildViewIsRejected(): void
    {
        $view = $this->form()->createView();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not the view of child "title"');
        FormBlock::create($view->children['title']);
    }

    public function testDefaults(): void
    {
        $block = FormBlock::create($this->form());

        self::assertSame(FormBlock::TEMPLATE, $block->getTemplate());
        self::assertFalse($block->isFilter);
        self::assertInstanceOf(TranslatableMessage::class, $block->submitLabel);
        self::assertSame('action.save', $block->submitLabel->getMessage());
        self::assertSame('PageRenderBundle', $block->submitLabel->getDomain());
        self::assertSame(Variant::Primary, $block->submitVariant);
        self::assertFalse($block->reset);
        self::assertSame([], $block->rows);
        self::assertSame([], $block->secondary);
        self::assertNull($block->cancel);
        self::assertStringStartsWith('pr-form-', $block->getId());
    }

    public function testFilterDefaults(): void
    {
        $block = FormBlock::filter($this->form());

        self::assertSame(FormBlock::FILTER_TEMPLATE, $block->getTemplate());
        self::assertTrue($block->isFilter);
        self::assertTrue($block->reset);
        self::assertSame(['page'], $block->pageParameters);
        self::assertInstanceOf(TranslatableMessage::class, $block->submitLabel);
        self::assertSame('action.apply', $block->submitLabel->getMessage());
        self::assertSame(['p', 'logs_page'], FormBlock::filter($this->form(), ['p', 'logs_page'])->pageParameters);

        $label = $block->submit()->submitLabel;
        self::assertInstanceOf(TranslatableMessage::class, $label);
        self::assertSame('action.apply', $label->getMessage());
    }

    public function testFooterConfiguration(): void
    {
        $delete = Action::delete('app_delete');
        $more = Dropdown::create('More')->add(Action::link('Copy', url: '/copy'));
        $cancel = Action::cancel('app_index');
        $block = FormBlock::create($this->form())
            ->title('Edit')
            ->description('Description')
            ->submit('Update', Variant::Success)
            ->secondary($delete)
            ->secondary($more)
            ->cancel($cancel)
            ->reset('/items');

        self::assertSame('Edit', $block->title);
        self::assertSame('Description', $block->description);
        self::assertSame('Update', $block->submitLabel);
        self::assertSame(Variant::Success, $block->submitVariant);
        self::assertSame([$delete, $more], $block->secondary);
        self::assertSame($cancel, $block->cancel);
        self::assertSame('/items', $block->reset);

        self::assertNull($block->noSubmit()->submitLabel);
        self::assertFalse($block->reset(null)->reset);
        self::assertTrue($block->reset()->reset);
    }

    public function testUnsafeResetUrlIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FormBlock::create($this->form())->reset('javascript:alert(1)');
    }

    public function testFieldConfiguration(): void
    {
        $body = Field::create('body')->widget('code');
        $block = FormBlock::create($this->form())
            ->field('title', Field::create('title')->label('Name'))
            ->field($body);

        self::assertSame(['title', 'body'], array_keys($block->fields));
        self::assertSame($body, $block->fields['body']);
        self::assertSame(['code'], $block->getWidgets());
    }

    public function testFieldNameMismatchIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('FormBlock::field("title") got the configuration of field "body"');
        FormBlock::create($this->form())->field('title', Field::create('body'));
    }

    public function testFieldConfiguredTwiceIsRejected(): void
    {
        $block = FormBlock::create($this->form())->field(Field::create('title')->label('A'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('already configured');
        $block->field(Field::create('title')->label('B'));
    }

    public function testRowsAreNormalizedAndWidgetsCollected(): void
    {
        $block = FormBlock::create($this->form())
            ->rows(Row::create(Field::create('title')->widget('switch'), 'body'))
            ->rows('other', Field::create('x')->widget('code'), Field::create('y')->widget('switch'));

        self::assertCount(4, $block->rows);
        self::assertCount(2, $block->rows[0]->fields);
        self::assertSame('other', $block->rows[1]->fields[0]->name);
        self::assertSame(['switch', 'code'], $block->getWidgets());
    }

    public function testCustomId(): void
    {
        self::assertSame('item-form', FormBlock::create($this->form())->id('item-form')->getId());
    }

    public function testViewIsTheRenderedOne(): void
    {
        $block = FormBlock::create($this->form());
        $block->getFormView()->children['title']->setRendered();
        self::assertTrue($block->getFormView()->children['title']->isRendered());
    }
}

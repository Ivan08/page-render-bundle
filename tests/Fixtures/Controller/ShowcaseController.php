<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Controller;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Action\Variant;
use PageRender\Block\ActionBarBlock;
use PageRender\Block\AlertBlock;
use PageRender\Block\DetailsBlock;
use PageRender\Block\FormBlock;
use PageRender\Block\GridBlock;
use PageRender\Block\SectionBlock;
use PageRender\Block\TabbedFormBlock;
use PageRender\Block\TableBlock;
use PageRender\Block\TabPanel;
use PageRender\Block\TabsBlock;
use PageRender\Form\Field;
use PageRender\Form\Row as FormRow;
use PageRender\Form\Tab;
use PageRender\Form\Width;
use PageRender\Formatter\Format;
use PageRender\Page\Page;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;
use PageRender\Tests\Fixtures\Form\FilterType;
use PageRender\Tests\Fixtures\Form\ItemType;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Fixtures\Model\Status;
use PageRender\Value\Row;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * One page using every block of the bundle at once (cross-area functional test).
 */
final class ShowcaseController
{
    public const string XSS = '<script>alert(1)</script>"><svg onload=alert(2)>';

    #[Route('/test/showcase', name: 'test_showcase', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, FormFactoryInterface $forms): Page
    {
        $items = [
            new Item(1, self::XSS, 'a@example.com', true, new \DateTimeImmutable('2026-01-01 21:30', new \DateTimeZone('UTC')), Status::Published, ['php', 'twig']),
            new Item(2, 'Второй элемент с длинным названием', null, false, null, Status::Draft),
        ];

        $filter = $forms->createNamed('filter', FilterType::class);
        $filter->handleRequest($request);

        $edit = $forms->createNamed('item', ItemType::class, ['title' => 'Item', 'status' => Status::Draft]);
        $edit->handleRequest($request);

        $pagination = Pagination::fromRequest($request, 2)->withTotal(5);
        $sort = Sort::fromRequest($request, ['name' => 'i.name', 'createdAt' => 'i.createdAt'], 'name');

        return Page::create('Витрина')
            ->breadcrumb('Элементы', 'app_item_index')
            ->breadcrumb('Витрина')
            ->actions(Action::create('app_item_new'), Dropdown::more(Action::link('Экспорт', url: '/export?format=csv')))
            ->add(
                AlertBlock::info(self::XSS, 'Заметка')->dismissible(),
                FormBlock::filter($filter)->title('Фильтр'),
                TableBlock::create($items)
                    ->id('items')
                    ->title('Элементы')
                    ->column('Название', 'name', Format::truncate(30))->sortable()
                    ->column('Статус', 'status', Format::badge(['published' => Variant::Success]))
                    ->column('Создан', 'createdAt', Format::date('d.m.Y H:i'))->sortable()
                    ->column('Теги', 'tags', Format::badges())
                    ->rowLink(Action::show('app_item_show', ['id' => Row::path('id')]))
                    ->rowActions(
                        Action::edit('app_item_edit', ['id' => Row::path('id')])->iconOnly(),
                        Action::delete('app_item_delete', ['id' => Row::path('id')])->iconOnly(),
                        Dropdown::more(Action::link('Открыть', url: static fn (mixed $i): string => 'https://example.com/items/'.Item::of($i)->id)),
                    )
                    ->pagination($pagination)
                    ->sort($sort)
                    ->showTotal(),
                TabsBlock::create()
                    ->id('item_tabs')
                    ->tab(
                        TabPanel::create('details', 'Детали')->add(
                            DetailsBlock::create($items[0])
                                ->title('Элемент')
                                ->field('Название', 'name')
                                ->field('Email', 'email', Format::email())
                                ->field('Активен', 'active')
                                ->field('Создан', 'createdAt')
                                ->row('Произвольно', self::XSS)
                                ->actions(Action::edit('app_item_edit', ['id' => Row::path('id')])),
                        ),
                        TabPanel::create('edit', 'Редактирование')->add(
                            TabbedFormBlock::create($edit)
                                ->id('item_form')
                                ->tab(
                                    Tab::create('main', 'Основное')->rows(FormRow::create(Field::create('title')->width(Width::Half), Field::create('status')->width(Width::Half)), 'description'),
                                    Tab::create('extra', 'Дополнительно')->rows('priority', Field::create('active')->widget('switch'), 'tags', 'publishedAt'),
                                )
                                ->secondary(Action::delete('app_item_delete', ['id' => 1]))
                                ->cancel(Action::cancel('app_item_index')),
                        ),
                        TabPanel::create('misc', 'Прочее')->count(0)->add(
                            GridBlock::create(2)
                                ->add(
                                    SectionBlock::create('Секция')->add(ActionBarBlock::create()->start(Action::back('app_item_index'))->end(Action::delete('app_item_delete', ['id' => 2]))),
                                    AlertBlock::warning('Внимание'),
                                ),
                        ),
                    ),
            );
    }
}

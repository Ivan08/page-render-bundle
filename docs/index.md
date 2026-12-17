# PageRender Bundle

PageRender: Symfony-бандл для страниц админки, которые собираются из PHP-объектов.
Контроллер описывает страницу конструктором (`Page`, таблица, карточка просмотра, форма, вкладки, действия) и возвращает её.
Бандл сам рендерит её общими Twig-шаблонами, поэтому шаблон под каждый роут писать не нужно.

```php
#[Route('/admin/users', name: 'app_user_index')]
public function index(Request $request, UserRepository $users, DoctrinePaginator $paginator): Page
{
    $result = $paginator->paginate($users->createQueryBuilder('u'), Pagination::fromRequest($request), Sort::fromRequest($request, ['name' => 'u.name']));

    return Page::create('Пользователи')
        ->breadcrumb('Пользователи')
        ->actions(Action::create('app_user_new'))
        ->add(TableBlock::fromResult($result)
            ->column('Имя', 'name')->sortable()
            ->column('Статус', 'status', Format::badge(['active' => Variant::Success, 'blocked' => Variant::Danger]))
            ->column('Создан', 'createdAt', Format::date('d.m.Y'))
            ->rowActions(Action::edit('app_user_edit', ['id' => Row::path('id')]), Action::delete('app_user_delete', ['id' => Row::path('id')])));
}
```

Результат: страница с хлебными крошками, заголовком, кнопкой «Создать», таблицей с сортировкой и пагинацией,
действиями в строках и бейджами статусов. Контроллер возвращает объект `Page`, а Twig-шаблона для этого роута нет.

## Какую проблему решает

В обычной админке каждый список, форма и карточка просмотра получают свой Twig-шаблон. Через год таких шаблонов десятки,
и у каждого свои отступы, свои кнопки и своё экранирование. Бандл убирает эту работу.

- **Нет шаблона под каждый роут.** Страница описывается PHP-объектами: блоки, колонки, поля, действия.
  Шаблоны пишутся только для нестандартных мест, и для них есть [точки расширения](extending.md).
- **Единый вид.** Кнопки, бейджи, таблицы, формы и вкладки везде одинаковые, потому что их рисуют одни и те же шаблоны
  и одна [тема](themes.md). Сменить оформление всей админки можно одной строкой в конфиге.
- **Безопасность по умолчанию.** Все значения экранируются в одном месте. В шаблонах бандла нет `|raw`,
  а URL проходят allow-list схем. POST-действия получают CSRF-токен. Подробности в разделе [Безопасность](security.md).

## Возможности

- **Блоки:** таблица, карточка просмотра, форма Symfony и форма-фильтр, форма с вкладками, вкладки с любыми блоками,
  секция, сетка, панель действий, сообщение, свой шаблон. См. [Страница и блоки](pages-and-blocks.md).
- **Таблицы:** сортировка, пагинация, ссылка на строку, действия строк, колонки с правами доступа.
  Для Doctrine есть готовый `DoctrinePaginator`. См. [Таблицы](tables.md).
- **Формы:** раскладка полей по строкам и вкладкам, виджеты (`switch`, `code`, `choice_buttons`, `collection`),
  свои виджеты, GET-фильтры. Невалидная отправленная форма автоматически получает ответ 422. См. [Формы](forms.md).
- **Действия:** ссылки и POST-кнопки с подтверждением и CSRF, меню «⋯», скрытие по правам. См. [Действия](actions.md).
- **Форматтеры:** даты, числа, бейджи, ссылки, списки, изображения и свои. См. [Значения и форматтеры](formatters.md).
- **Темы:** Rose UI (по умолчанию), TailAdmin или чистый Tailwind CSS. Готовый CSS идёт в комплекте,
  собирать его в приложении не нужно. Во всех темах есть тёмная схема, ARIA и клавиатурная навигация.
  См. [Темы](themes.md).
- **Turbo:** фреймы страницы и ленивые вкладки. Без Turbo всё работает как обычные ссылки. См. [Вкладки и Turbo](tabs-and-turbo.md).
- **Один небольшой скрипт без зависимостей.** `page-render.js` работает через `data-*`-атрибуты и совместим с CSP:
  в разметке нет inline-обработчиков и Alpine. См. [JavaScript](javascript.md).
- **Свои шаблоны.** Любой шаблон бандла или отдельный макрос оформления можно переопределить в приложении.
  См. [Свои шаблоны и оформление](customization.md).

Требования: PHP 8.4+, Symfony 7.4 или 8.x, Twig 3.21+.

## Скриншоты

Все скриншоты сделаны из примера [`examples/Admin`](https://github.com/Ivan08/page-render-bundle/tree/main/examples/Admin):
это полный CRUD, описанный на странице [Пример CRUD](example-crud.md). Значение «Вера &lt;b&gt;Петрова&lt;/b&gt;»
в данных специально содержит HTML: бандл выводит его как текст.

=== "Rose UI: список"

    Тема `rose`, стиль «Лепесток» (`petal`). Список с фильтром, сортировкой, бейджами и действиями строк.

    ![Список в теме Rose UI](assets/screenshots/rose-list.png)

=== "Rose UI: тёмная схема"

    Та же страница с `<html data-theme="dark">`.

    ![Список в тёмной теме Rose UI](assets/screenshots/rose-list-dark.png)

=== "Rose UI: Рельс"

    Стиль «Рельс» (`rail`): компактнее, со строгими рамками.

    ![Список в стиле rail](assets/screenshots/rose-rail-list.png)

=== "Rose UI: форма"

    Форма редактирования: поля в две колонки, обязательные поля, подсказка, кнопка удаления слева.

    ![Форма редактирования в теме Rose UI](assets/screenshots/rose-edit.png)

=== "Rose UI: просмотр"

    Карточка просмотра `DetailsBlock`.

    ![Карточка просмотра в теме Rose UI](assets/screenshots/rose-show.png)

=== "TailAdmin"

    Тема `tailadmin`: токены TailAdmin v2 на Tailwind CSS v4.

    ![Список в теме TailAdmin](assets/screenshots/tailadmin-list.png)

=== "Tailwind"

    Тема `tailwind`: штатная палитра Tailwind без своих токенов.

    ![Список в теме Tailwind](assets/screenshots/tailwind-list.png)

    ![Форма редактирования в теме Tailwind](assets/screenshots/tailwind-edit.png)

Темы выбираются в конфиге, подробнее в разделе [Темы](themes.md).

## С чего начать

1. [Установка и первая страница](getting-started.md): `composer require`, регистрация бандла, таблица и форма за несколько минут.
2. [Конфигурация](configuration.md): все опции `page_render` со значениями по умолчанию.
3. [Темы](themes.md): выбор темы, тёмная схема, свой фирменный цвет, своя сборка Tailwind, CSP.
4. Руководство: [Страница и блоки](pages-and-blocks.md), [Таблицы](tables.md), [Формы](forms.md),
   [Действия](actions.md), [Значения и форматтеры](formatters.md), [Вкладки и Turbo](tabs-and-turbo.md).
5. Расширение: [Свои шаблоны и оформление](customization.md), [Свои блоки, форматтеры, виджеты](extending.md),
   [JavaScript](javascript.md).
6. Справка: [Безопасность](security.md), [Пример CRUD](example-crud.md), [Архитектура](ARCHITECTURE.md).

Исходный код и отчёты об ошибках: [github.com/Ivan08/page-render-bundle](https://github.com/Ivan08/page-render-bundle).
Лицензия MIT.

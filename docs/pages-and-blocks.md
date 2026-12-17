# Страница и блоки

Страница админки собирается в контроллере из PHP-объектов. Контроллер создаёт `Page`, добавляет в неё блоки
и возвращает. Бандл сам превращает `Page` в HTML-ответ. Отдельный Twig-шаблон под каждый роут не нужен.

Эта страница описывает:

- `Page`: все методы, статус ответа, рендеринг и зарезервированные имена;
- хлебные крошки;
- общие свойства блоков: `id` и `cssClass`;
- блоки-контейнеры и простые блоки: `SectionBlock`, `GridBlock`, `ActionBarBlock`, `AlertBlock`, `TemplateBlock`, `DetailsBlock`.

Таблицы, формы и вкладки описаны на своих страницах: [Таблицы](tables.md), [Формы](forms.md),
[Вкладки и Turbo](tabs-and-turbo.md).

## Первая страница { #first-page }

```php
<?php

namespace App\Controller;

use App\Repository\UserRepository;
use PageRender\Action\Action;
use PageRender\Block\AlertBlock;
use PageRender\Block\TableBlock;
use PageRender\Page\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;

final class UserListController extends AbstractController
{
    #[Route('/admin/users', name: 'app_user_index', methods: ['GET'])]
    public function __invoke(UserRepository $users): Page
    {
        return Page::create('Пользователи')
            ->activeMenu('users')
            ->breadcrumb('Пользователи')
            ->actions(Action::create('app_user_new'))
            ->add(
                AlertBlock::info('Показаны только активные пользователи.'),
                TableBlock::create($users->findActive())
                    ->column('Имя', 'name')
                    ->column('Email', 'email'),
            );
    }
}
```

Что здесь происходит:

1. Контроллер возвращает не `Response`, а `Page`.
2. Листенер события `kernel.view` замечает `Page` и вызывает `PageRenderer::renderResponse()`.
3. Бандл рендерит шаблон страницы (по умолчанию `@PageRender/page.html.twig`). Он наследует ваш layout и выводит заголовок, хлебные крошки, действия и блоки.

## Page { #page }

`Page` создаётся фабрикой `Page::create()`. Все остальные методы fluent: возвращают ту же страницу.
Конструктор закрыт, поэтому `new Page()` не работает.

| Метод | Что делает |
|---|---|
| `Page::create(string|TranslatableInterface $title)` | Создаёт страницу с заголовком. Заголовок выводится в `<h1>` и в `<title>` |
| `title($title)` | Меняет заголовок после создания |
| `activeMenu(?string $key)` | Ключ пункта меню. Бандл ничего с ним не делает: он доступен вашему layout как `page.activeMenu` |
| `breadcrumb($label, ?string $route = null, array $params = [], ?string $url = null)` | Добавляет хлебную крошку, см. [Хлебные крошки](#breadcrumbs) |
| `withoutRootBreadcrumb()` | Убирает для этой страницы корневую крошку из конфига |
| `actions(Action|Dropdown ...$actions)` | Кнопки в шапке страницы, рядом с заголовком. См. [Действия](actions.md) |
| `add(BlockInterface ...$blocks)` | Добавляет блоки в порядке вызова. Можно вызывать несколько раз |
| `stylesheet(string ...$paths)` | Подключает CSS-файлы, см. [Ресурсы](#assets) |
| `script(string ...$paths)` | Подключает JS-файлы, см. [Ресурсы](#assets) |
| `turboFrame(?string $id)` | Оборачивает блоки в `<turbo-frame>`, см. [Вкладки и Turbo](tabs-and-turbo.md) |
| `with(string $name, mixed $value)` | Добавляет переменную в шаблоны страницы и блоков, см. [Зарезервированные имена](#reserved-names) |
| `template(?string $template)` | Свой шаблон страницы только для этой страницы (вместо `page_render.template`) |
| `status(?int $status)` | Явный HTTP-статус ответа (100–599), см. [Статус ответа](#status) |
| `walkBlocks()` | Генератор: обходит все блоки в глубину, включая вложенные |
| `findBlock(string $id)` | Находит блок по `id` на любой глубине или возвращает `null` |

Свойства страницы доступны для чтения: `title`, `activeMenu`, `breadcrumbs`, `rootBreadcrumb`, `actions`, `blocks`,
`stylesheets`, `scripts`, `turboFrame`, `vars`, `template`, `status`. Изменять их напрямую нельзя: используйте методы.

Заголовок и метки принимают строку или `TranslatableInterface`. Строка выводится как есть, а `TranslatableInterface`
переводится:

```php
use Symfony\Component\Translation\TranslatableMessage;

Page::create(new TranslatableMessage('user.list.title', [], 'admin'));
```

!!! note "Заголовок и хлебные крошки"
    Если у страницы пустой заголовок, нет хлебных крошек и нет действий, шапка не выводится вообще.

### Хлебные крошки { #breadcrumbs }

```php
Page::create($post->getTitle())
    ->breadcrumb('Статьи', 'app_post_index')                          // роут
    ->breadcrumb('Архив', 'app_post_archive', ['year' => 2026])       // роут с параметрами
    ->breadcrumb('Документация', url: 'https://example.com/docs')     // готовый URL
    ->breadcrumb($post->getTitle());                                  // последняя: текущая страница
```

Правила:

- У крошки либо `route`, либо `url`, но не оба сразу. Оба сразу или `params` без `route` дают `InvalidArgumentException`.
- Последняя крошка считается текущей страницей. Она выводится текстом с `aria-current="page"`, ссылки у неё нет.
- Параметры роута крошки: скаляры, `BackedEnum` или `\Stringable`. Строки таблицы тут нет, поэтому `Row::path()` и замыкания не работают.
- Небезопасный `url` (`javascript:`, `data:`) не вызывает ошибку: крошка выводится текстом без ссылки.
- Одинаковые подписи допустимы.

**Корневая крошка** задаётся в конфиге `page_render.breadcrumbs.root` (см. [Конфигурация](configuration.md)).
Она добавляется перед крошками страницы. Отключить её для одной страницы можно так: `->withoutRootBreadcrumb()`.

!!! warning "Страница без крошек"
    Если у страницы нет собственных крошек, цепочка не выводится совсем, даже при настроенной корневой крошке.
    Одна корневая крошка была бы ошибочно помечена как текущая страница. Добавьте хотя бы одну крошку,
    например `->breadcrumb('Главная')`.

### Статус ответа { #status }

Статус выбирается по порядку:

1. `Page::status()`, если он задан.
2. Статус переданного `Response`, если он не 200. Это работает только при ручном вызове `PageRenderer::renderResponse()`.
3. **422**, если на странице есть отправленная невалидная форма.
4. Иначе 200.

Код 422 нужен, чтобы Turbo и браузеры показали ошибки формы вместо редиректа. Поэтому в контроллере формы
не нужно ничего делать специально:

```php
$form->handleRequest($request);

if ($form->isSubmitted() && $form->isValid()) {
    // ... сохранить
    return $this->redirectToRoute('app_user_show', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
}

// Невалидная форма уйдёт с кодом 422 сама.
return Page::create('Новый пользователь')->add(FormBlock::create($form));
```

Бандл ищет 422 среди всех блоков страницы, в том числе вложенных во вкладки и секции. Условие: блок реализует
`FormAwareBlockInterface` (`FormBlock` и `TabbedFormBlock` его реализуют), а его форма отправлена и невалидна.
Фильтр над таблицей (`FormBlock::filter()`) тоже форма: невалидный GET-фильтр даст 422.

Явный статус нужен редко, например `->status(Response::HTTP_ACCEPTED)`. Он выигрывает у 422.

### Зарезервированные имена { #reserved-names }

`Page::with()` передаёт значение во все шаблоны: шаблон страницы, layout и каждый блок.

```php
Page::create('Заказ')->with('order', $order)->with('currency', 'RUB');
```

```twig
{# в своём шаблоне #}
{{ order.number }} {{ currency }}
```

Некоторые имена бандл занимает сам. Их список лежит в константе `Page::RESERVED_VARIABLES`:

| Имя | Что это |
|---|---|
| `page` | объект `Page` |
| `page_render` | модель представления страницы (`PageView`) |
| `block` | текущий блок |
| `layout` | зарезервировано бандлом |
| `app` | глобальная переменная Symfony |
| `_self`, `_context`, `_charset` | служебные переменные Twig |

Имя должно подходить под `[A-Za-z_][A-Za-z0-9_]*`. Зарезервированное или некорректное имя в `with()` даёт
`InvalidArgumentException`. Те же правила действуют для `TemplateBlock::with()`.
У `TemplateTab` и `Format::template()` свои короткие списки, они описаны на соответствующих страницах.

### Ресурсы { #assets }

Если странице нужен свой CSS или JS, объявите его:

```php
Page::create('Статистика')
    ->stylesheet('css/stats.css')
    ->script('js/stats.js', 'https://cdn.example.com/chart.js');
```

- Пути передаются в Twig-функцию `asset()`: относительные пути из `public/` или абсолютные URL.
- Допустимы только относительные пути и `http(s)`. Другое (`javascript:`) даёт `InvalidArgumentException` при рендеринге.
- Повторы отбрасываются.
- Ресурсы блоков (`TemplateBlock::script()`, виджеты форм) добавляются только на страницы, где блок есть.
- Скрипт бандла `page-render.js` подключается последним, если `page_render.script: true`.

## Рендеринг: kernel.view и PageRenderer { #rendering }

### Листенер kernel.view { #listener }

В обычном случае вы ничего не вызываете. Бандл регистрирует подписчика на `kernel.view`
(`PageRender\Rendering\PageViewListener`). Если контроллер вернул `Page`, подписчик превращает её
в `Response` через `PageRenderer::renderResponse()`. Всё остальное, что вернул контроллер, подписчик не трогает.

Поэтому допустим смешанный тип результата:

```php
public function __invoke(Request $request): Page|RedirectResponse
```

### PageRenderer { #page-renderer }

Для ручного рендеринга внедрите сервис `PageRender\Rendering\PageRenderer`. Он автоматически доступен
для автовайринга.

| Метод | Результат |
|---|---|
| `render(Page $page, ?Request $request = null): string` | HTML страницы. Запрос по умолчанию берётся из `RequestStack` |
| `renderResponse(Page $page, ?Request $request = null, ?Response $response = null): Response` | Готовый `Response` со статусом и заголовками |
| `renderBlock(BlockInterface $block, ?Page $page = null): string` | HTML одного блока, без layout |
| `createView(Page $page, ?Request $request = null): PageView` | Модель представления: заголовок, крошки, действия, ресурсы |
| `PageRenderer::isFrameRequest(Page $page, ?Request $request): bool` | Запрос пришёл из `<turbo-frame>` этой страницы |

Когда это нужно:

=== "Свой Response"

    Добавить заголовок или другой статус к ответу страницы:

    ```php
    use PageRender\Rendering\PageRenderer;
    use Symfony\Component\HttpFoundation\Response;

    #[Route('/admin/report', name: 'app_report')]
    public function __invoke(PageRenderer $renderer): Response
    {
        $page = Page::create('Отчёт')->add(/* ... */);

        return $renderer->renderResponse($page, response: new Response(headers: ['Cache-Control' => 'no-store']));
    }
    ```

=== "Частичный ответ"

    Отдать только таблицу, например для `fetch()`:

    ```php
    #[Route('/admin/users/table', name: 'app_user_table')]
    public function table(PageRenderer $renderer, UserRepository $users): Response
    {
        $table = TableBlock::create($users->findActive())->id('users')->column('Имя', 'name');

        return new Response($renderer->renderBlock($table));
    }
    ```

=== "HTML в строку"

    Получить HTML для письма или файла:

    ```php
    $html = $renderer->render($page, $request);
    ```

Правила `renderResponse()`:

- `Content-Type: text/html; charset=…` ставится, только если у ответа его ещё нет.
- Для страницы с `turboFrame()` добавляется `Vary: Turbo-Frame`: один и тот же URL отдаёт либо страницу, либо только фрейм.
- Если запрос содержит заголовок `Turbo-Frame`, равный `Page::turboFrame()`, рендерится только фрейм без layout, шапки и ресурсов.

`renderBlock()` рендерит блок в изолированном контексте. Переменная `page_render` в нём всегда `null`.
Переменные `Page::with()` блок увидит, только если вы передали страницу вторым аргументом.

### Шаблон и layout { #layout }

- Шаблон страницы по умолчанию: `@PageRender/page.html.twig`. Он наследует layout из `page_render.layout`
  и заполняет его блоки `title`, `stylesheets`, `body`, `javascripts`.
- Если в вашем layout нет какого-то из этих блоков, `PageRenderer` бросает `LogicException` со списком недостающих.
  Twig молча отбросил бы чужие блоки, и страница получилась бы пустой.
- Если блоки в layout называются иначе, задайте свой шаблон страницы: глобально через `page_render.template`
  или для одной страницы через `Page::template()`.

Подробности и примеры шаблонов: [Конфигурация](configuration.md) и [Свои шаблоны и оформление](customization.md).

## Общее для всех блоков { #block-basics }

Блок хранит только данные. Шаблон блока рендерит их, а сервисы (URL, CSRF, переводы, права)
подключаются в Twig-рантаймах. Поэтому блоки создаются фабриками и `new` без DI.

| Блок | Назначение | Страница |
|---|---|---|
| `TableBlock` | таблица данных | [Таблицы](tables.md) |
| `FormBlock` | форма Symfony или фильтр | [Формы](forms.md) |
| `TabbedFormBlock` | форма с вкладками | [Формы](forms.md) |
| `TabsBlock` + `TabPanel` | вкладки с блоками внутри | [Вкладки и Turbo](tabs-and-turbo.md) |
| `DetailsBlock` | карточка просмотра «метка — значение» | эта страница |
| `SectionBlock` | карточка с заголовком и вложенными блоками | эта страница |
| `GridBlock` | сетка из 1–4 колонок | эта страница |
| `ActionBarBlock` | панель кнопок | эта страница |
| `AlertBlock` | сообщение | эта страница |
| `TemplateBlock` | ваш Twig-шаблон как блок | эта страница |

### id и cssClass { #id-and-css-class }

Все блоки наследуют `AbstractBlock` и имеют два общих метода:

| Метод | Что делает |
|---|---|
| `id(string $id)` | Задаёт стабильный DOM id |
| `cssClass(?string $class)` | Добавляет CSS-классы корневому элементу блока. Пустая строка и `null` убирают классы |

```php
TableBlock::create($rows)->id('users')->cssClass('mt-6 shadow-lg');
```

Что нужно знать про `id`:

- Допустимый формат: буква, затем буквы, цифры, `_` и `-` (`^[A-Za-z][A-Za-z0-9_-]*$`). Иначе `InvalidArgumentException`.
- Если id не задан, он генерируется при первом чтении: `pr-<тип>-<случайный hex>`, например `pr-table-3fa9c20b1d`.
  Id **случайный и меняется при каждом запросе**. Это сделано намеренно: ответ Turbo-фрейма не должен
  совпасть с id уже открытой страницы.
- Задавайте `id()` у всего, на что вы ссылаетесь: стили, тесты, JS, `Page::findBlock()`, якоря.
- Id используется для DOM-id вложенных элементов: `{id}-title`, у вкладок `{id}-tab-{tabId}` и `{id}-panel-{tabId}`.
- Если на странице несколько одинаковых блоков (две таблицы, два набора вкладок), у них должны быть разные id.

`cssClass` попадает на корневой элемент блока: у `TableBlock`, `DetailsBlock`, `SectionBlock`, `FormBlock`, `TabbedFormBlock`, `GridBlock`,
`ActionBarBlock`, `AlertBlock`, `TabsBlock`. В `TemplateBlock` корневой элемент рисуете вы: класс доступен как `block.cssClass`.

Классы Tailwind из `cssClass()` попадают в страницу, но готовый CSS темы собран только из классов шаблонов бандла.
Если нужны утилиты, которых там нет, подключайте свою сборку Tailwind: см. [Темы](themes.md).

### Изоляция контекста { #isolation }

Каждый блок рендерится в **изолированном контексте**. Шаблон блока получает ровно:

- `block`: сам блок;
- `page`: объект `Page` (`null`, если блок рендерится отдельно);
- `page_render`: модель представления страницы (или `null`);
- переменные из `Page::with()`.

Остальные переменные вызывающего шаблона в блок не попадают. Вложенные блоки выводятся функцией
`page_render_block(child)`: она тоже создаёт изолированный контекст.

Следствия:

- В шаблоне блока нельзя полагаться на переменные layout или на то, что определил родительский блок.
- Нужные данные передавайте через `Page::with()` или через переменные `TemplateBlock`.

## SectionBlock { #section-block }

Карточка с заголовком, описанием, кнопками в шапке и дочерними блоками.

```php
use PageRender\Action\Action;
use PageRender\Block\SectionBlock;
use PageRender\Block\TableBlock;

SectionBlock::create('Счета')
    ->description('Выставленные за последние 12 месяцев')
    ->actions(Action::link('Экспорт', 'app_invoice_export'))
    ->add(
        TableBlock::create($invoices)->card(false)->column('Номер', 'number'),
    );
```

| Метод | Что делает |
|---|---|
| `SectionBlock::create(string|TranslatableInterface|null $title = null)` | Создаёт карточку. Без заголовка шапка выводится, только если есть описание или действия |
| `title($title)` | Меняет заголовок |
| `description($description)` | Текст под заголовком |
| `actions(Action|Dropdown ...$actions)` | Кнопки в шапке карточки |
| `add(BlockInterface ...$blocks)` | Дочерние блоки по порядку |

Заметки:

- Кнопки шапки рендерятся **без строки**. Параметры роутов должны быть конкретными: `Row::path()` здесь вызовет `LogicException`.
- Таблицу внутри секции делайте без собственной рамки: `->card(false)`. Иначе получится карточка в карточке.
- `SectionBlock` реализует `ContainerBlockInterface`, поэтому ресурсы и состояние форм вложенных блоков учитываются на всей странице.

## GridBlock { #grid-block }

Адаптивная сетка из дочерних блоков.

```php
use PageRender\Block\GridBlock;

GridBlock::create(3)
    ->addSpanning($orderDetails, 2)       // шире: две колонки из трёх
    ->add($customerSection, $deliverySection);
```

| Метод | Что делает |
|---|---|
| `GridBlock::create(int $columns = 2)` | Число колонок на широких экранах, от 1 до 4. Иначе `InvalidArgumentException` |
| `add(BlockInterface ...$blocks)` | Блоки в одну колонку каждый |
| `addSpanning(BlockInterface $block, int $span)` | Блок на несколько колонок, `span` от 1 до числа колонок сетки. Иначе `InvalidArgumentException` |

Как сетка ведёт себя на экранах:

- Телефон: одна колонка.
- Средние экраны (`md`): две колонки.
- Широкие (`xl`): заданное число колонок.
- `span` больше 1 делает блок шире на средних экранах и выше.

Константа `GridBlock::MAX_COLUMNS` равна 4.

## ActionBarBlock { #action-bar-block }

Панель кнопок: левая группа и правая группа.

```php
use PageRender\Action\Action;
use PageRender\Block\ActionBarBlock;

ActionBarBlock::create()
    ->start(Action::back('app_user_index'))
    ->end(
        Action::edit('app_user_edit', ['id' => $user->getId()]),
        Action::delete('app_user_delete', ['id' => $user->getId()]),
    );
```

| Метод | Что делает |
|---|---|
| `ActionBarBlock::create()` | Создаёт пустую панель |
| `start(Action|Dropdown ...$actions)` | Добавляет действия в левую группу |
| `end(Action|Dropdown ...$actions)` | Добавляет действия в правую группу |

- Скрытые действия (`visibleIf`, `grantedIf`) убираются. Если не осталось ни одного, вся панель не выводится.
- Действия рендерятся без строки: передавайте конкретные параметры роутов, `Row::path()` не подойдёт.
- POST-действие, например `Action::delete()`, выводится отдельной маленькой формой с CSRF-токеном. См. [Действия](actions.md).

## AlertBlock { #alert-block }

Сообщение четырёх видов: `info`, `success`, `warning`, `danger`.

```php
use PageRender\Action\Icon;
use PageRender\Block\AlertBlock;

AlertBlock::warning('Импорт ещё выполняется.', 'Импорт')->dismissible();
AlertBlock::success('Настройки сохранены.');
AlertBlock::danger('Не удалось подключиться к серверу.')->icon(Icon::Lock);
```

| Метод | Что делает |
|---|---|
| `AlertBlock::info($message, $title = null)` | Информационное сообщение |
| `AlertBlock::success($message, $title = null)` | Успех |
| `AlertBlock::warning($message, $title = null)` | Предупреждение |
| `AlertBlock::danger($message, $title = null)` | Ошибка |
| `dismissible(bool $dismissible = true)` | Добавляет кнопку закрытия. Нужен `page-render.js` |
| `icon(Icon|string|null $icon)` | Заменяет иконку вида; `null` убирает иконку |
| `getRole(): string` | `alert` для danger и warning, `status` для info и success |

- Иконки по умолчанию: `success` — галочка, `warning` и `danger` — предупреждение, `info` — информация.
- Сообщение и заголовок выводятся как **обычный текст**: HTML в них экранируется.
- Роль `alert` озвучивается скринридером сразу, `status` вежливо дожидается паузы.
- Имя иконки в строке: строчные буквы, цифры и дефисы. Иначе `InvalidArgumentException`.

!!! note "Flash-сообщения"
    Сообщения из `$this->addFlash('success', '…')` выводятся layout бандла автоматически как закрываемые алерты.
    Если вы пишете свой layout, подключите `@PageRender/components/flashes.html.twig` (см. [Свои шаблоны и оформление](customization.md)).

## TemplateBlock { #template-block }

Подключает ваш Twig-шаблон как блок. Это способ вывести то, для чего в бандле нет готового блока:
график, виджет, произвольную вёрстку.

```php
use PageRender\Block\TemplateBlock;

TemplateBlock::create('admin/stats/_chart.html.twig', ['data' => $data])
    ->id('stats-chart')
    ->script('js/chart.js')
    ->stylesheet('css/chart.css');
```

```twig
{# templates/admin/stats/_chart.html.twig #}
<section id="{{ block.id }}" class="rounded-lg border p-4 {{ block.cssClass }}">
    <h2>Продажи за {{ data.year }}</h2>
    <canvas data-chart="{{ page_render_json(data.series) }}"></canvas>
</section>
```

| Метод | Что делает |
|---|---|
| `TemplateBlock::create(string $template, array $vars = [])` | Шаблон приложения и его переменные |
| `with(string $name, mixed $value)` | Добавляет переменную |
| `stylesheet(string ...$paths)` | CSS, который нужен шаблону |
| `script(string ...$paths)` | JS, который нужен шаблону |

Шаблон подключается **без контекста вызывающего**. Он получает:

- переменные страницы (`Page::with()`);
- переменные блока (`vars`);
- `block`: сам блок (`block.id`, `block.cssClass`);
- `page` и `page_render`.

Правила:

- Корневой элемент выводит ваш шаблон. Задайте ему `id="{{ block.id }}"`, если нужен якорь.
- Пустое имя шаблона даёт `InvalidArgumentException`.
- Зарезервированные имена переменных (см. [Зарезервированные имена](#reserved-names)) недопустимы.
- Автоэкранирование Twig работает как обычно. Для данных пользователя не используйте `|raw`.
- Ресурсы добавляются на страницу один раз и только если блок на ней есть.

## DetailsBlock { #details-block }

Карточка просмотра одного объекта: список «метка — значение» (`<dl>`).

```php
use PageRender\Action\Action;
use PageRender\Block\DetailsBlock;
use PageRender\Formatter\Format;
use PageRender\Value\Row;

DetailsBlock::create($order)
    ->title('Заказ')
    ->description('Основные данные')
    ->columns(2)
    ->field('Номер', 'number')
    ->field('Клиент', 'customer.name', Format::route('app_customer_show', ['id' => Row::path('customer.id')]))
    ->field('Сумма', 'total', Format::number(2, suffix: "\u{00A0}₽"))->help('С учётом НДС')
    ->field('Менеджер', 'manager.email', Format::email())->grantedIf('ROLE_SALES_LEAD')
    ->row('Комментарий', $note)
    ->actions(Action::edit('app_order_edit', ['id' => Row::path('id')]));
```

### Предмет (subject) { #details-subject }

`DetailsBlock::create(mixed $subject = null)` принимает объект или массив, из которого читаются поля.
Предмет играет роль «строки»:

- пути и замыкания `field()` читают значения из него;
- `Row::path('id')` в действиях и форматтерах читает из него же;
- `grantedIf()` без явного предмета проверяет права именно на него.

Если предмет `null`, все поля выводятся как пустое значение (по умолчанию «—»).

### Методы { #details-methods }

| Метод | Что делает |
|---|---|
| `title($title)` | Заголовок карточки |
| `description($description)` | Текст под заголовком |
| `field($label, string|\Closure $path, FormatterInterface ...$formatters)` | Поле: значение читается из предмета |
| `row($label, mixed $value, FormatterInterface ...$formatters)` | Поле с явным значением, не из предмета |
| `addItem(DetailsItem ...$items)` | Добавляет готовые элементы `DetailsItem::field()` / `DetailsItem::value()` |
| `help(?string $help)` | Подсказка под значением **последнего добавленного** поля |
| `grantedIf(?string $attribute, mixed $subject = null)` | Показывает **последнее добавленное** поле, только если пользователю разрешено |
| `actions(Action|Dropdown ...$actions)` | Кнопки в шапке карточки. Предмет блока передаётся как строка |
| `columns(int $columns)` | 1 или 2 колонки, иначе `InvalidArgumentException` |
| `emptyMessage($message)` | Текст, если нет видимых полей. По умолчанию переведённое «Нет данных» |

- `help()` и `grantedIf()` без предварительного `field()`/`row()` бросают `LogicException`.
- `columns(1)`: метка рядом со значением. `columns(2)`: две колонки элементов на средних экранах и шире.
- Путь: строка с точками (`author.address.city`) или замыкание `fn ($subject) => …`.
- Опечатка в пути даёт `UnreadablePathException` при рендеринге, а не пустую ячейку. Подробнее о путях: [Значения и форматтеры](formatters.md).
- Метки и подсказки выводятся как текст (экранируются). Значения идут через форматтеры.
- `grantedIf()` без второго аргумента проверяет предмет блока. Явный второй аргумент, в том числе `null`, заменяет предмет.
  Для проверки нужен `symfony/security-bundle`, иначе `LogicException`.

```php
DetailsBlock::create($user)
    ->field('Роли', fn (User $u) => $u->getRoles(), Format::badges())
    ->field('Создан', 'createdAt', Format::date('d.m.Y H:i'))
    ->row('Сформировано', new \DateTimeImmutable(), Format::date('H:i'))
    ->emptyMessage('Нет данных о пользователе');
```

!!! warning "grantedIf только скрывает"
    `grantedIf()` убирает поле из HTML. Он не защищает данные: проверяйте права и в контроллере.
    Подробнее: [Безопасность](security.md).

## Типичные ошибки { #pitfalls }

- **Нет `id()` у блока, на который ссылаетесь.** Автоматический id меняется от запроса к запросу.
- **`Row::path()` вне строки.** В `Page::actions()`, `SectionBlock::actions()` и `ActionBarBlock` строки нет. Передайте конкретное значение: `['id' => $user->getId()]`.
- **Две одинаковые таблицы или группы вкладок без `id()` и разных параметров.** У таблиц разные параметры страницы и сортировки (см. [Таблицы](tables.md)).
- **Таблица внутри `<form>`.** POST-действия строк рендерятся отдельными формами, а вложенные `<form>` недопустимы.
- **`with('page', …)`.** Зарезервированное имя, будет `InvalidArgumentException`.
- **Layout без блоков `title`, `stylesheets`, `body`, `javascripts`.** Исправьте layout или укажите свой `page_render.template`.
- **Ожидание, что `activeMenu()` подсветит пункт.** Бандл только передаёт ключ в layout. Подсветку делает ваш шаблон меню.

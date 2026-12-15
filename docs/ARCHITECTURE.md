# PageRender: архитектура и контракты

Документ описывает внутреннее устройство бандла и договорённости, на которые опираются все его части.
Пользовательская документация лежит в `README.md`.

## Идея

Контроллер описывает страницу объектами и возвращает `Page`. Бандл рендерит её одним шаблоном страницы,
а каждый блок рендерится своим шаблоном. Отдельный Twig-шаблон для каждого роута не нужен.

```php
#[Route('/admin/users', name: 'app_user_index')]
public function index(Request $request, UserRepository $users, DoctrinePaginator $paginator): Page
{
    $result = $paginator->paginate($users->createQueryBuilder('u'), Pagination::fromRequest($request), Sort::fromRequest($request, ['name' => 'u.name']));

    return Page::create('Пользователи')
        ->breadcrumb('Пользователи')
        ->action(Action::create('app_user_new'))
        ->add(TableBlock::fromResult($result)
            ->column('Имя', 'name')->sortable()
            ->column('Статус', 'status', Format::badge(['active' => Variant::Success]))
            ->rowActions(Action::edit('app_user_edit', ['id' => Row::path('id')]), Action::delete('app_user_delete', ['id' => Row::path('id')])));
}
```

## Принципы

1. **Одна граница экранирования.** Значение проходит путь `ValueAccessor` → форматтеры → `ValueRenderer::render()`, на выходе получается `Twig\Markup`.
   Экранируется всё, кроме `Twig\Markup`. Форматтер, который возвращает Markup, обязан сам экранировать каждый
   кусок данных: через `PageRender\Value\Html` или через Twig-шаблон (`FormatContext::render()`).
   **В шаблонах бандла нет `|raw`**, кроме вывода Markup, который сделан самим бандлом. Атрибуты из массивов
   выводятся только через `page_render_attrs()`, URL из данных проходят через `Html::safeUrl()`.
2. **Блоки — это только данные.** Блок хранит конфигурацию и отдаёт имя шаблона. Работа с сервисами
   (URL, CSRF, переводы, права) выполняется в Twig-runtime и сервисах, а не в блоках. Поэтому блоки создаются через `new` или фабрики, без DI.
3. **Без зависимостей от приложения.** Никаких захардкоженных роутов, `admin/*`-шаблонов, сервисов приложения и Alpine.
   Всё, что зависит от приложения, подключается через точки расширения: свой layout, виджеты форм из конфига,
   `TemplateBlock`, `TemplateFormatter`, `CallbackFormatter`, переопределение шаблонов в `templates/bundles/PageRenderBundle/`.
4. **Опциональные компоненты.** `symfony/form`, `symfony/security-csrf`, `symfony/security-core` и `doctrine/orm` не обязательны.
   Без них соответствующие возможности выдают понятное `LogicException` с подсказкой, что установить.
5. **Строгие шаблоны.** Шаблоны работают при `strict_variables: true`: необязательные переменные читаются через `|default` или `is defined`.
6. **Метки.** Везде, где принимается метка, тип `string|TranslatableInterface`: строка выводится как есть,
   `TranslatableInterface` переводится. Метки самого бандла хранятся в домене `PageRenderBundle` (`translations/PageRenderBundle.{ru,en}.yaml`).
7. **Неизменяемость после рендера не требуется.** Билдеры fluent и мутабельные (`static` return), свойства доступны
   для чтения как `public private(set)`. Twig читает их напрямую (`block.title`).

## Структура

```
assets/page-render.css        Tailwind v4: @source "../templates" + служебные стили
assets/tailadmin-theme.css    токены TailAdmin v2 (@theme), для приложений без TailAdmin
config/services.php           ядро; области регистрируют сервисы в config/services/<area>.php
public/page-render.js         поведение (vanilla JS, без зависимостей, CSP-friendly)
templates/                    @PageRender/...
translations/                 домен PageRenderBundle
src/
  PageRenderBundle.php        конфигурация (AbstractBundle)
  Exception/                  ExceptionInterface, InvalidArgumentException, LogicException, UnreadablePathException, UnrenderableValueException
  Value/                      Html, ValueAccessor, ValueRenderer, Row, RowPath
  Formatter/                  FormatterInterface, FormatContext, встроенные форматтеры, Format (фасад)
  Action/                     Action, Dropdown, Variant, Icon, ActionResolver, ResolvedAction, ResolvedDropdown
  Security/                   AccessChecker, CsrfTokenProvider
  Block/                      BlockInterface, AbstractBlock, *BlockInterface, все блоки
  Page/                       Page, Breadcrumbs, BreadcrumbItem
  Table/                      Column, Sort, Twig-расширение таблицы
  Pagination/                 Pagination, PaginatedResult, QueryUrlGenerator
  Bridge/Doctrine/            DoctrinePaginator
  Form/                       WidgetRegistry, WidgetDefinition, Tab, VerticalTab, Row, Field, Width, LinkTab, TemplateTab, Twig-расширение форм
  Details/                    вспомогательные классы блоков просмотра
  Rendering/                  PageRenderer, PageView, AssetCollector, BreadcrumbResolver, PageViewListener
  Twig/                       PageRenderExtension (функции ядра), ValueRuntime, ActionRuntime, BlockRuntime
```

## Ядро (готово)

### Value

- `Html::escape()`, `Html::text()` (экранированный Markup), `Html::markup()` (доверенный HTML), `Html::attributes(array)`
  (имена проверяются, `null/false` пропускаются, `true` выводится как булев атрибут, массив склеивается через пробел),
  `Html::tag(name, attrs, content, void)` (content экранируется, если это не Markup), `Html::safeUrl(url, schemes)` (null для
  небезопасных; по умолчанию разрешены относительные URL и `http/https/mailto/tel`), `Html::json(data, pretty)` (JSON_HEX_*).
- `ValueAccessor::get(row, 'a.b.c'|Closure)`. Для массивов и `ArrayAccess` отсутствующий ключ даёт null. Объекты читаются через PropertyAccess;
  null в середине пути даёт null; неинициализированное свойство даёт null; **нечитаемое свойство даёт `UnreadablePathException`**.
  `resolve(param, row, hasRow)` подставляет `RowPath` (`Row::path('id')`) и `Closure(row)`.
- `ValueRenderer::render(value, formatters, row, hasRow, path, twig): Markup`, `renderPath(row, path, formatters, twig)`,
  `toText(value)`. Текст по умолчанию:
  - `null` → `empty_value`;
  - bool → «Да/Нет»;
  - `TranslatableInterface` → перевод;
  - BackedEnum → value, UnitEnum → name;
  - даты → `date_format` в таймзоне Twig;
  - `Stringable` → строка;
  - iterable → элементы через `", "`;
  - любой другой объект → `UnrenderableValueException`.

  `translate(label)` переводит метку.

### Formatter

```php
interface FormatterInterface { public function format(mixed $value, FormatContext $context): mixed; }
```
- `$value` — результат предыдущего форматтера; `$context->original` — исходное значение.
- `FormatContext`:
  - поля `original`, `row`, `hasRow`, `path`, `twig`, `timezone`;
  - методы `text()`, `translate()`, `emptyValue()`, `dateFormat()`, `resolve(param)`, `generateUrl(route, params)` (параметры могут ссылаться на строку), `render(template, vars): Markup`.
- Текстовые форматтеры пропускают `Markup` без изменений. HTML-форматтеры ставятся в конец цепочки.

### Action

- `Action::link|post|back|cancel|create|show|edit|delete(...)` → `to(route, params, url)`, `label`, `method` (только GET/POST,
  `_method` не используется), `variant(Variant)`, `icon(Icon|string)`, `iconOnly`, `csrfTokenId(string|Closure|false|null)`,
  `confirm`, `title`, `visibleIf(Closure(row): bool)`, `grantedIf(attribute, subject?)`, `attr(array)`, `target`.
- `delete()`: POST + CSRF + подтверждение. Токен по умолчанию — `page_render.csrf_token_id`, **один на все строки**, сессия не раздувается.
  В контроллере: `#[IsCsrfTokenValid('page_render_action')]`.
- `Dropdown::create(label, icon, variant)->add(Action ...)`. Если ни одно действие не видно, dropdown скрывается.
- `ActionResolver::resolve(action, row, hasRow)` возвращает `ResolvedAction|ResolvedDropdown|null`. Действие скрывается, если оно не видно,
  если нет прав или если параметр роута из строки равен null. URL из Closure проходит через `safeUrl` (небезопасный URL скрывает действие),
  статический URL проверяется сразу (небезопасный бросает исключение).
- Шаблон `@PageRender/components/action.html.twig`, переменные `action`, `mode`, `size`, `part`:
  - `mode`:
    - `button` — кнопка;
    - `row` — компактная иконка в строке таблицы;
    - `menu` — пункт dropdown.
  - `part`:
    - `all` — POST-действие выводится маленькой самостоятельной формой;
    - `button` — только `<button form="{id}">`;
    - `form` — только скрытая `<form id="{id}">`.

  **Вложенных `<form>` нет никогда**. Внутри другой формы выводится `part: 'button'`, а `part: 'form'` ставится после закрывающего `</form>`.
- `@PageRender/components/actions.html.twig`: список (`actions`, `mode`, `size`, `part`, `class`).

### Блоки и страница

- `BlockInterface { getId(): string; getTemplate(): string; }`. `AbstractBlock` даёт `id(string)` (regex `^[A-Za-z][A-Za-z0-9_-]*$`;
  авто-id `pr-<type>-<n>`), `cssClass(?string)` и `getCssClass()`.
- `ContainerBlockInterface::getChildren(): iterable<BlockInterface>` — блок с дочерними блоками.
- `FormAwareBlockInterface::getFormView(): FormView` — блок с формой: невалидная отправленная форма даёт ответ 422.
- `AssetAwareBlockInterface::getStylesheets()/getScripts()`, `WidgetAwareBlockInterface::getWidgets()`: ассеты подключаются
  на страницу один раз и только тогда, когда блок есть на странице.
- `Page::create(title)` → `title`, `activeMenu`, `breadcrumb(label, route, params, url)`, `withoutRootBreadcrumb()`,
  `action(Action|Dropdown ...)` (шапка), `add(BlockInterface ...)`, `stylesheet/script`, `turboFrame(id)`, `with(name, value)`
  (зарезервированы: `page, block, page_render, layout, app, _self, _context, _charset`), `template(name)`, `status(int)`,
  `walkBlocks()` (обход дерева в глубину), `findBlock(id)`.
- **Контекст шаблона блока**: `block`, `page` (`Page|null`), `page_render` (`PageView|null`) и переменные `Page::with()`.
  Больше ничего не передаётся. Вложенный блок рендерится вызовом `{{ page_render_block(child) }}` (контекст изолирован).
  В тестах можно рендерить напрямую: `$twig->render($block->getTemplate(), ['block' => $block, 'page' => null, 'page_render' => null])`.

### Twig API ядра

| Функция | Назначение |
|---|---|
| `page_render_value(value, formatters = [], row = null)` | Markup значения после форматтеров |
| `page_render_path(row, path, formatters = [])` | Markup `row.path` после форматтеров |
| `page_render_text(label, params = {}, domain = null)` | строка метки (перевод для Translatable) |
| `page_render_json(data, pretty = false)` | безопасный JSON для `data-*` и `<script type="application/json">` |
| `page_render_attrs(attrs)` | ` name="value"…`: проверенные и экранированные атрибуты (с ведущим пробелом) |
| `page_render_block(block, vars = {})` | рендер блока в изолированном контексте |
| `page_render_action(action)` / `page_render_actions(list)` | действия без строки |
| `page_render_row_action(action, row)` / `page_render_row_actions(list, row)` | действия для строки |
| `page_render_is_granted(attribute, subject = null)` | проверка прав (без security-core бросает исключение, если attribute не null) |

Глобальная переменная `page_render_config` содержит `layout, template, form_theme, date_format, empty_value, pagination_window, script, script_path`.

Префиксы функций по областям:
- таблица — `page_render_table_*`, `page_render_cell`, `page_render_pagination_*`, `page_render_sort_*`;
- формы — `page_render_form_*`, `page_render_widget*`;
- просмотр и вкладки — `page_render_details_*`, `page_render_tabs_*`;
- рендер страницы — `page_render_page_*`, `page_render_breadcrumbs`.

### Тема

Классы Tailwind собраны в `@PageRender/components/_theme.html.twig`, макросы `button`, `row_action`, `menu_item`, `menu`, `badge`,
`alert`, `card*`, `link`, `muted`, `input`, `label`, `help`, `error`, `checkbox`, `tab_list`, `tab`, `vertical_tab`, `tab_error_dot`, `counter`.
Используются токены TailAdmin v2 (`brand-*`, `success-*`, `error-*`, `warning-*`, `blue-light-*`, `gray-*`, `gray-dark`,
`shadow-theme-*`, `text-theme-*`) и тёмная тема через класс `dark`. Новые макросы областей добавляются в этот же файл с
префиксом области: `table_*`, `form_*`, `details_*`, `page_*`. Значения классов не собираются конкатенацией
кусков: Tailwind должен видеть каждый класс целиком.

Иконки: `{% import '@PageRender/components/icons.html.twig' as icons %}{{ icons.icon(name_or_enum, 'size-4') }}`.
Неизвестное имя ищется в `@PageRender/icons/<name>.svg.twig` (так приложение добавляет свои иконки).

## Разметка для JS (`public/page-render.js`)

Поведение навешивается через `data-*` и делегирование событий на `document`, без inline-обработчиков.
Инициализация (синхронизация вкладок с hash) запускается на `DOMContentLoaded`, `turbo:load`, `turbo:frame-load` и `turbo:render`, повторный запуск безопасен.

**Вкладки** (ARIA tabs pattern):
```html
<div data-pr-tabs id="{tabsId}" data-pr-tabs-hash>            <!-- data-pr-tabs-hash: синхронизация с location.hash -->
  <div role="tablist" aria-label="…" aria-orientation="horizontal|vertical">
    <button type="button" role="tab" id="{tabsId}-tab-{tabId}" aria-controls="{tabsId}-panel-{tabId}"
            aria-selected="true|false" tabindex="0|-1" data-pr-tab="{tabId}" [data-pr-tab-error]>…</button>
  </div>
  <div role="tabpanel" id="{tabsId}-panel-{tabId}" aria-labelledby="{tabsId}-tab-{tabId}"
       data-pr-tab-panel="{tabId}" tabindex="0" [hidden]>…</div>
</div>
```
- Сервер выбирает начальную вкладку: первую с ошибками, иначе заданную, иначе первую.
- Клик или клавиши `←/→` (`↑/↓` для vertical), `Home/End` переключают вкладку: у выбранной ставится `aria-selected`,
  меняются `tabindex` и `hidden` у панелей. Вкладки ищутся только внутри своего `[data-pr-tabs]`, вложенные группы не затрагиваются.
- Если у группы есть `data-pr-tabs-hash`, при переключении hash меняется на `#tab={tabId}` через `history.replaceState`.
  При загрузке группа с вкладкой из hash активирует её, но только если ни у одной вкладки группы нет `data-pr-tab-error`.
  Ссылки внутри панели такой группы (тот же origin, без своего `#`) при клике получают текущий hash, поэтому после пагинации остаётся та же вкладка.
- Событие `invalid` (HTML5-валидация, фаза capture) на поле внутри скрытой панели активирует эту панель и все её родительские панели.
- `<a role="tab" href="…">` (LinkTab) — обычная ссылка, JS её не перехватывает.

**Dropdown**: `[data-pr-dropdown]` содержит `button[data-pr-dropdown-toggle][aria-expanded][aria-controls]` и `[data-pr-dropdown-menu][hidden][role=menu]`.
Клик переключает меню, клик вне меню и `Escape` закрывают его (фокус возвращается на кнопку), `↓` открывает меню и фокусирует первый пункт; одновременно открыто только одно меню.

**Подтверждение**: `form[data-pr-confirm]` (на submit) и `a[data-pr-confirm]` (на click) вызывают `confirm(text)`; при отказе действие отменяется (`preventDefault`).
Отправка через `<button form="id">` тоже вызывает submit у формы.

**Коллекции форм**:
```html
<div data-pr-collection data-prototype="{html}" data-prototype-name="__name__" data-index="{n}">
  <div data-pr-collection-items>
    <div data-pr-collection-item>… <button type="button" data-pr-collection-remove>…</button></div>
  </div>
  <button type="button" data-pr-collection-add>…</button>
</div>
```
`add` заменяет все вхождения `prototype-name` на `data-index`, увеличивает индекс и добавляет элемент; `remove` удаляет ближайший `[data-pr-collection-item]`.
Вложенные коллекции работают: обработчик ищет ближайший `[data-pr-collection]`.

**Отметить все**: `[data-pr-check-group]` с кнопками `[data-pr-check-all]` / `[data-pr-check-none]` переключает все `input[type=checkbox]` группы (и шлёт `change`).

**Ссылка строки**: `tr[data-pr-href="{url}"]`. Клик по строке вне интерактивных элементов (`a, button, input, select, textarea, label, summary, [data-pr-no-row-link]`)
открывает URL, с `Ctrl/Meta` или средней кнопкой — в новой вкладке. Для доступности в строке всё равно есть настоящая ссылка.

**Закрытие**: `[data-pr-dismiss]` удаляет ближайший `[data-pr-dismissible]` (flash-сообщения, алерты).

## Области (этап параллельной реализации)

Каждая область владеет своими файлами, регистрирует сервисы в `config/services/<area>.php` и держит тесты в
`tests/{Unit,Integration}/<Area>/`. Тестовые роуты лежат в `tests/Fixtures/Controller/<Area>Controller.php` (имена `test_<area>_*`).
Ядро (`src/{Value,Formatter/FormatterInterface,Formatter/FormatContext,Action,Security,Block/*Interface,Block/AbstractBlock,Page,Twig,Exception}`,
`config/services.php`, `components/{_theme,icons,action,actions,badge}`) меняется только при интеграции.

### Formatter (`src/Formatter/*`, `templates/formatter/*`)

`Format` — статический фасад: `Format::date()`, `Format::badge()`, ….

| Форматтер | Назначение |
|---|---|
| `DateFormatter(?format, ?timezone)` | дата в таймзоне Twig или в заданной |
| `NumberFormatter(decimals, decPoint, thousandsSep, suffix)` | число |
| `BooleanFormatter(?true, ?false)` | метки для bool |
| `BadgeFormatter(variants, labels, default)` + `::boolean()` | бейдж по значению (string/int/bool/enum) |
| `EnumLabelFormatter(labels)` | метка enum: карта, `TranslatableInterface` или метод `label()` |
| `LinkFormatter::route()/url()/value()/email()/tel()` + `->external()->title()` | ссылка; href через `safeUrl`, небезопасный URL выводится текстом |
| `TruncateFormatter(length, ellipsis, title)` | обрезка по символам (mb), полный текст в `title` |
| `ListFormatter(item, separator)` + `::badges()` | список значений |
| `KeyValueFormatter` | ассоциативный массив как `<dl>` |
| `JsonFormatter(pretty)` | `<pre>` с экранированным JSON |
| `CapitalizeFormatter` | первая буква заглавная (mb) |
| `TemplateFormatter(template, vars)` | рендер Twig-шаблона; переменные `value, original, row` + vars |
| `CallbackFormatter(Closure(value, ctx))` | произвольная функция |
| `ImageFormatter(url resolver, width, height, alt)` | `<img loading=lazy>` с `safeUrl` |
| `DefaultFormatter(text)` | замена пустого значения (null, `''`, `[]`) |

### Table (`src/Block/TableBlock.php`, `src/Table/*`, `src/Pagination/*`, `src/Bridge/Doctrine/*`, `templates/blocks/table.html.twig`, `templates/components/pagination.html.twig`, `templates/components/sort_link.html.twig`)

- `TableBlock::create(iterable rows)` и `TableBlock::fromResult(PaginatedResult)`.
- Методы `TableBlock`:
  - `title`, `description`;
  - `column(label, path|Closure|null, ...formatters)` — колонки хранятся списком, к последней добавленной колонке применяются
    `sortable(?field)`, `align()`, `nowrap()`, `columnClass()`, `grantedIf()`; либо `addColumn(Column)`;
  - `rowActions(...)`, `rowLink(Action)`, `actions(...)` (шапка), `pagination(Pagination)`, `sort(Sort)`;
  - `emptyMessage`, `showTotal`, `id`.
- `Pagination(page, perPage, total, parameter)` — VO с валидацией: page ≥ 1, perPage ≥ 1. Методы и фабрики:
  - `fromRequest(request, perPage, parameter, maxPerPage, perPageParameter)`;
  - `withTotal()` (поджимает page к последней странице), `getOffset()`, `getLastPage()`, `getFrom()/getTo()`;
  - `pages(window)` — `list<int|null>`, где `null` обозначает многоточие.
- `Sort::fromRequest(request, allowed{field => expression}, default, direction, parameter, directionParameter)` — разрешены только поля из списка.
- `QueryUrlGenerator`: `_route` + `_route_params` + текущий query + overrides (null удаляет параметр); route-параметры не перезаписываются query;
  без `_route` используется путь запроса.
- `DoctrinePaginator::paginate(QueryBuilder, Pagination, ?Sort)` возвращает `PaginatedResult` (items, pagination с total, sort).
- Twig: `page_render_cell(column, row)`, `page_render_pagination_url(pagination, page)`, `page_render_sort_url(sort|null, field, parameter?)`.

### Form (`src/Block/{FormBlock,TabbedFormBlock}.php`, `src/Form/*` кроме `WidgetRegistry`/`WidgetDefinition`, `templates/blocks/{form,form_filter,tabbed_form}.html.twig`, `templates/form/**`)

- `FormBlock::create(FormInterface|FormView)` (вертикальная форма) и `FormBlock::filter(...)` (фильтр).
  Методы: `title`, `description`, `submit(label, variant)`, `noSubmit`, `reset(Action|string url|null)`,
  `secondary(Action|Dropdown ...)`, `cancel(Action)`, `field(name, Field)`, `rows(Row|string ...)`.
- `TabbedFormBlock::create(form)`: `header(Row|string ...)`, `tab(Tab|LinkTab|TemplateTab ...)`, `active(tabId)`, footer как у `FormBlock`.
  - `Tab::create(id, label)->icon()->row(Row|string ...)` или `->tabs(VerticalTab ...)`; смешивать нельзя.
  - `VerticalTab::create(id, label)->row(...)`.
  - `Row::create(Field|string ...)`.
  - `Field::create(name)->widget()->label()->help()->width(Width)->template()->attr()->rowAttr()`.
  - `Width` (enum): Full, Half, Third, TwoThirds, Quarter, ThreeQuarters.
  - `LinkTab::create(id, label, Action|url)`, `TemplateTab::create(id, label, template, vars)`.
- Проверки: неизвестное поле → `InvalidArgumentException` со списком доступных полей; повтор поля → исключение; регулярное выражение и уникальность id вкладок.
  Поля, не размещённые явно, выводятся `form_rest()`. Root-ошибки выводятся над формой.
  Вкладки с ошибками получают `data-pr-tab-error`, и с такой вкладки начинается показ формы.
- Form theme `@PageRender/form/theme.html.twig` (`extends form_div_layout`): классы дописываются к `attr.class`; label
  чекбокса выводится один раз; expanded choice рендерится списком чекбоксов или радиокнопок; ошибки и help связаны через `aria-describedby`.
  Тема применяется внутри шаблонов блоков (`{% form_theme form with [page_render_config.form_theme] %}`).
- Виджеты: `switch`, `code`, `choice_buttons`, `collection`, а также свои из `page_render.form.widgets` (через `WidgetRegistry`).
  Блоки формы реализуют `FormAwareBlockInterface` и `WidgetAwareBlockInterface`.
- Twig: `page_render_form_*`, `page_render_widget*`.

### Details (`src/Block/{DetailsBlock,TabsBlock,TabPanel,ActionBarBlock,SectionBlock,GridBlock,TemplateBlock,AlertBlock}.php`, `src/Details/*`, `templates/blocks/{details,tabs,action_bar,section,grid,template,alert}.html.twig`)

- `DetailsBlock::create(subject)`:
  - `title`, `description`;
  - `field(label, path|Closure, ...formatters)` — значение читается из subject;
  - `row(label, value, ...formatters)` — значение передаётся явно;
  - `actions(...)` — subject выступает строкой для `Row::path`;
  - `columns(1|2)`, `emptyMessage`.
- `TabsBlock::create()->tab(TabPanel ...)->active(id)->syncHash(bool)` реализует `ContainerBlockInterface`.
  `TabPanel::create(id, label)->icon()->count(?int)->add(BlockInterface ...)->lazy(url)` (lazy — `<turbo-frame src loading=lazy>`).
- `ActionBarBlock::create()->start(...)->end(...)`, `SectionBlock::create(title)->description()->actions()->add(...)` (карточка с
  дочерними блоками), `GridBlock::create(columns)->add(...)`, `TemplateBlock::create(template, vars)`, `AlertBlock::info|success|warning|danger(message, title)`.

### Rendering (`src/Rendering/*`, `templates/{layout,page,frame,_page_content}.html.twig`, `templates/components/{breadcrumbs,page_header,flashes}.html.twig`, `public/page-render.js`)

- `PageRenderer`:
  - `render(Page, ?Request): string`;
  - `renderResponse(Page, ?Request, ?Response): Response` — статус: `page.status`, иначе 422 при отправленной невалидной форме, иначе 200;
  - `renderBlock(BlockInterface, ?Page): string`.
- Если заголовок `Turbo-Frame` совпадает с `page.turboFrame`, отдаётся только фрейм (`frame.html.twig`).
- `PageView` (переменная `page_render`) содержит:
  - `title` (строка);
  - `breadcrumbs` — список `{label, url|null, current}`;
  - `actions` (resolved);
  - `stylesheets`, `scripts` — с ассетами блоков и виджетов и `bundles/pagerender/page-render.js`;
  - `layout`, `frame`.
- `PageViewListener` (`kernel.view`): контроллер, вернувший `Page`, получает `Response`.
- `page.html.twig` наследует `page_render.layout` и заполняет блоки `title`, `stylesheets`, `body`, `javascripts`.
  Минимальный `layout.html.twig` выводит flash-сообщения.

## Тесты

- `tests/Fixtures/TestKernel`: Framework + Twig + PageRender, формы, CSRF, mock-сессия, `strict_variables`, таймзона Twig `Europe/Moscow`,
  локаль `ru`. В `tests/KernelTestCase` есть хелперы `bootKernel(config)`, `service()`, `twig()`, `pushRequest(uri, query, attributes, server)`,
  `renderString()`, `crawler()`.
- Модели для тестов: `tests/Fixtures/Model/{Item,Status,Priority}`.
- Запуск: `vendor/bin/phpunit`, `vendor/bin/phpstan analyse` (level 8).

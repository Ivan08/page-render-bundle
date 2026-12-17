# PageRender: архитектура и контракты

Документ описывает внутреннее устройство бандла и договорённости, на которые опираются все его части.
Пользовательская документация лежит в [README](https://github.com/Ivan08/page-render-bundle/blob/main/README.md) и на [сайте документации](index.md).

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
        ->actions(Action::create('app_user_new'))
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
4. **Опциональные компоненты.** `symfony/form`, `symfony/security-csrf`, `symfony/security-bundle` и `doctrine/orm` не обязательны.
   Без них соответствующие возможности выдают понятное `LogicException` с подсказкой, что установить.
5. **Строгие шаблоны.** Шаблоны работают при `strict_variables: true`: необязательные переменные читаются через `|default` или `is defined`.
6. **Метки.** Везде, где принимается метка, тип `string|TranslatableInterface`: строка выводится как есть,
   `TranslatableInterface` переводится. Метки самого бандла хранятся в домене `PageRenderBundle` (`translations/PageRenderBundle.{ru,en}.php`: PHP-массивы, поэтому `symfony/yaml` не нужен).
7. **Неизменяемость после рендера не требуется.** Билдеры fluent и мутабельные (`static` return), свойства доступны
   для чтения как `public private(set)`. Twig читает их напрямую (`block.title`).
8. **Параметры роутов** нормализуются в одном месте (`Value\RouteParameters`): BackedEnum → value, `Stringable` → строка.
   Это общее правило для действий, форматтеров-ссылок и хлебных крошек. Скрывает элемент только null в параметре из строки
   (`Row::path()`/`Closure`); статический null уходит в роутер, который отбрасывает необязательный параметр.
9. **Требования к окружению проверяются при сборке контейнера** (`DependencyInjection\RequirementsPass`):
   без `framework.assets` или `framework.translator` контейнер не собирается, а ошибка называет, что включить.
10. **Одна структура, темы — слои.**
    - Базовые шаблоны содержат структуру и логику и общие для всех тем.
    - Тема — это слой шаблонов поверх базовых плюс готовый CSS. Чаще всего слой — только файл макросов.
    - Целиком шаблон тема заменяет, только если разметка действительно другая. Тогда она наследует базовую версию
      (`@!PageRender/...`) и меняет Twig-блоки, а не копирует логику.
    - JS-контракт (`data-pr-*`, ARIA, связи id) одинаков во всех темах.

## Структура

```
bin/                          инструменты разработки: build-themes.mjs, build-rose-icons.mjs, update-rose-ui.sh
config/services.php           ядро; области регистрируют сервисы в config/services/<area>.php
public/page-render.js         поведение (vanilla JS, без зависимостей, CSP-friendly)
public/theme-head.js          data-theme (и data-style/data-sidebar Rose UI) до первой отрисовки
public/themes/                готовый CSS тем, шрифты Rose UI (собирается npm run build:css, коммитится)
templates/                    базовые шаблоны @PageRender/... (макросы базового файла = тема tailwind)
themes/core.css               служебные правила, общие для всех тем
themes/<тема>/theme.css       исходник темы для сборки Tailwind (приложения импортируют его после tailwindcss)
themes/<тема>/build.css       вход готового public/themes/<тема>.css
themes/<тема>/templates/      слой шаблонов темы (rose: макросы, тема формы, 140 иконок; tailadmin: макросы)
themes/tailadmin/tokens.css   токены TailAdmin v2 (@theme)
themes/rose/adapters.css      правила для разметки бандла, которых нет в Rose UI; forms.css — то же для форм
themes/rose/vendor/rose-ui/   исходники Rose UI без изменений (CSS, иконки, LICENSE, UPSTREAM с коммитом)
translations/                 домен PageRenderBundle
src/
  PageRenderBundle.php        конфигурация (AbstractBundle)
  Theme/                      Theme (enum тем: каталоги шаблонов, пути готового CSS и шрифтов)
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
  Twig/                       PageRenderExtension (функции ядра), ValueRuntime, ActionRuntime, BlockRuntime, ComponentHelper (иконки, rel)
  DependencyInjection/        RequirementsPass (framework.assets и framework.translator обязательны), ThemeTemplatesPass (слой темы)
```

## Ядро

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
  - методы `text()`, `translate()`, `emptyValue()`, `dateFormat()`, `resolve(param)`, `generateUrl(route, params)` (параметры могут ссылаться на строку), `render(template, vars): Markup`;
  - `withOriginal(item)` — контекст для вложенного значения: форматтеры элементов списка видят элемент как `original`.
- Текстовые форматтеры пропускают `Markup` без изменений. HTML-форматтеры ставятся в конец цепочки.
- `Format::chain(...)` (`ChainFormatter`) собирает цепочку в один форматтер, например для элементов `list()` и `keyValue()`.
- Подстановка `{value}` в шаблон URL (`url()`, `image()`) кодирует значение. Если в значении есть сегмент `.` или `..`
  или результат становится protocol-relative, ссылка или картинка не выводится и показывается текст.

### Action

- `Action::link|post|back|cancel|create|show|edit|delete(...)` → `to(route, params, url)`, `label`, `method` (только GET/POST,
  `_method` не используется), `variant(Variant)`, `icon(Icon|string)`, `iconOnly`, `csrfTokenId(string|Closure|false|null)`,
  `confirm`, `title`, `visibleIf(Closure(row): bool)`, `grantedIf(attribute, subject?)`, `attr(array)`, `target`.
- `delete()`: POST + CSRF + подтверждение. Токен по умолчанию — `page_render.csrf_token_id`, **один на все строки**, сессия не раздувается.
  Проверка в контроллере:
  - `#[IsCsrfTokenValid('page_render_action')]` — нужен SecurityBundle, иначе атрибут молча игнорируется;
  - `CsrfTokenProvider::isTokenValid(Request, ?tokenId)` — работает без него. Поле формы — `CsrfTokenProvider::FIELD` (`_token`).
- Токен по умолчанию прикладывается только к целям на том же origin: к роуту или к относительному URL (не `//host` и не `/\host`).
  POST на абсолютный или protocol-relative URL получает токен только при явном `csrfTokenId(string|Closure)`, поэтому общий токен
  не утекает на чужой хост. `Closure(row)` может вернуть null или false, чтобы не отправлять токен для этой строки.
  `mailto:`/`tel:` как цель POST отклоняются: статический URL бросает исключение, URL из Closure скрывает действие.
- `Dropdown::create(label, icon, variant)->add(Action ...)`, `Dropdown::more(Action ...)` — меню «три точки» только с иконкой.
  Если ни одно действие не видно, dropdown скрывается.
- `ActionResolver::resolve(action, row, hasRow)` возвращает `ResolvedAction|ResolvedDropdown|null`. Действие скрывается, если оно не видно,
  если нет прав или если параметр роута из строки (`Row::path()`/`Closure`) равен null. URL из Closure проходит через `safeUrl` (небезопасный URL скрывает действие),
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

- `BlockInterface { getId(): string; getTemplate(): string; }`. `AbstractBlock` даёт сеттеры `id(string)` (regex `^[A-Za-z][A-Za-z0-9_-]*$`;
  авто-id `pr-<type>-<10 hex>` случайный, чтобы ответ Turbo-фрейма не повторял id страницы, в которую он вставляется) и `cssClass(?string)`, а для чтения — свойства `block.id` и `block.cssClass`
  (`public private(set)`, id через property hook), плюс `getId()` и `getCssClass()`.
- `ContainerBlockInterface::getChildren(): iterable<BlockInterface>` — блок с дочерними блоками.
- `FormAwareBlockInterface::getFormView(): FormView` — блок с формой: невалидная отправленная форма даёт ответ 422.
- `AssetAwareBlockInterface::getStylesheets()/getScripts()`, `WidgetAwareBlockInterface::getWidgets()`: ассеты подключаются
  на страницу один раз и только тогда, когда блок есть на странице.
- `Page::create(title)` → `title`, `activeMenu`, `breadcrumb(label, route, params, url)`, `withoutRootBreadcrumb()`,
  `actions(Action|Dropdown ...)` (шапка), `add(BlockInterface ...)`, `stylesheet/script`, `turboFrame(id)`, `with(name, value)`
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
| `page_render_icon_template(name)` | шаблон иконки `@PageRender/icons/<name>.svg.twig` (встроенной, темы или приложения) или null; в debug неизвестное имя бросает `LogicException` со списком доступных иконок (файлы `icons/*.svg.twig` всех каталогов `@PageRender`) и путём для переопределения |
| `page_render_link_rel(target, url, rel = null, noreferrer = true)` | значение `rel`: `noopener` (+ `noreferrer` у ссылок) для `_blank` и для именованного target с абсолютным или protocol-relative URL; `rel` с `opener` отключает автоматические токены |
| `page_render_is_granted(attribute, subject = null)` | проверка прав (без SecurityBundle, то есть без сервиса `security.authorization_checker`, бросает исключение, если attribute не null) |

Глобальная переменная `page_render_config` содержит `layout, template, form_theme, date_format, empty_value, pagination_window, script, script_path, theme`.

Префиксы функций по областям:
- таблица — `page_render_table_*`, `page_render_cell`, `page_render_pagination_*`, `page_render_sort_*`;
- формы — `page_render_form_*`, `page_render_widget*`;
- просмотр и вкладки — `page_render_details_*`, `page_render_tabs_*`;
- рендер страницы — `page_render_page_*`, `page_render_breadcrumbs`.

### Тема

**Выбор темы.** `page_render.theme` (`Theme\Theme`): `rose` (по умолчанию), `tailadmin`, `tailwind`.

Поиск шаблонов (`ThemeTemplatesPass`):
- `@PageRender/<имя>`: переопределение приложения (`templates/bundles/PageRenderBundle/`), затем слой темы
  (`themes/<тема>/templates/`), затем базовый шаблон (`templates/`). Проход вставляет каталог слоя в вызовы `addPath`
  загрузчика TwigBundle перед каталогом бандла.
- `@PageRenderTheme/<имя>`: та же цепочка без переопределения приложения. Через неё переопределённый шаблон наследует версию темы.
- `@!PageRender/<имя>`: только базовый шаблон (так регистрирует TwigBundle).
- `twig.template_iterator` получает каталог слоя под `@PageRender` и `@PageRenderTheme`, а базовые шаблоны под `@PageRenderTheme`
  и `@!PageRender`. Так прогрев кэша компилирует и шаблоны, до которых доходят только как до родителя переопределения:
  с кэшем только для чтения они иначе не загрузились бы. Появление каталога слоя пересобирает контейнер (`FileExistenceResource`).
- Приложение может переопределить макросы частично: его `components/_theme.html.twig` расширяет
  `@PageRenderTheme/components/_theme.html.twig`, а недостающие макросы Twig ищет у родителя (`ThemeOverrideTest`).

Настройки темы доступны шаблонам как `page_render_config.theme`:
- `name`, `style`, `color_scheme`;
- пути `stylesheet`, `fonts_stylesheet` и `head_script` (null, если ресурс не подключается);
- `html_attributes`: `data-style` для Rose UI и `data-theme`, если схема зафиксирована.

`components/theme_head.html.twig` выводит эти ресурсы в `<head>`: сначала `theme-head.js` без `defer`, затем шрифты и CSS.
Тёмная тема во всех темах — `<html data-theme="dark">`, вариант `dark` объявлен через
`@custom-variant dark (&:where([data-theme='dark'], [data-theme='dark'] *))`.

**CSS.** `themes/<тема>/theme.css` подключает токены и компоненты темы, `themes/core.css` и `@source` на шаблоны.
- Для `rose` и `tailadmin` базовый файл макросов исключён (`@source not`), поэтому классы темы `tailwind` в их CSS не попадают.
- `build.css` добавляет `@import 'tailwindcss' source(none)`.
- `bin/build-themes.mjs` (Tailwind CLI 4.3.5) собирает `public/themes/<тема>.css` с лицензионным баннером,
  и копирует шрифты Rose UI (латиница и кириллица, woff2). `npm run build:css` затем запускает `bin/build-rose-icons.mjs`.
- `--check` сравнивает результат с закоммиченным. `ThemeTest` проверяет, что готовые файлы есть.

**Rose UI.**
- Исходники лежат без изменений в `themes/rose/vendor/rose-ui/` и обновляются через `bin/update-rose-ui.sh <ref>`.
- Состояние компонентов Rose берёт из ARIA (`aria-selected`, `aria-current`, `aria-sort`, `aria-invalid`, `aria-disabled`, `hidden`),
  которую шаблоны и `page-render.js` уже выставляют. Исключение — меню: `.dropdown[data-state='open']`, его ставит `page-render.js`.
- JS Rose UI бандл не использует и не подключает. Шаблоны бандла не выводят `data-rose-*`.
  Приложение может подключить Rose JS для своего каркаса (сайдбар, переключатель темы).
- Иконки Rose UI (`themes/rose/templates/icons/`, 133 + 7 алиасов имён `Icon`) генерирует `bin/build-rose-icons.mjs`.
  В шаблон попадает только SVG из фигур с простыми значениями атрибутов: числа, данные пути, цвета `none`/`currentColor`/`#hex`
  и ключевые слова. `url()`, ссылки, скрипты, стили и синтаксис Twig останавливают сборку.

**Макросы.** Базовый файл `@PageRender/components/_theme.html.twig` — тема `tailwind` на штатной палитре.
Оверлеи `tailadmin` и `rose` задают те же макросы:
- `button`, `row_action`, `menu_item`, `menu`, `badge`, `alert`, `card*`, `link`, `muted`;
- `input`, `label`, `help`, `error`, `checkbox`;
- `tab_list`, `tab`, `vertical_tab`, `tab_error_dot`, `counter` и макросы областей (`table_*`, `form_*`, `details_*`, `page_*`).

Доступность:
- фокус показывается непрозрачным контуром `focus_ring(inset)`: `focus-visible:outline-2 outline-solid outline-brand-500`,
  в тёмной теме `brand-400`. `outline-solid` обязателен, потому что `outline-hidden` в Tailwind v4 обнуляет стиль контура;
- текст ошибок и бейджей проходит WCAG AA;
- переключатель (switch) и `choice_buttons` остаются видимыми в режиме `forced-colors` (системные цвета `Canvas`, `Highlight`);
- `row_action(variant, icon_only = true)` — кнопка действия в строке таблицы. Новые макросы областей добавляются в этот же файл с
префиксом области: `table_*`, `form_*`, `details_*`, `page_*`. Значения классов не собираются конкатенацией
кусков: Tailwind должен видеть каждый класс целиком.

Базовые шаблоны не содержат классов оформления: каждое место берёт класс из своего макроса (`icon_class(context)`,
`dropdown`, `alert_content`, `card_actions`, `page_actions`, `table_pagination`, `form_row(context, width)`, `form_select`,
`form_textarea`, …), кроме служебного `sr-only`. Тема с оверлеем `themes/<тема>/templates/components/_theme.html.twig`
задаёт те же макросы с теми же аргументами, различаться могут только значения по умолчанию (`MacroParityTest`).
Макросы `page_breadcrumbs_separator`, `table_sort_indicator` и `form_required` возвращают разметку, остальные — строку
классов (пустая строка — без класса). Разметку, которую нельзя поменять классами, тема меняет блоками форм-темы
(`page_render_check_row`, `page_render_switch`, `page_render_choice_option`, `page_render_choice_button`,
`page_render_collection_*`, `page_render_input_group`, `file_widget`, `range_widget`): её оверлей `form/theme.html.twig`
наследует `@!PageRender/form/theme.html.twig`. Поля фильтра получают контекст `filter` (`form_grid`, `form_col`, `form_row`,
`label`, `input`, `form_select`, `form_textarea`); `form_col()`, вернувший `''`, убирает ячейку сетки вокруг поля.

Иконки: `{% import '@PageRender/components/icons.html.twig' as icons %}{{ icons.icon(name_or_enum, theme.icon_class('button')) }}`.
Каждая иконка — отдельный шаблон `@PageRender/icons/<name>.svg.twig`: встроенные (Heroicons) лежат в `templates/icons/`, по одному
на каждый случай `Icon`. Тема перерисовывает иконку в `themes/<тема>/templates/icons/`, приложение добавляет свою или заменяет
встроенную в `templates/bundles/PageRenderBundle/icons/<name>.svg.twig`. Шаблон выводит весь `<svg>` и начинает его с
`<svg{{ page_render_attrs(attrs) }}`; переменные: `attrs` (`class`, если он не пуст, `data-icon`, затем `aria-hidden="true"
focusable="false"` или `role="img" aria-label`), `name`, `class`, `label`. Если шаблона нет, в режиме debug бросается
`LogicException` со списком доступных иконок, а без debug ничего не выводится. Действие с ненайденной иконкой тогда показывает текстовую метку,
а не пустую кнопку.

## Разметка для JS (`public/page-render.js`)

Поведение навешивается через `data-*` и делегирование событий на `document`, без inline-обработчиков.
Скрипт не разбирает HTML-строки и не читает HTML из атрибутов: в нём нет `innerHTML` и подобных sink'ов.
Инлайн-стили он задаёт только через CSSOM (`style.setProperty`), текст атрибута `style` не пишет.
Инициализация (синхронизация вкладок с hash) запускается на `DOMContentLoaded`, `turbo:load`, `turbo:frame-load` и `turbo:render`, повторный запуск безопасен.
`window.PageRender` публикуется до первой инициализации. Если она упадёт на разметке приложения, API уже есть,
а повторно подключённый скрипт не навесит обработчики второй раз.

Контракт один для всех тем (`rose`, `tailadmin`, `tailwind`). Темы меняют только классы, а `data-pr-*`, ARIA-атрибуты,
связи `id`/`for`/`aria-*` и вложенность элементов, описанные ниже, одинаковы. `page-render.js` — единственный слой поведения
компонентов бандла во всех темах. Rose JS приложение может подключить для своей оболочки, но шаблоны бандла не выводят
`data-rose-*`, а группы вкладок бандла не кладутся в панели `[data-rose-tabs]`: селекторы Rose JS захватили бы и их.
Разметку Rose UI и других библиотек скрипт не трогает (см. вкладки и ссылку строки).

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
  меняются `tabindex` и `hidden` у панелей.
- Вкладки группы — это `role=tab` из её собственных `role=tablist`. Такой tablist лежит в `[data-pr-tabs]` вне панелей,
  вложенных групп и `[data-rose-tabs]` и содержит хотя бы одну вкладку с `data-pr-tab`. Вкладка всегда находится внутри `role=tablist`.
- Клавиши двигают фокус только по вкладкам того tablist, в котором вкладка с фокусом. Вкладки вложенных групп, tablist внутри
  панелей, вкладки Rose UI (`[data-rose-tabs]`) и других библиотек скрипт не переключает и не фокусирует, не меняет у них `aria-selected`
  и `tabindex` и не отменяет нажатия на них (`preventDefault`).
- Если у группы есть `data-pr-tabs-hash`, при переключении hash меняется через `history.replaceState` (`pushState` не используется).
  Запись группы это путь через все объемлющие hash-группы: `{outerId}/{innerId}`. Каждый сегмент кодируется `encodeURIComponent`
  (запятая и косая черта в id становятся `%2C` и `%2F`), группы без `data-pr-tabs-hash` в путь не входят.
- Hash состоит из записей через запятую, по одной на независимую hash-группу верхнего уровня (не лежащую в панели другой hash-группы):
  `#tab=orders,seo/meta`. При выборе вкладки заменяется только запись её группы верхнего уровня. Записи идут в порядке групп в документе,
  записи, которым не соответствует ни одна группа страницы, отбрасываются.
- При загрузке, `hashchange` и событиях Turbo каждая запись применяется к своим группам: к группам верхнего уровня, у которых есть вкладка
  с id первого сегмента, и к их вложенным hash-группам (сегмент своей глубины среди hash-групп). Группа с `data-pr-tab-error` у какой-либо
  вкладки hash не слушает. Запись с испорченным percent-кодированием (`#tab=%`), пустая и неизвестная запись пропускаются, остальные работают.
- Одиночный `#tab={id}` по-прежнему принимается. Если такой вкладки нет у групп верхнего уровня, она ищется во вложенных
  hash-группах, и активируются все её родительские панели (кроме групп, где видна вкладка с ошибками).
- Запись находит группу по id вкладки, поэтому id вкладок в разных hash-группах верхнего уровня должны различаться.
- Ссылки внутри панелей (тот же origin, без своего `#`) при клике получают hash целиком: путь своей группы и записи остальных групп,
  поэтому после пагинации во всех группах и на всех уровнях остаются те же вкладки.
- Событие `invalid` (HTML5-валидация, фаза capture) на поле внутри скрытой панели активирует эту панель и все её родительские панели.
- `<a role="tab" href="…">` (LinkTab) — обычная ссылка, JS её не перехватывает.

**Dropdown**: `[data-pr-dropdown]` содержит `button[data-pr-dropdown-toggle][aria-expanded][aria-controls]` и `[data-pr-dropdown-menu][hidden][role=menu]`.
Клик переключает меню, клик вне меню и `Escape` закрывают его (фокус возвращается на кнопку), `↓` открывает меню и фокусирует первый пункт; одновременно открыто только одно меню.
Состояние для CSS темы:
- При открытии JS ставит на `[data-pr-dropdown]` атрибут `data-state="open"`, при закрытии `data-state="closed"`.
  В серверной разметке он не нужен. Атрибут ставится до измерения меню, поэтому меню, которое CSS темы показывает только в открытом
  состоянии, измеряется уже видимым.
- Rose UI показывает меню только по правилу `.dropdown[data-state='open'] > .dropdown-menu`. Поэтому в теме `rose` обёртка
  получает класс `dropdown`, а меню — класс `dropdown-menu` и остаётся её прямым потомком. Атрибут `hidden` на закрытом меню нужен во всех темах.

Позиционирование открытого меню:
- JS ставит `position: fixed` по `getBoundingClientRect()` кнопки. Инлайн-стили задаются через CSSOM, что совместимо с CSP,
  поэтому `overflow` таблиц и карточек меню не обрезает.
- Размер меню берётся из `offsetWidth`/`offsetHeight`. Начало координат fixed-блока определяется по пустому `<span aria-hidden="true">`
  со стилями `position: fixed; left: 0; top: 0` (все с `!important`): он вставляется перед меню и сразу удаляется. Поэтому анимация
  открытия темы (в Rose `translateY(-4px) scale(.98)`) меню не сдвигает. Предок, сдвигающий начало координат (`transform`/`translate`,
  `filter`, `contain`), учитывается. Предок с масштабом (`transform: scale`, `scale`) или `zoom` (в том числе на `<body>`) не поддерживается:
  измеряется только начало координат (у пробника нет размера), поэтому меню окажется не на месте. Такие обёртки вокруг меню не ставят.
- Меню выравнивается по правому краю кнопки (в RTL — по левому). Если не помещается, выравнивается по другому краю,
  затем прижимается к viewport с отступом 8px.
- Если снизу места не хватает, а сверху больше, меню открывается вверх. Слишком высокое меню получает `max-height` и прокрутку.
- При закрытии инлайн-стили удаляются. Меню закрывается при `resize` и при прокрутке, которая сдвинула кнопку
  (прокрутка самого меню его не закрывает); если фокус был в меню, он возвращается на кнопку.
- Нажатие мыши (`mousedown`) на части открытого меню, которая не является элементом управления (отступ, разделитель, полоса прокрутки
  высокого меню), отменяется через `preventDefault()`: иначе браузер переносит фокус на `main[tabindex="-1"]` вне меню, меню закрывается
  до `mouseup`, полосу нельзя перетащить, а клик попадает в ссылку строки таблицы под меню. Ссылки, кнопки, поля, `summary` и элементы с `tabindex`
  внутри меню работают как обычно.
- Классы `theme.menu()` (`absolute right-0 mt-2`) остаются запасным вариантом без JS.

**Подтверждение**: `form[data-pr-confirm]` (на submit) и `a[data-pr-confirm]` (на click) вызывают `confirm(text)`; при отказе действие отменяется (`preventDefault`).
Отправка через `<button form="id">` тоже вызывает submit у формы.
Turbo 8 предзагружает ссылки при наведении. Чтобы запрос не уходил до подтверждения, скрипт отменяет `turbo:before-prefetch` для `a[data-pr-confirm]`,
а шаблон действия выводит рядом с `data-pr-confirm` атрибут `data-turbo-prefetch="false"` (на случай страниц без скрипта бандла).

**Коллекции форм**:
```html
<div data-pr-collection data-prototype-name="__name__" data-index="{n}">
  <div data-pr-collection-items>
    <p data-pr-collection-empty [hidden]>…</p>
    <div data-pr-collection-item>… <button type="button" data-pr-collection-remove>…</button></div>
  </div>
  <template data-pr-collection-prototype>{разметка элемента}</template>   <!-- только при allow_add -->
  <button type="button" data-pr-collection-add>…</button>
</div>
```
- Прототип — `<template data-pr-collection-prototype>`, прямой потомок `[data-pr-collection]`. Тема печатает в нём собственную
  разметку (Markup из `{% set %}`, без фильтра raw).
- HTML никогда не берётся из атрибутов. `data-prototype` не поддерживается: разметка `[data-pr-collection][data-prototype]`
  (например, пропущенная HTML-санитайзером) игнорируется, как и `<template>`, который не является прямым потомком.
- `add`:
  - клонирует `template.content` (`document.importNode`), HTML-строки не разбираются;
  - в значениях атрибутов и текстовых узлах, включая содержимое вложенных `<template>`, сначала `{prototype-name}label__`
    (метка прототипа Symfony без `entry_options.label`), затем `{prototype-name}` заменяются на `data-index`;
  - исполняемые `<script>` прототипа удаляются, JSON-блоки остаются;
  - увеличивает индекс, добавляет элемент в `[data-pr-collection-items]`, переводит фокус на его первое поле
    и вызывает на элементе событие `pr:collection-add`.
- `remove` удаляет ближайший `[data-pr-collection-item]`, фокус переходит на кнопку `add`.
- Вложенные коллекции работают: обработчик ищет ближайший `[data-pr-collection]`, а новый внешний элемент получает вложенный
  прототип с уже подставленным внешним индексом. У вложенных коллекций должны быть разные `prototype_name`.

**Отметить все**: `[data-pr-check-group]` с кнопками `[data-pr-check-all]` / `[data-pr-check-none]` переключает все `input[type=checkbox]` группы (и шлёт `change`).

**Ссылка строки**: `tr[data-pr-href="{url}"]`. Клик по строке вне интерактивных элементов открывает URL, с `Ctrl/Meta`
или средней кнопкой — в новой вкладке. Для доступности в строке всё равно есть настоящая ссылка.
Интерактивными считаются `a, button, input, select, textarea, label, summary, dialog, [contenteditable], [data-pr-no-row-link]`,
весь `[data-pr-dropdown]` и `[data-rose-dropdown]` вместе с открытым меню, а также элементы с ARIA-ролями виджетов:
`button`, `link`, `checkbox`, `radio`, `switch`, `tab`, `menu`, `menuitem*`, `listbox`, `option`, `combobox`, `slider`, `spinbutton`, `textbox`,
`searchbox`, `dialog`. Поэтому кастомные селекты и меню других библиотек в строке строку не открывают.

**Закрытие**: `[data-pr-dismiss]` удаляет ближайший `[data-pr-dismissible]` (flash-сообщения, алерты).

## Области

У каждой области свой набор файлов: сервисы лежат в `config/services/<area>.php`, тесты — в
`tests/{Unit,Integration,Functional}/<Area>/`, тестовые роуты — в `tests/Fixtures/Controller/<Area>Controller.php`.
Twig-расширения областей находятся в их собственных неймспейсах (`src/Table/Twig`, `src/Form/Twig`).

### Formatter (`src/Formatter/*`, `templates/formatter/*`)

Форматтеры — обычные объекты, сервисов у них нет. `Format` — статический фасад с одной фабрикой на каждый форматтер:
`date, number, boolean, badge, booleanBadge, enumLabel, route, url, linkValue, email, tel, truncate, list, badges, keyValue,
json, capitalize, template, callback, image, default, chain`.

| Форматтер | Назначение и особенности |
|---|---|
| `DateFormatter(?format, timezone)` | `null` — таймзона Twig, строка или `DateTimeZone` — заданная, `false` — таймзона самого значения (для DATE-колонок) |
| `NumberFormatter(decimals, decPoint, thousandsSep, suffix)` | число; значения переводятся во float |
| `BooleanFormatter(?true, ?false)` | метки для bool |
| `BadgeFormatter(variants, labels, default)` + `::boolean()` | вариант задаётся картой (по value, имени case, bool, string/int) или `Closure(value): Variant` (enum может владеть цветами); значение ищется сначала во входе, потом в `original` |
| `EnumLabelFormatter(labels)` | метка enum: карта по имени или value, затем `TranslatableInterface`, затем метод `label()`/`getLabel()` |
| `LinkFormatter::route()/url()/value()/email()/tel()` + `->external()->title()->label()` | href через `safeUrl`; небезопасный href выводится текстом; `url('…{value}')` подставляет `rawurlencode`; Closure получает `(value, row)`, как у `Format::image()`; URL строится из исходного значения, поэтому текстовые форматтеры перед ссылкой меняют только видимый текст |
| `TruncateFormatter(length, ellipsis, title)` | обрезка по символам (mb), полный текст в `title` |
| `ListFormatter(item, separator)` + `::badges()` | список; null-элементы пропускаются; пустой список даёт null |
| `KeyValueFormatter(labels, item)` | ассоциативный массив или `stdClass` как вложенные `<dl>` (до 8 уровней) |
| `JsonFormatter(pretty)` | `<pre>` с экранированным JSON; JSON-строка переформатируется |
| `CapitalizeFormatter` | первая буква заглавная (mb) |
| `TemplateFormatter(template, vars)` | Twig-шаблон с переменными `value, original, row` + vars; вызывается и для null |
| `CallbackFormatter(Closure(value, ctx))` | произвольная функция; вызывается и для null |
| `ImageFormatter(url, width, height, alt)->cssClass()` | `<img loading=lazy>`, src — относительный путь или http(s) |
| `DefaultFormatter(text)` | замена пустого значения (`null`, `''`, `[]`) |
| `ChainFormatter(...formatters)` | несколько форматтеров как один, например для элементов `list()` и `keyValue()` |

HTML-форматтерам нужен Twig в `FormatContext`. Его передают все Twig-функции, а прямой вызов `ValueRenderer::render()` без `$twig` работает только с текстовыми форматтерами.

### Table (`src/Block/TableBlock.php`, `src/Table/*`, `src/Pagination/*`, `src/Bridge/Doctrine/*`)

- `TableBlock::create(iterable rows = [])` и `TableBlock::fromResult(PaginatedResult)`; методы:
  - `rows`, `title`, `description`;
  - `column(label, path|Closure|null, ...formatters)` — колонки хранятся списком, дубликаты допустимы. К последней колонке
    применяются `sortable(?field)`, `align(Align|string)`, `nowrap()`, `columnClass()`, `grantedIf(attribute)`; либо `addColumn(Column)`;
  - `rowActions(...)`, `rowLink(Action)` (только GET), `actions(...)` (шапка);
  - `pagination(Pagination)`, `sort(Sort)`, `emptyMessage`, `showTotal`;
  - `card(bool)` — без обёртки-карточки, когда таблица вложена в секцию или вкладку.
- `Column::create(label, path, ...formatters)` с методами `format()`, `sortable()`, `notSortable()`, `align()`, `nowrap()`, `cssClass()`, `grantedIf()`.
- `Pagination(page = 1, perPage = 20, total = null, parameter = 'page')` — VO:
  - `perPage` от 1 до `MAX_PER_PAGE` (1000); при известном total страница поджимается к последней;
  - `fromRequest(request, perPage, parameter, maxPerPage, perPageParameter)` устойчив к мусору в query;
  - методы `withTotal()`, `withPage()`, `getOffset()`, `getLastPage()`, `getFrom()/getTo()`, `hasPrevious()/hasNext()`, `hasTotal()`, `hasPages()`;
  - `pages(window)` — `list<int|null>`, где `null` обозначает многоточие.
- `Sort(allowed, ?field, direction, parameter = 'sort', directionParameter = 'direction')` и `Sort::fromRequest(request, allowed, default, direction, …)`:
  разрешены только поля из allow-list. Без сортировки `field` и `expression` равны null.
- `PaginatedResult(items, Pagination с total, ?Sort)` — итерируемый и `Countable`.
- `QueryUrlGenerator::generate(overrides)`, `pageUrl()`, `sortUrl()`. Порядок слияния: query < route-параметры < overrides.
  Без `_route` используется main request или путь запроса. Генератор не выдаёт protocol-relative ссылок.
  `QueryUrlGenerator::currentPath(Request)` — единственная функция, строящая текущий путь с этой защитой (`//evil.example/x` → `/evil.example/x`).
  Её используют пагинация, сортировка, ссылка «Сбросить» и action форм.
- `pagination.html.twig` и `sort_link.html.twig` принимают необязательную переменную `turbo_frame`: ссылки получают `data-turbo-frame`.
- `DoctrinePaginator::paginate(QueryBuilder, Pagination, ?Sort)` клонирует QueryBuilder, сначала считает строки, потом поджимает страницу и выбирает данные
  (`OffsetPaginator` на ORM ≥ 3.7, иначе `Paginator`). Если doctrine/orm не установлен, бросает `LogicException` с подсказкой.
- Twig:
  - `page_render_cell(column, row)`;
  - `page_render_table_columns(block)` (с учётом `grantedIf`);
  - `page_render_table_row_link(block, row)`;
  - `page_render_pagination_url(pagination, page)`;
  - `page_render_sort_url(sort|null, field, pagination|pageParameter|null)`.

### Form (`src/Block/{FormBlock,TabbedFormBlock}.php`, `src/Form/*`, `templates/blocks/{form,form_filter,tabbed_form}.html.twig`, `templates/form/**`)

- Общая база `Form\AbstractFormBlock` реализует `FormAwareBlockInterface` и `WidgetAwareBlockInterface`. `FormView` создаётся один раз.
  Методы базы: `title`, `description`, `submit(label, variant)`, `noSubmit`, `reset(Action|string|bool|null)`, `secondary(Action|Dropdown ...)`, `cancel(Action)`.
- `FormBlock::create(form)` и `FormBlock::filter(form, pageParameter = 'page')`; методы `field(Field|string, ?Field)`, `rows(Row|Field|string ...)`.
  - `field('address.city', …)` для вложенного поля требует `rows()`: без `rows()` каждое поле верхнего уровня размещается целиком,
    и ошибка подсказывает, что нужно перечислить дочерние поля `address` в `rows()`.
  - Форма без явного action (`page_render_form_action(block)`) отправляется на текущий URL: путь берётся из `QueryUrlGenerator::currentPath()`,
    query сохраняется только у POST. Поэтому формы работают и внутри ленивых фреймов.
  Фильтр:
  - отправляется методом формы (GET) и сворачивается в `<details>`;
  - другие параметры query (например, сортировку) сохраняет в hidden-полях;
  - кнопка «Сбросить» — ссылка на текущий URL без параметров формы и пагинации;
  - показывает счётчик активных фильтров. Пустое составное поле (диапазон min/max) активным не считается: проверка рекурсивная;
  - GET-фильтр без имени формы (`getBlockPrefix() === ''`) должен задавать `'allow_extra_fields' => true`, иначе
    `page`, `sort` и `direction` из query дают ошибку «extra fields». Для `FormInterface` это проверяется (`InvalidArgumentException`),
    для `FormView` только описано в документации.
- `TabbedFormBlock::create(form)`: `header(...)`, `tab(Tab|LinkTab|TemplateTab ...)`, `active(tabId)`, `syncHash(bool)`.
  Id группы вкладок равен `{blockId}-tabs`, поэтому id кнопок вкладок — `{blockId}-tabs-tab-{tabId}`.
  - `Tab::create(id, label)->icon()->rows(...)` или `->tabs(VerticalTab ...)`; смешивать нельзя.
  - `Row::create(Field|string ...)->attr()`, `Field::create(name)->widget()->label()->help()->width(Width)->template()->attr()->rowAttr()`.
  - Имена полей могут быть путями (`address.city`).
  - `LinkTab` (только GET и безопасные URL; скрытое или запрещённое действие убирает вкладку), `TemplateTab::create(id, label, template, vars)`.
    Шаблон `TemplateTab` получает тот же контекст, что и `TemplateBlock`, плюс `form`: `Page::with()` < vars вкладки < `form`, `block`, `page`, `page_render`.
    Зарезервированные имена (`TemplateTab::RESERVED_VARIABLES` = `Page::RESERVED_VARIABLES` + `form`) отклоняются.
- Проверки:
  - неизвестное поле → исключение со списком доступных;
  - поле размещено дважды → исключение;
  - id вкладок проверяются на формат и уникальность.

  Неразмещённые поля выводятся через `form_rest()`. Root-ошибки (в том числе CSRF) показываются над формой.
- Тема `@PageRender/form/theme.html.twig` подключает `form_div_layout` через `{% use %}` и применяется в шаблонах блоков через
  `{% form_theme form with [page_render_config.form_theme] %}`. Её разметка не ломается, если в приложении глобально включена bootstrap/tailwind/daisyui-тема.
  - Классы дописываются к `attr.class`, help и ошибки связаны через `aria-describedby`, у невалидных полей стоит `aria-invalid`.
  - Label чекбокса выводится один раз, compound-поля оборачиваются в `fieldset/legend`.
  - Множественный выбор из пяти и более вариантов получает кнопки «выбрать все» и «снять все».
- Виджеты: `switch`, `code`, `choice_buttons`, `collection`, а также свои из `page_render.form.widgets`.
  Шаблон виджета получает `field, config, block, label, help, vars` (см. PHPDoc `WidgetRegistry`).
- Twig: `page_render_form_layout`, `page_render_form_pending_errors`, `page_render_form_reset(block, turbo_frame = null)`, `page_render_form_query_fields`,
  `page_render_form_active_filters`, `page_render_form_next_index`, `page_render_form_action`, `page_render_widget`.

### Details (`src/Block/{DetailsBlock,TabsBlock,TabPanel,ActionBarBlock,SectionBlock,GridBlock,TemplateBlock,AlertBlock}.php`, `src/Details/*`)

- `DetailsBlock::create(?subject)`:
  - `title`, `description`;
  - `field(label, path|Closure, ...formatters)`, `row(label, value, ...formatters)`, `addItem(DetailsItem ...)`;
  - `help()` и `grantedIf()` действуют на последний элемент;
  - `actions(...)` — subject выступает строкой для `Row::path`;
  - `columns(1|2)`, `emptyMessage`.
- `TabsBlock::create()->tab(TabPanel ...)->active(id)->syncHash(bool)->label(aria-label)` реализует `ContainerBlockInterface`.
  Свойства `activeTab` и `syncHash` называются так же, как у `TabbedFormBlock`. У обоих блоков `active()` можно вызвать до `tab()`:
  существование вкладки проверяется при рендере.
  Выбор вкладки: первая видимая вкладка с невалидной формой внутри, затем `active`, затем первая видимая.
- `TabPanel::create(id, label)`: `icon()`, `count(?int)` (0 показывается, null — нет), `add(BlockInterface ...)`, `grantedIf()`.
  `lazy(url, ?frameId)` выводит `<turbo-frame src loading=lazy target="_top">`. Frame id по умолчанию совпадает с id вкладки,
  а целевая страница должна объявить `Page::turboFrame(frameId)`.
- `ActionBarBlock::create()->start(...)->end(...)` скрывается, если после резолва действий пусто.
- `SectionBlock::create(?title)->description()->actions()->add(...)`, `GridBlock::create(columns 1..4)->add(...blocks)->addSpanning(block, span)` (элементы — `Details\GridItem`).
- `TemplateBlock::create(template, vars)->with(name, value)->stylesheet(...)->script(...)` (`AssetAwareBlockInterface`: ассеты шаблона
  подключаются только тогда, когда блок есть на странице). Шаблон приложения получает в порядке приоритета `Page::with()`, затем `vars`, затем `block`/`page`/`page_render`.
- `AlertBlock::info|success|warning|danger(message, ?title)->dismissible()->icon()`: `role=alert` для warning и danger.

### Rendering (`src/Rendering/*`, `templates/{layout,page,frame,_page_content}.html.twig`, `templates/components/{breadcrumbs,page_header,flashes}.html.twig`, `public/page-render.js`)

- `PageRenderer` (сервис `page_render.renderer`, autowiring по классу):
  - `render(Page, ?Request): string`;
  - `renderResponse(Page, ?Request, ?Response): Response`. Статус: `page.status`, затем не-200 статус переданного Response,
    затем 422 при отправленной невалидной форме, иначе 200. Для страниц с фреймом добавляется `Vary: Turbo-Frame`;
  - `renderBlock(BlockInterface, ?Page): string`;
  - `createView(Page, ?Request): PageView` и `isFrameRequest()`.
- Хлебные крошки:
  - у страницы без своих крошек их нет вовсе, корневая не выводится в одиночку;
  - статические URL проходят через `safeUrl`;
  - текущая крошка — `<span aria-current=page>`.
- `frame.html.twig` — это `<turbo-frame id target="_top">` с flash-сообщениями и блоками. Шапка страницы всегда снаружи фрейма.
- Turbo-фреймы бандла (фрейм страницы, ответ-фрейм и ленивые вкладки) имеют `target="_top"`: ссылки внутри, например ссылка строки
  или действия, открывают страницу целиком. `data-turbo-frame="{Page::turboFrame}"` получают только переходы, которые перезагружают
  ту же страницу: пагинация, сортировка, форма фильтра и её ссылка «Сбросить». Если другая ссылка должна остаться во фрейме,
  приложение добавляет ей `data-turbo-frame` само, например через `Action::attr()`.
- `AssetCollector::collect(Page)`:
  - собирает ассеты страницы, блоков (`AssetAwareBlockInterface`) и виджетов;
  - убирает дубли и отклоняет небезопасные пути;
  - скрипт бандла ставит последним.
- `PageViewListener` (`kernel.view`): контроллер, вернувший `Page`, получает `Response`.
- `page.html.twig` наследует `page_render.layout` и заполняет блоки `title`, `stylesheets`, `body`, `javascripts`.
  `PageRenderer` один раз на каждый layout проверяет, что эти блоки в нём есть (`PageRenderer::LAYOUT_BLOCKS`), и иначе бросает исключение с подсказкой
  про `page_render.template`. Без проверки Twig молча отбросил бы блоки, и страница вышла бы пустой или без скрипта бандла.
  Минимальный `layout.html.twig` содержит ресурсы темы (`components/theme_head.html.twig`), skip-link, `<main id=main>` и flash-сообщения.
- JS сверх контракта:
  - события `pr:tab-change`, `pr:collection-add`, `pr:collection-remove`;
  - `window.PageRender.{init, activateTab}`;
  - `[data-pr-collection-empty]`;
  - `data-pr-href` принимает только http(s);
  - меню закрывается после выбора пункта.

## Тесты

- `tests/Fixtures/TestKernel`:
  - бандлы Framework, Twig и PageRender; формы, CSRF, mock-сессия;
  - `strict_variables`, таймзона Twig `Europe/Moscow`, локаль `ru`;
  - необязательный `TestAuthorizationChecker` с выданными атрибутами (`ATTR` или `ATTR:<id>`).
- Хелперы `tests/KernelTestCase`: `bootKernel(config, grantedAttributes)`, `bootGivenKernel(kernel)`, `service()`, `twig()`, `pushRequest(uri, query, attributes, server)`, `renderString()`, `crawler()`.
- `tests/Functional/ShowcasePageTest` строит страницу из всех блоков сразу и проверяет:
  - нет вложенных `<form>`;
  - id уникальны, ссылки `form`/`aria-*`/`for` указывают на существующие id;
  - у каждой POST-формы есть CSRF-токен;
  - данные экранированы;
  - пагинация сохраняет фильтр и сортировку;
  - невалидная форма даёт 422 и выбирает вкладку с ошибкой.
- `tests/Integration/AllTemplatesCompileTest` компилирует каждый шаблон и запрещает `|raw`.
- `tests/Fixtures/ExampleKernel` и `tests/Functional/ExampleAdminCrudTest` запускают `examples/Admin` как есть:
  Doctrine на SQLite в памяти, SecurityBundle (хешер паролей, `#[IsCsrfTokenValid]`), формы и валидация.
  Тест проходит список, фильтр, сортировку, создание (422 при коротком пароле), редактирование и удаление с токеном и без него.
  PHPStan проверяет и `examples/`.
- Запуск:
  - `vendor/bin/phpunit`;
  - `vendor/bin/phpstan analyse` (level 8);
  - `npm install && npm test` — тесты `public/page-render.js` на jsdom.

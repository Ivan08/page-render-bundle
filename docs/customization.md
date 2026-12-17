# Свои шаблоны и оформление

Любой шаблон бандла переопределяется файлом в приложении. Чаще всего менять нужно не целый шаблон, а классы оформления
или один блок формы: для этого есть частичное переопределение. Эта страница описывает все способы от самого мелкого до написания своей темы.

## Порядок поиска шаблонов { #lookup }

Шаблоны бандла доступны в Twig под пространством имён `@PageRender`. Шаблон ищется в трёх местах по порядку:

1. **Приложение:** `templates/bundles/PageRenderBundle/<путь>`.
2. **Слой выбранной темы:** `themes/<тема>/templates/<путь>` внутри бандла. Он есть у `rose` (макросы, тема форм, иконки) и у `tailadmin` (макросы).
3. **Базовые шаблоны бандла:** `templates/<путь>`. Они общие для всех тем.

Есть три имени, по которым можно обратиться к шаблону:

| Имя | Где ищет | Для чего |
|---|---|---|
| `@PageRender/<путь>` | 1, затем 2, затем 3 | Обычное имя: так бандл сам подключает свои шаблоны |
| `@PageRenderTheme/<путь>` | 2, затем 3 (без приложения) | Версия выбранной темы: на неё опирается переопределение |
| `@!PageRender/<путь>` | только 3 | Базовая версия бандла |

!!! warning "Внутри своего файла `@PageRender/<путь>` указывает на него самого"
    Ваш файл `templates/bundles/PageRenderBundle/blocks/alert.html.twig` находится на первом месте, поэтому `@PageRender/blocks/alert.html.twig`
    ведёт на него же. Чтобы расширить или подключить исходную версию, используйте имя `@PageRenderTheme/<путь>`
    (версия темы) или `@!PageRender/<путь>` (базовая версия).

Если каталог `templates/bundles/PageRenderBundle/` создан впервые, выполните `php bin/console cache:clear`: Symfony ищет его при сборке контейнера.

Список шаблонов, которые можно переопределить:

- страница: `layout.html.twig`, `page.html.twig`, `_page_content.html.twig`, `frame.html.twig`;
- блоки: `blocks/*.html.twig` (`table`, `details`, `form`, `form_filter`, `tabbed_form`, `tabs`, `section`, `grid`, `action_bar`, `alert`, `template`);
- компоненты: `components/*.html.twig` (`_theme`, `action`, `actions`, `badge`, `breadcrumbs`, `flashes`, `icons`, `page_header`, `pagination`, `sort_link`, `theme_head`);
- формы: `form/theme.html.twig`, `form/_*.html.twig`, `form/widgets/*.html.twig`;
- форматтеры: `formatter/*.html.twig`;
- иконки: `icons/<имя>.svg.twig`.

## Макросы оформления: частичное переопределение { #macros }

Классы всех компонентов собраны в макросах файла `components/_theme.html.twig`. Шаблоны бандла не содержат классов оформления:
каждое место берёт класс из своего макроса. Поэтому чтобы поменять вид кнопок, заголовка или таблицы, достаточно переопределить несколько макросов.

Файл расширяет версию темы и объявляет только изменённые макросы. Остальные Twig берёт из версии темы:

```twig
{# templates/bundles/PageRenderBundle/components/_theme.html.twig #}
{% extends '@PageRenderTheme/components/_theme.html.twig' %}

{% macro page_title() -%}
    text-3xl font-bold tracking-tight
{%- endmacro %}

{% macro button(variant = 'secondary', size = 'md', icon_only = false) -%}
    app-button app-button-{{ variant }}
{%- endmacro %}
```

Правила:

- Аргументы макроса те же, что у макроса темы: **имена и порядок**. Значения по умолчанию могут отличаться.
- Макросы темы не вызывают друг друга, поэтому переопределённый макрос меняет только себя.
- Макрос возвращает строку классов (пустая строка означает «без класса»). Исключение: `page_breadcrumbs_separator`, `table_sort_indicator` и `form_required` возвращают разметку.
- Файл **без** `extends` заменяет все макросы сразу. Пропущенный макрос ломает страницы ошибкой `Macro "…" is not defined`.
- Значения классов не склеивайте из кусков: Tailwind должен видеть каждый класс целиком.

!!! note "Новые классы нужны в CSS"
    Готовый CSS темы собран из классов шаблонов бандла. Новые классы из ваших макросов в нём не появятся.
    Либо пишите свои CSS-классы (`app-button` в примере выше), либо [соберите Tailwind сами](themes.md#own-tailwind): тогда
    файл `templates/bundles/PageRenderBundle/components/_theme.html.twig` сканируется как исходник приложения.

Макросы можно вызывать и из своих шаблонов, например в [своём блоке](extending.md#custom-block), чтобы он выглядел как остальные:

```twig
{% import '@PageRender/components/_theme.html.twig' as theme %}
<section class="{{ theme.card() }}">
    <div class="{{ theme.card_body() }}">…</div>
</section>
```

### Список макросов { #macro-list }

Базовый файл `templates/components/_theme.html.twig` и слои тем (`rose`, `tailadmin`) задают одни и те же макросы
с одними и теми же аргументами. Значения по умолчанию аргументов в скобках.

| Область | Макросы |
|---|---|
| Общие | `focus_ring(inset = false)`, `icon_class(context = 'default')` |
| Кнопки и меню | `button(variant = 'secondary', size = 'md', icon_only = false)`, `row_action(variant = 'secondary', icon_only = true)`, `dropdown`, `menu_item(variant = 'secondary')`, `menu`, `action_form(menu = false)`, `actions` |
| Бейджи и сообщения | `badge(variant = 'secondary')`, `alert(variant = 'info')`, `alert_content`, `alert_title`, `alert_text(has_title = false)` |
| Карточки | `card`, `card_header`, `card_heading`, `card_title`, `card_description`, `card_actions`, `card_body`, `section_body`, `action_bar`, `action_bar_start`, `action_bar_end` |
| Текст и ссылки | `link`, `muted` |
| Элементы форм | `input(invalid = false, context = 'form')`, `label(required = false, context = 'form')`, `help`, `error`, `checkbox` |
| Вкладки | `tabs`, `tab_list`, `tab`, `vertical_tab`, `tab_label(vertical = false)`, `tab_error_dot`, `counter` |
| Просмотр | `details_list(columns = 1)`, `details_item(columns = 1)`, `details_term`, `details_value(columns = 1)`, `details_tab_panel`, `details_grid(columns = 2)`, `details_grid_item(span = 1)`, `details_dismiss` |
| Страница | `page_body`, `page_main`, `page_skip_link`, `page_header`, `page_heading`, `page_title`, `page_actions`, `page_blocks`, `page_breadcrumbs`, `page_breadcrumbs_item`, `page_breadcrumbs_separator` (разметка), `page_breadcrumbs_link`, `page_breadcrumbs_text(current = false)`, `page_flashes`, `page_flash_content`, `page_dismiss` |
| Таблица | `table_card(card = true)`, `table_container`, `table`, `table_head`, `table_body`, `table_th(align = 'left', nowrap = false)`, `table_td(align = 'left', nowrap = false)`, `table_actions_cell`, `table_row_actions`, `table_row(clickable = false)`, `table_row_link`, `table_sort_link(active = false)`, `table_sort_indicator(direction = null)` (разметка), `table_empty`, `table_empty_content`, `table_footer`, `table_pagination`, `table_pagination_step_label`, `table_pagination_item(state = 'default')`, `table_pagination_ellipsis` |
| Форматтеры | `formatter_badges`, `formatter_image`, `formatter_json(pretty = false)`, `formatter_key_value`, `formatter_key_value_term`, `formatter_key_value_value` |
| Формы: каркас | `form_card`, `form_body`, `form_grid(context = 'form')`, `form_col(width = 'full', context = 'form')`, `form_row(context = 'form', width = 'full')`, `form_footer(compact = false)`, `form_footer_actions`, `form_footer_main(compact = false)`, `form_errors_summary`, `form_required(kind = 'label')` (разметка) |
| Формы: поля | `form_fieldset`, `form_legend(required = false)`, `form_compound`, `form_inline_group`, `form_input_group`, `form_addon`, `form_select(invalid = false, context = 'form')`, `form_textarea(invalid = false, context = 'form')`, `form_check_row`, `form_check_label(required = false)`, `form_radio`, `form_file(invalid = false)`, `form_range`, `form_color`, `form_choice`, `form_choice_list`, `form_choice_option`, `form_option_label`, `form_check_all`, `form_check_all_button` |
| Формы: виджеты | `form_choice_buttons`, `form_choice_button_item`, `form_choice_button_input`, `form_choice_button`, `form_switch`, `form_switch_input`, `form_switch_track`, `form_code(invalid = false)`, `form_collection`, `form_collection_items`, `form_collection_item`, `form_collection_item_content`, `form_collection_empty` |
| Формы: вкладки и фильтр | `form_tabs(vertical = false)`, `form_vertical_tab_list`, `form_tab_panels(vertical = false)`, `form_tab_panel`, `form_filter`, `form_filter_summary`, `form_filter_heading`, `form_filter_counter`, `form_filter_body`, `form_filter_description`, `form_filter_layout`, `form_filter_fields` |

Аргументы `variant` — значения enum `PageRender\Action\Variant` (`primary`, `secondary`, `success`, `danger`, `warning`, `info`).
Аргумент `context` у элементов форм — `'form'` или `'filter'` (поля формы-фильтра).

## Тема форм { #form-theme }

Форма отрисовывается темой Symfony-форм `form/theme.html.twig`. Она подключает `form_div_layout`, добавляет классы и доступную разметку.
Блоки этой темы переопределяются файлом, который расширяет версию темы:

```twig
{# templates/bundles/PageRenderBundle/form/theme.html.twig #}
{% extends '@PageRenderTheme/form/theme.html.twig' %}

{%- block page_render_switch -%}
    <span class="my-switch">{{ parent() }}</span>
{%- endblock -%}
```

Блоки, которые обычно переопределяют:

| Блок | Что рисует |
|---|---|
| `page_render_check_row` | строка чекбокса или радио: сам элемент (или переключатель), метка, ошибки, подсказка |
| `page_render_switch` | переключатель (виджет `switch`) |
| `page_render_choice_option` | один вариант раскрытого выбора: радио или чекбокс с меткой |
| `page_render_choice_button` | один вариант виджета `choice_buttons` |
| `page_render_collection_item` | элемент коллекции (`page_render_collection_remove` рисует кнопку удаления) |
| `page_render_collection_add` | кнопка «Добавить» коллекции |
| `page_render_input_group` | поле с префиксом или суффиксом (`MoneyType`, `PercentType`): переменные `pr_prefix`, `pr_suffix` |
| `file_widget`, `range_widget` | поля выбора файла и ползунка |

Все блоки с `data-pr-*`, связи `id`, `for` и `aria-*` и порядок элементов, которые генерирует блок, входят в контракт `page-render.js`.
Переопределённый блок должен их сохранить, см. [JavaScript](javascript.md#markup-contract).

Полный список блоков и дополнительных переменных формы (`pr_widget`, `pr_context`, `pr_width` и других) описан в комментарии в начале файла
[`templates/form/theme.html.twig`](https://github.com/Ivan08/page-render-bundle/blob/main/templates/form/theme.html.twig).

Если нужна совсем другая тема форм, укажите её в конфиге: `page_render.form_theme: 'admin/form/theme.html.twig'`.

## Переопределение шаблона целиком { #whole-file }

Остальные шаблоны переопределяются файлом целиком. Twig-блоки есть только у `layout.html.twig`, `page.html.twig` и `form/theme.html.twig`.
У остальных шаблонов их нет: `{% block %}` в наследнике ничего не изменит и не даст ошибки.

Алгоритм:

1. Возьмите исходный файл: `themes/<тема>/templates/<путь>`, а если его там нет, то `templates/<путь>` (в каталоге `vendor/ivan08/page-render-bundle/`).
2. Скопируйте его в `templates/bundles/PageRenderBundle/<путь>` и измените копию.

Чтобы только обернуть вывод, подключите версию темы. Контекст передаётся автоматически:

```twig
{# templates/bundles/PageRenderBundle/blocks/alert.html.twig #}
<div data-app-alert>{{ include('@PageRenderTheme/blocks/alert.html.twig') }}</div>
```

Для шаблонов с блоками (`layout`, `page`) работает обычное наследование:

```twig
{# templates/bundles/PageRenderBundle/page.html.twig #}
{% extends '@PageRenderTheme/page.html.twig' %}

{% block javascripts %}
    {{ parent() }}
    <script src="{{ asset('js/app.js') }}" defer></script>
{% endblock %}
```

Для одной страницы вместо подмены общего шаблона можно задать свой: `Page::template('admin/special.html.twig')`.

## Иконки { #icons }

Каждая иконка — отдельный шаблон `icons/<имя>.svg.twig`. Иконка выводится по имени из любого места:

```php
Action::link('Экспорт', 'app_user_export')->icon(Icon::Download);   // встроенная иконка
Action::link('Уведомления', 'app_notifications')->icon('bell');     // иконка по имени
```

### Встроенные иконки

Перечисление `PageRender\Action\Icon` содержит 31 встроенную иконку (Heroicons v2 outline, MIT):

`Plus`, `Edit`, `Eye`, `Trash`, `ArrowLeft`, `ArrowRight`, `Search`, `Filter`, `Download`, `Upload`, `Copy`, `Check`, `Close`,
`ChevronDown`, `ChevronUp`, `ChevronLeft`, `ChevronRight`, `ChartBar`, `ExternalLink`, `Refresh`, `Settings`, `Sort`, `SortAsc`,
`SortDesc`, `Link`, `Calendar`, `Dots`, `Info`, `Warning`, `Lock`, `User`.

Имя иконки в виде строки совпадает со значением case: `Icon::ChevronDown` это `'chevron-down'`.
Имя должно соответствовать шаблону `^[a-z0-9][a-z0-9-]*$`.

### Иконки Rose UI

Тема `rose` перерисовывает встроенные иконки в стиле Rose UI и добавляет остальные иконки Rose UI (около 140 имён):
`->icon('bell')`, `->icon('history')`, `->icon('pencil')` и т.д. Список имён — это файлы `themes/rose/templates/icons/*.svg.twig`.
В темах `tailadmin` и `tailwind` этих имён нет: чтобы использовать их везде, добавьте свою иконку, как описано ниже.

### Своя иконка

Создайте шаблон `templates/bundles/PageRenderBundle/icons/<имя>.svg.twig`:

```twig
{# templates/bundles/PageRenderBundle/icons/rocket.svg.twig #}
<svg{{ page_render_attrs(attrs) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
    <path stroke-linecap="round" stroke-linejoin="round" d="M15.59 14.37a6 6 0 0 1-5.84 7.38v-4.8m5.84-2.58a14.98 14.98 0 0 0 6.16-12.12A14.98 14.98 0 0 0 9.63 8.41m5.96 5.96a14.93 14.93 0 0 1-5.84 2.58m-.12-8.54a6 6 0 0 0-7.38 5.84h4.8m2.58-5.84a14.93 14.93 0 0 0-2.58 5.84"/>
</svg>
```

После этого иконка доступна под именем `rocket`:

```php
Action::link('Запустить', 'app_deploy')->icon('rocket');
```

Контракт шаблона иконки:

- шаблон выводит весь элемент `<svg>` и начинает его с `<svg{{ page_render_attrs(attrs) }}`;
- переменные: `attrs` (`class`, если он не пуст, `data-icon`, затем `aria-hidden="true" focusable="false"` у декоративной иконки или `role="img" aria-label` у иконки с подписью),
  `name`, `class` и `label`;
- цвет рисуйте через `currentColor`, размер задаёт вызывающий код.

### Замена встроенной иконки

Чтобы заменить одну иконку, положите шаблон с тем же именем: `templates/bundles/PageRenderBundle/icons/trash.svg.twig`.
Файл приложения стоит на первом месте и побеждает и базовую иконку, и иконку слоя темы.

### Неизвестное имя иконки

Если шаблона иконки нет, в режиме debug бросается исключение со списком доступных иконок и путём для переопределения.
Без debug иконка не выводится, а действие показывает текстовую метку вместо пустой кнопки.

### Иконки в своих шаблонах

```twig
{% import '@PageRender/components/_theme.html.twig' as theme %}
{% import '@PageRender/components/icons.html.twig' as icons %}

{{ icons.icon('plus', theme.icon_class('button')) }}
{{ icons.icon('warning', null, 'Предупреждение') }}   {# третий аргумент делает иконку значимой: role="img" и aria-label #}
```

Первый аргумент — строка или case `PageRender\Action\Icon`. Без класса иконка получает `theme.icon_class()`.
Контексты `icon_class()`: `default`, `button`, `button_icon`, `menu_item`, `alert`, `dismiss`, `tab`, `pagination`,
`filter`, `filter_caret`, `external_link`, `collection_remove`.

## Переводы { #translations }

Метки бандла лежат в домене `PageRenderBundle`. Языки: `ru` и `en`. Сообщения бандла — PHP-массивы `translations/PageRenderBundle.{ru,en}.php`, поэтому
`symfony/yaml` не нужен. Ключи записываются через точку, например `action.delete_confirm`.

Чтобы заменить текст, создайте в приложении файл с тем же доменом и локалью. Переводы приложения важнее переводов бандла:

```yaml
# translations/PageRenderBundle.ru.yaml
action:
    delete: 'Удалить навсегда'
    delete_confirm: 'Удалить запись? Это действие нельзя отменить.'
table:
    empty: 'Ничего не найдено'
```

Группы ключей домена:

| Группа | Для чего |
|---|---|
| `value` | `yes`, `no`: значения bool |
| `action` | `back`, `cancel`, `create`, `show`, `edit`, `delete`, `delete_confirm`, `save`, `apply`, `reset`, `more` |
| `breadcrumbs` | подпись навигации |
| `table` | `empty`, `actions`, `total`, `sort_by`, `row_link` |
| `pagination` | `label`, `previous`, `next`, `page`, `summary`, `summary_empty` |
| `form` | сообщения форм, коллекций, фильтров, выбора |
| `tabs`, `details`, `flash`, `page` | подписи вкладок, закрытия сообщений и skip-link |
| `formatter` | `link.new_window` |

Полный список ключей смотрите в [`translations/PageRenderBundle.ru.php`](https://github.com/Ivan08/page-render-bundle/blob/main/translations/PageRenderBundle.ru.php).

Метки в ваших страницах принимают строку или `TranslatableInterface`. Строка выводится как есть, `TranslatableInterface` переводится:

```php
use Symfony\Component\Translation\TranslatableMessage;

Page::create(new TranslatableMessage('users.title', [], 'admin'))
    ->add(TableBlock::create($rows)->column(new TranslatableMessage('users.name', [], 'admin'), 'name'));
```

## Своя тема с нуля { #own-theme }

Новые темы в список `rose | tailadmin | tailwind` добавить нельзя, но целиком заменить оформление можно силами приложения.

1. **Возьмите за основу тему `tailwind`.** У неё нет слоя шаблонов, только базовые шаблоны, поэтому ничто не мешает вашим файлам.

    ```yaml
    page_render:
        theme:
            name: tailwind
            stylesheet: false     # свой CSS вместо готового
    ```

2. **Скопируйте базовый файл макросов** `vendor/ivan08/page-render-bundle/templates/components/_theme.html.twig` в
   `templates/bundles/PageRenderBundle/components/_theme.html.twig`. Не добавляйте в него `extends`: файл должен содержать **все** макросы
   из [списка выше](#macro-list) с теми же именами и аргументами. Измените значения классов.

3. **Подключите свой CSS.** Это либо собственная сборка Tailwind (файл макросов лежит в `templates/`, и Tailwind найдёт его классы как исходники
   приложения; про сборку см. [Темы](themes.md#own-tailwind)), либо обычный CSS с вашими именами классов.

4. **Сохраните поведение.** Разметка с `data-pr-*` и ARIA остаётся в базовых шаблонах, макросы возвращают только классы,
   поэтому скрипт `page-render.js` продолжит работать. Свой CSS должен скрывать закрытые меню и панели вкладок:

    ```css
    [data-pr-dropdown-menu][hidden],
    [data-pr-tab-panel][hidden] {
        display: none !important;
    }
    ```

    Эти правила есть в `themes/core.css` бандла. Если ваш CSS его не подключает, добавьте их сами. Состояние меню для CSS:
    `[data-pr-dropdown]` получает `data-state="open|closed"`. Тёмная схема включается атрибутом `<html data-theme="dark">`.

5. **Если классами не обойтись**, переопределите шаблон целиком или блоки темы форм (разделы выше).
   Тогда сами сохраняйте контракт `data-pr-*` ([JavaScript](javascript.md#markup-contract)).

6. **Проверьте результат.** Откройте все свои страницы со `strict_variables: true` (так работают шаблоны бандла): пропущенный макрос
   сразу покажет ошибку `Macro "…" is not defined`.

!!! tip "Начать проще с копии готовой темы"
    Если от стандартной темы нужны лишь небольшие правки, используйте [частичное переопределение макросов](#macros): вы замените только то, что нужно,
    и не потеряете новые макросы при обновлении бандла.

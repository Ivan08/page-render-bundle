# Свои блоки, форматтеры, виджеты

Бандл содержит всё для типовой админки. Для остального есть четыре точки расширения:

- [свой блок](#custom-block): новый элемент страницы со своим шаблоном;
- [`TemplateBlock`](#template-block): шаблон приложения как блок, когда писать класс не нужно;
- [свой форматтер](#custom-formatter): как выводить значение в таблице и карточке;
- [свой виджет формы](#form-widgets): как рисовать поле формы.

Все примеры на этой странице рабочие: код можно скопировать в проект как есть.

## Свой блок { #custom-block }

Блок описывает кусок страницы. Блок хранит только данные: конфигурацию и имя шаблона. Всю работу (URL, CSRF, переводы, права)
выполняют Twig-функции и сервисы, поэтому блоки создаются через `new` или фабрики, без контейнера зависимостей.

### Интерфейсы

| Класс или интерфейс | Что даёт |
|---|---|
| `PageRender\Block\BlockInterface` | `getId(): string` и `getTemplate(): string`. Минимум для любого блока |
| `PageRender\Block\AbstractBlock` | База: `id(string)`, `cssClass(?string)`, свойства `block.id` и `block.cssClass` для шаблона |
| `PageRender\Block\AssetAwareBlockInterface` | `getStylesheets()` и `getScripts()`: ассеты блока подключаются на страницу один раз и только если блок на ней есть |
| `PageRender\Block\ContainerBlockInterface` | `getChildren(): iterable`: блок с дочерними блоками. Рендерер обходит дерево целиком |
| `PageRender\Block\FormAwareBlockInterface` | `getFormView(): FormView`: блок с формой. Невалидная отправленная форма даёт ответ 422 |
| `PageRender\Block\WidgetAwareBlockInterface` | `getWidgets(): list<string>`: имена виджетов форм, ассеты которых нужны блоку |

`AbstractBlock` сам даёт блоку идентификатор. Если `id()` не вызван, он генерируется случайный (`pr-<тип>-<10 hex>`),
чтобы ответ Turbo-фрейма не повторял идентификаторы страницы, в которую он вставляется. Задавайте `id()` явно, когда на id нужно ссылаться.
Допустимые id начинаются с буквы и содержат буквы, цифры, `_` и `-`.

### Контекст шаблона блока

Шаблон блока получает **только**:

- `block`: сам объект блока;
- `page`: объект `Page` (или `null` при автономном рендере);
- `page_render`: view-модель страницы (или `null`);
- переменные, добавленные через `Page::with()`.

Больше ничего не передаётся: блоки рендерятся в изолированном контексте. Шаблон сам выводит корневой элемент блока,
как правило с `id="{{ block.id }}"` и `{{ block.cssClass }}`.

### Пример: карточка со счётчиком { #stat-card }

Класс блока:

```php
<?php
// src/PageBlock/StatCardBlock.php

declare(strict_types=1);

namespace App\PageBlock;

use PageRender\Block\AbstractBlock;

final class StatCardBlock extends AbstractBlock
{
    public private(set) ?string $hint = null;

    private function __construct(
        public private(set) string $label,
        public private(set) string|int|float $value,
    ) {
    }

    public static function create(string $label, string|int|float $value): self
    {
        return new self($label, $value);
    }

    public function hint(?string $hint): static
    {
        $this->hint = $hint;

        return $this;
    }

    public function getTemplate(): string
    {
        return 'admin/block/stat_card.html.twig';
    }
}
```

Шаблон. Классы берутся из макросов темы, поэтому карточка выглядит как остальные и следует теме и тёмной схеме:

```twig
{# templates/admin/block/stat_card.html.twig #}
{% import '@PageRender/components/_theme.html.twig' as theme %}
<section id="{{ block.id }}" class="{{ theme.card() }}{{ block.cssClass ? ' ' ~ block.cssClass }}">
    <div class="{{ theme.card_body() }}">
        <p class="{{ theme.muted() }}">{{ block.label }}</p>
        <p class="{{ theme.card_title() }}">{{ block.value }}</p>
        {% if block.hint is not null %}
            <p class="{{ theme.muted() }}">{{ block.hint }}</p>
        {% endif %}
    </div>
</section>
```

Использование:

```php
use App\PageBlock\StatCardBlock;
use PageRender\Block\GridBlock;
use PageRender\Page\Page;

return Page::create('Обзор')
    ->add(
        GridBlock::create(3)->add(
            StatCardBlock::create('Пользователи', 1280)->hint('за 30 дней'),
            StatCardBlock::create('Заказы', 342),
            StatCardBlock::create('Выручка, ₽', '1 204 500')->cssClass('font-semibold'),
        ),
    );
```

Блок, который лежит в `GridBlock`, работает так же, как встроенный: сетка выводит его через `page_render_block()`.

!!! tip "Классы в готовом CSS"
    Готовый CSS темы собран из классов шаблонов бандла. Макросы `theme.card()`, `theme.muted()` и другие в нём есть,
    а любые новые утилиты Tailwind из вашего шаблона появятся только при [своей сборке Tailwind](themes.md#own-tailwind).

### Блок с дочерними блоками

Если блок содержит другие блоки, реализуйте `ContainerBlockInterface` и выводите детей через `page_render_block()`.
Интерфейс нужен, чтобы рендерер видел вложенные блоки: от этого зависят ассеты, статус 422 и `Page::findBlock()`.

```php
<?php
// src/PageBlock/PanelBlock.php

declare(strict_types=1);

namespace App\PageBlock;

use PageRender\Block\AbstractBlock;
use PageRender\Block\BlockInterface;
use PageRender\Block\ContainerBlockInterface;

final class PanelBlock extends AbstractBlock implements ContainerBlockInterface
{
    /** @var list<BlockInterface> */
    private array $children = [];

    public static function create(): self
    {
        return new self();
    }

    public function add(BlockInterface ...$blocks): static
    {
        foreach ($blocks as $block) {
            $this->children[] = $block;
        }

        return $this;
    }

    public function getChildren(): iterable
    {
        return $this->children;
    }

    public function getTemplate(): string
    {
        return 'admin/block/panel.html.twig';
    }
}
```

```twig
{# templates/admin/block/panel.html.twig #}
<div id="{{ block.id }}" class="space-y-4">
    {%- for child in block.children %}
        {{ page_render_block(child) }}
    {%- endfor %}
</div>
```

`page_render_block(child)` отдаёт дочернему блоку чистый контекст (`block`, `page`, `page_render` и переменные страницы),
а не контекст родителя. Второй аргумент добавляет переменные только для этого блока: `page_render_block(child, {compact: true})`.

### Блок со своими стилями и скриптами

Реализуйте `AssetAwareBlockInterface`. Пути проходят через `asset()`: это относительные пути из `public/` или абсолютные URL.
Дубли убираются, а скрипт и стиль появятся на странице только тогда, когда на ней есть сам блок.

```php
<?php
// src/PageBlock/ChartBlock.php

declare(strict_types=1);

namespace App\PageBlock;

use PageRender\Block\AbstractBlock;
use PageRender\Block\AssetAwareBlockInterface;

final class ChartBlock extends AbstractBlock implements AssetAwareBlockInterface
{
    /**
     * @param array<string, int|float> $series
     */
    public function __construct(public private(set) array $series)
    {
    }

    public function getStylesheets(): array
    {
        return ['css/chart.css'];
    }

    public function getScripts(): array
    {
        return ['js/chart.js'];
    }

    public function getTemplate(): string
    {
        return 'admin/block/chart.html.twig';
    }
}
```

```twig
{# templates/admin/block/chart.html.twig #}
<div id="{{ block.id }}" class="chart" data-chart="{{ page_render_json(block.series) }}"></div>
```

Порядок ассетов: сначала `Page::stylesheet()` и `Page::script()`, затем ассеты блоков в порядке обхода дерева (включая вложенные),
а скрипт бандла `page-render.js` всегда последний.

### Блок с формой

Если блок рисует форму Symfony, реализуйте `FormAwareBlockInterface`. Тогда невалидная отправленная форма автоматически
превратит ответ страницы в HTTP 422. `getFormView()` должен всегда возвращать **один и тот же** `FormView`:
создайте его один раз. Symfony рисует view только один раз.

```php
<?php
// src/PageBlock/ContactFormBlock.php

declare(strict_types=1);

namespace App\PageBlock;

use PageRender\Block\AbstractBlock;
use PageRender\Block\FormAwareBlockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

final class ContactFormBlock extends AbstractBlock implements FormAwareBlockInterface
{
    private readonly FormView $view;

    /**
     * @param FormInterface<mixed> $form
     */
    public function __construct(FormInterface $form)
    {
        $this->view = $form->createView();
    }

    public function getFormView(): FormView
    {
        return $this->view;
    }

    public function getTemplate(): string
    {
        return 'admin/block/contact_form.html.twig';
    }
}
```

```twig
{# templates/admin/block/contact_form.html.twig #}
{% import '@PageRender/components/_theme.html.twig' as theme %}
{% set form = block.formView %}
{% form_theme form with [page_render_config.form_theme] %}
<section id="{{ block.id }}" class="{{ theme.card() }}">
    {{ form_start(form) }}
        <div class="{{ theme.card_body() }}">
            {{ form_widget(form) }}
            <button type="submit" class="{{ theme.button('primary') }}">Отправить</button>
        </div>
    {{ form_end(form) }}
</section>
```

`{% form_theme form with [page_render_config.form_theme] %}` применяет тему форм бандла, и поля выглядят как в `FormBlock`.
Когда достаточно обычной формы, берите готовый [`FormBlock`](forms.md): он умеет раскладку полей, действия и фильтры.

### Рендер блока отдельно

Сервис `PageRender\Rendering\PageRenderer` умеет отрисовать один блок, например для частичного ответа (fetch, Turbo Stream):

```php
use PageRender\Rendering\PageRenderer;
use Symfony\Component\HttpFoundation\Response;

public function stats(PageRenderer $renderer): Response
{
    return new Response($renderer->renderBlock(StatCardBlock::create('Пользователи', 1280)));
}
```

В таком режиме переменная `page_render` равна `null`, а `page` равна переданной странице или `null`.
Для рендера всей страницы есть методы `render()` и `renderResponse()`, об этом на странице [Страница и блоки](pages-and-blocks.md).

## TemplateBlock { #template-block }

Если блок нужен только как «ещё один Twig-шаблон», а собственные методы не нужны, используйте `TemplateBlock`. Это точка расширения
для всего, под что в бандле нет блока:

```php
use PageRender\Block\TemplateBlock;

TemplateBlock::create('admin/stats/_chart.html.twig', ['data' => $data])
    ->with('title', 'Продажи')
    ->script('js/chart.js')
    ->stylesheet('css/chart.css');
```

```twig
{# templates/admin/stats/_chart.html.twig #}
<div id="{{ block.id }}" class="chart" data-chart="{{ page_render_json(data) }}">
    <h3>{{ title }}</h3>
</div>
```

Что важно:

- Шаблон подключается без контекста вызывающего. Он получает: переменные страницы (`Page::with()`), переменные блока (`TemplateBlock::create(..., $vars)` и `with()`),
  затем `block`, `page` и `page_render`. При совпадении имён побеждают переменные блока.
- Шаблон сам рисует корневой элемент. Автоэкранирование Twig работает как обычно.
- `script()` и `stylesheet()` принимают сколько угодно путей. Ассеты подключаются на страницу один раз и только если блок на ней есть.
- Зарезервированные имена переменных (`page`, `block`, `page_render`, `layout`, `app`, `_self`, `_context`, `_charset`) бросают исключение.
  Имя должно соответствовать `[A-Za-z_][A-Za-z0-9_]*`.

`page_render_json()` возвращает JSON, безопасный для атрибутов `data-*` (экранируются `<`, `>`, `&`, `'` и `"`). В атрибуте его можно печатать как есть.
Внутри `<script type="application/json">` печатайте его с `|raw`: JSON уже безопасен для вставки в HTML.

## Свой форматтер { #custom-formatter }

Форматтер превращает значение ячейки таблицы или поля карточки в текст или безопасный HTML. Форматтеры собираются в цепочку:
выход одного — вход следующего.

Интерфейс один метод:

```php
interface FormatterInterface
{
    public function format(mixed $value, FormatContext $context): mixed;
}
```

Правила:

- `$value` — результат предыдущего форматтера (для первого — исходное значение).
- Верните любое значение, которое бандл умеет напечатать как текст (скаляр, `null`, `Stringable`, enum, дату, `iterable`, `TranslatableInterface`):
  оно будет экранировано. Или верните `Twig\Markup` для HTML.
- Если вы возвращаете `Markup`, **вы отвечаете за экранирование** каждого куска данных внутри. Собирайте разметку через
  `PageRender\Value\Html` или через Twig-шаблон (`$context->render()`).
- Текстовые форматтеры должны возвращать полученный `Markup` без изменений. HTML-форматтеры ставьте в конец цепочки.
- Если вернуть `null`, будет выведено значение `empty_value`.

### FormatContext

Второй аргумент даёт всё, что нужно форматтеру:

| Член | Что это |
|---|---|
| `$context->original` | исходное значение, прочитанное из строки, до форматтеров |
| `$context->row`, `$context->hasRow` | строка таблицы или предмет карточки, и признак того, что она есть |
| `$context->path` | путь, из которого прочитано значение (для сообщений об ошибках) |
| `$context->timezone` | таймзона для дат (по умолчанию из Twig) |
| `text($value)` | текст по умолчанию для значения |
| `translate($message, $params, $domain)` | перевод метки |
| `emptyValue()`, `dateFormat()` | значения `empty_value` и `date_format` |
| `generateUrl($route, $params)` | URL роута; параметры могут ссылаться на строку (`Row::path()`) |
| `resolve($param)` | разрешает `Row::path()` и `Closure(row)` относительно строки |
| `render($template, $vars)` | рендерит Twig-шаблон и возвращает доверенный `Markup` |
| `withOriginal($item)` | копия контекста для вложенного значения (элемент списка) |

### Html::tag и другие помощники

`PageRender\Value\Html` собирает разметку без ручного экранирования:

| Метод | Что делает |
|---|---|
| `Html::tag($name, $attrs, $content, $void)` | элемент. Строковое содержимое экранируется, `Markup` вставляется как есть |
| `Html::attributes($attrs)` | строка атрибутов с проверкой имён. `null` и `false` пропускаются, `true` даёт булев атрибут, массив склеивается через пробел |
| `Html::escape($text)` | экранированная строка |
| `Html::text($text)` | экранированный текст как `Markup` |
| `Html::markup($html)` | доверенный HTML как `Markup`: используйте только для готовой безопасной разметки |
| `Html::safeUrl($url)` | URL или `null`, если схема небезопасна (`javascript:`, `data:` и обфусцированные варианты) |
| `Html::json($data, $pretty)` | JSON для HTML (`JSON_HEX_*`) |

### Пример: сумма в копейках

```php
<?php
// src/Formatter/MoneyFormatter.php

declare(strict_types=1);

namespace App\Formatter;

use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;
use PageRender\Value\Html;
use Twig\Markup;

/**
 * 123456 (копейки) -> «1 234,56 ₽». Отрицательные суммы подсвечиваются.
 */
final class MoneyFormatter implements FormatterInterface
{
    public function __construct(private readonly string $currency = '₽')
    {
    }

    public function format(mixed $value, FormatContext $context): mixed
    {
        if ($value instanceof Markup) {
            return $value;          // вывод предыдущего форматтера не трогаем
        }
        if (null === $value || '' === $value) {
            return null;            // будет выведен empty_value
        }

        $amount = (int) $value;
        $text = number_format(abs($amount) / 100, 2, ',', ' ').' '.$this->currency;

        // Html::tag экранирует содержимое и проверяет имена атрибутов. Классы money — ваши, определите их в своём CSS.
        return Html::tag('span', ['class' => $amount < 0 ? 'money money-negative' : 'money'], ($amount < 0 ? '−' : '').$text);
    }
}
```

Использование: форматтер передаётся колонкой или полем так же, как встроенные.

```php
use App\Formatter\MoneyFormatter;

TableBlock::create($orders)
    ->column('Сумма', 'totalCents', new MoneyFormatter())->align('right')->nowrap();

DetailsBlock::create($order)
    ->field('Сумма', 'totalCents', new MoneyFormatter('$'));
```

Форматтеры можно собирать в цепочку через `Format::chain()` и в списки через `Format::list()`:

```php
->column('Суммы', 'payments', Format::list(Format::chain(new MoneyFormatter())))
```

### Format::callback: функция вместо класса

Для простых случаев класс не нужен. `Format::callback()` принимает `Closure(mixed $value, FormatContext $context): mixed`.
Функция вызывается для каждого значения, в том числе для `null`:

```php
use PageRender\Formatter\Format;
use PageRender\Formatter\FormatContext;
use PageRender\Value\Html;

TableBlock::create($files)
    ->column('Размер', 'bytes', Format::callback(
        static fn (mixed $bytes): ?string => null === $bytes ? null : round((float) $bytes / 1048576, 1).' МБ',
    ))
    ->column('Хеш', 'hash', Format::callback(
        static fn (mixed $value, FormatContext $context) => Html::tag('code', [], substr($context->text($value), 0, 8)),
    ));
```

### Format::template: Twig-шаблон

Когда нужна своя разметка, используйте `Format::template()`. Шаблон получает переменные `value` (входное значение; `Markup` печатается как есть),
`original` (значение до форматтеров), `row` (текущая строка или `null`) и свои переменные. Шаблон вызывается и для `null`,
так что сам решает, как показать отсутствие данных. Имена `value`, `original` и `row` занять нельзя.

```php
->column('Автор', 'author.name', Format::template('admin/user/_author_cell.html.twig', ['size' => 'sm']))
```

```twig
{# templates/admin/user/_author_cell.html.twig #}
{% import '@PageRender/components/_theme.html.twig' as theme %}
{% if original is null %}
    <span class="{{ theme.muted() }}">не назначен</span>
{% else %}
    <span class="inline-flex items-center gap-2">
        <span class="{{ theme.badge('info') }}">{{ original|first|upper }}</span>
        {{ value }}
        {% if row.id is defined %}<span class="{{ theme.muted() }}">#{{ row.id }}</span>{% endif %}
    </span>
{% endif %}
```

Автоэкранирование Twig защищает данные в таком шаблоне так же, как `Html::tag()` в PHP.

## Свои виджеты форм { #form-widgets }

Виджет определяет, как рисуется поле формы. Встроенные виджеты: `switch`, `code`, `choice_buttons`, `collection`.
Свои регистрируются в конфиге: ключ — имя виджета (строчные буквы, цифры и `_`, начинается с буквы).

```yaml
# config/packages/page_render.yaml
page_render:
    form:
        widgets:
            char_counter:
                template: 'admin/widgets/char_counter.html.twig'
                scripts: ['js/char-counter.js']
                stylesheets: ['css/char-counter.css']
```

Виджет подключается к полю методом `widget()`:

```php
use PageRender\Block\FormBlock;
use PageRender\Form\Field;

FormBlock::create($form)->rows(
    'title',
    Field::create('summary')->widget('char_counter'),
);
```

### Шаблон виджета

Шаблон получает переменные:

| Переменная | Что это |
|---|---|
| `field` | `FormView` поля |
| `config` | объект `PageRender\Form\Field` (`config.name`, `config.widget`, `config.width` и т.д.) |
| `block` | блок формы (`FormBlock` или `TabbedFormBlock`) |
| `label` | метка: строка, `false` (скрыта) или `null` (метка из `FormType`) |
| `help` | подсказка (строка) или `null` |
| `vars` | переменные для `form_row()`, в которые уже применена конфигурация `Field` (атрибуты с добавленными классами, `row_attr`, метка, подсказка) |

Шаблон обязан вывести метку, сам виджет, подсказку и ошибки поля. Проще всего вызвать `form_row(field, vars)`.
Ключ `vars.attr` есть, только если у `Field` заданы атрибуты, поэтому при дополнении атрибутов берите `vars.attr ?? field.vars.attr`:

```twig
{# templates/admin/widgets/char_counter.html.twig #}
<div data-char-counter>
    {{- form_row(field, vars|merge({attr: (vars.attr ?? field.vars.attr)|merge({'data-char-counter-input': ''})})) -}}
    <p class="text-sm" data-char-counter-output aria-live="polite"></p>
</div>
```

Файл `public/js/char-counter.js` подключается только на страницах, где виджет используется. Скрипт лежит файлом, поэтому работает под CSP:

```js
// public/js/char-counter.js
document.addEventListener('input', (event) => {
    const input = event.target.closest?.('[data-char-counter-input]');
    if (!input) {
        return;
    }
    const output = input.closest('[data-char-counter]')?.querySelector('[data-char-counter-output]');
    if (output) {
        output.textContent = input.value.length + (input.maxLength > 0 ? ' / ' + input.maxLength : '');
    }
});
```

Заметки:

- Ассеты виджета (`scripts` и `stylesheets`) подключаются только на страницах, где виджет используется, и только один раз.
- Для одноразового поля без регистрации есть `Field::create('x')->template('admin/form/_x.html.twig')`. Шаблон получает те же переменные,
  но ассеты в этом случае нужно подключить самим (`Page::script()` или `TemplateBlock`).
- Имя неизвестного виджета вызывает исключение со списком зарегистрированных.
- Если задать виджет с именем встроенного, он заменит встроенный.
- Скрипты, которые навешиваются на поля, работают и для полей, добавленных в коллекцию позже: слушайте события на `document` (как выше)
  или событие `pr:collection-add`, см. [JavaScript](javascript.md#events).

## Twig-функции { #twig-functions }

Все функции бандла начинаются с `page_render_`. Они нужны для своих шаблонов: блоков, виджетов, layout.

### Значения и текст

| Функция | Назначение |
|---|---|
| `page_render_value(value, formatters = [], row = null)` | `Markup` значения после форматтеров |
| `page_render_path(row, path, formatters = [])` | `Markup` значения `row.path` после форматтеров |
| `page_render_text(label, params = {}, domain = null)` | строка метки (`TranslatableInterface` переводится) |
| `page_render_json(data, pretty = false)` | безопасный JSON для `data-*` и `<script type="application/json">` |
| `page_render_attrs(attrs)` | строка атрибутов с проверкой имён и экранированием (с ведущим пробелом) |

```twig
{# dateFormat передан через Page::with('dateFormat', Format::date('d.m.Y')) #}
<td>{{ page_render_path(user, 'createdAt', dateFormat) }}</td>
<td>{{ page_render_value(user.createdAt, dateFormat) }}</td>
<a{{ page_render_attrs({href: url, 'data-id': user.id, class: ['btn', active ? 'active' : null]}) }}>
```

!!! note "Что проверяет `page_render_attrs()`"
    - Имена атрибутов: допустимы буквы, цифры, `_`, `-`, `:`, `.`, `@`. Обработчики `on*` и `srcdoc` запрещены: `InvalidArgumentException`.
    - URL-атрибуты (`href`, `src`, `action`, `formaction`, `poster`, `cite`, `ping`, `xlink:href`, `data-pr-href`) проходят `Html::safeUrl()`.
      Небезопасный адрес (`javascript:`, `data:`, `vbscript:`, обфусцированные варианты) убирает атрибут целиком.
    - Значения экранируются.

    Атрибут `style` не проверяется: стили из данных пользователя не подставляйте.

В `page_render_value()` и `page_render_path()` форматтеры передаются объектами PHP (один или список), поэтому их обычно создают в контроллере
и передают шаблону через `Page::with()`. В `page_render_attrs()` значение `null` или `false` пропускает атрибут, `true` даёт булев атрибут,
а список склеивается через пробел.

### Блоки и действия

| Функция | Назначение |
|---|---|
| `page_render_block(block, vars = {})` | рендер блока в изолированном контексте |
| `page_render_action(action)`, `page_render_actions(list)` | действия без строки: `ResolvedAction`, `ResolvedDropdown` или `null`; скрытые убираются |
| `page_render_row_action(action, row)`, `page_render_row_actions(list, row)` | действия для строки |
| `page_render_is_granted(attribute, subject = null)` | проверка прав (нужен `symfony/security-bundle`; без него бросает исключение, если `attribute` не `null`) |
| `page_render_link_rel(target, url, rel = null, noreferrer = true)` | значение `rel` для ссылки или формы, открываемой в другом окне |

Разрешённые действия выводятся шаблоном `@PageRender/components/actions.html.twig`:

```twig
{# actions: список Action, переданный в шаблон, например через TemplateBlock::create(..., ['actions' => [...]]) #}
{{ include('@PageRender/components/actions.html.twig', {actions: page_render_actions(actions)}, with_context = false) }}
```

### Иконки

| Функция | Назначение |
|---|---|
| `page_render_icon_template(name)` | имя шаблона иконки `@PageRender/icons/<name>.svg.twig` или `null`. В режиме debug неизвестное имя бросает исключение со списком иконок |

Обычно иконки выводят через макрос `icons.icon(name, class, label)`, см. [Свои шаблоны и оформление](customization.md#icons).

### Таблицы

| Функция | Назначение |
|---|---|
| `page_render_cell(column, row)` | `Markup` ячейки |
| `page_render_table_columns(block)` | колонки, доступные пользователю (`grantedIf()` применён) |
| `page_render_table_row_link(block, row)` | `ResolvedAction` ссылки строки или `null` |
| `page_render_pagination_url(pagination, page)` | URL страницы пагинации |
| `page_render_sort_url(sort, field, pagination = null)` | URL ссылки сортировки (переключает направление и сбрасывает страницу) |

### Формы

| Функция | Назначение |
|---|---|
| `page_render_form_layout(block)` | проверенная раскладка полей блока формы |
| `page_render_form_pending_errors(form)` | число ещё не выведенных view с ошибками |
| `page_render_form_reset(block, turbo_frame = null)` | ссылка «Сбросить» блока формы (действие) или `null` |
| `page_render_form_action(block)` | action формы: из `FormType`, иначе текущий URL |
| `page_render_form_query_fields(block)` | скрытые поля, которые сохраняют остальные параметры query при применении GET-фильтра |
| `page_render_form_active_filters(block)` | число заполненных полей отправленного фильтра |
| `page_render_form_next_index(collection_view)` | индекс следующего элемента коллекции (`data-index`) |
| `page_render_widget(name)` | `WidgetDefinition` зарегистрированного виджета |

Часть этих функций нужна только шаблонам бандла. Для своих блоков и виджетов обычно хватает `page_render_value()`, `page_render_path()`,
`page_render_text()`, `page_render_attrs()`, `page_render_json()` и `page_render_block()`.

Глобальная переменная `page_render_config` с настройками бандла описана на странице [Конфигурация](configuration.md#page-render-config).

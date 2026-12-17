# Конфигурация

Бандл настраивается в `config/packages/page_render.yaml`. Без файла работают значения по умолчанию.

Ниже все опции с их значениями по умолчанию. Строки с комментарием «по умолчанию» можно не указывать.

```yaml
# config/packages/page_render.yaml
page_render:
    theme:
        name: rose                                   # по умолчанию; rose | tailadmin | tailwind
        style: petal                                 # по умолчанию; только Rose UI: petal | rail
        color_scheme: auto                           # по умолчанию; auto | light | dark
        fonts: true                                  # по умолчанию; только Rose UI
        stylesheet: true                             # по умолчанию
    layout: '@PageRender/layout.html.twig'           # по умолчанию
    template: '@PageRender/page.html.twig'           # по умолчанию
    form_theme: '@PageRender/form/theme.html.twig'   # по умолчанию
    breadcrumbs:
        root: { label: 'Главная', route: app_admin } # по умолчанию корневой крошки нет
    date_format: 'd.m.Y H:i'                         # по умолчанию
    empty_value: '—'                                 # по умолчанию
    pagination: { window: 5 }                        # по умолчанию
    csrf_token_id: page_render_action                # по умолчанию
    script: true                                     # по умолчанию
    form:
        widgets:                                     # по умолчанию свои виджеты не заданы
            editorjs: { template: 'admin/widgets/editorjs.html.twig', scripts: ['js/editorjs.js'], stylesheets: [] }
```

## `theme`

Оформление: слой шаблонов поверх базовых и готовый CSS. Тема задаётся строкой (имя темы) или массивом.
Эти две записи равны:

```yaml
page_render:
    theme: tailadmin
```

```yaml
page_render:
    theme:
        name: tailadmin
```

| Ключ | Значения | По умолчанию | Описание |
|---|---|---|---|
| `name` | `rose`, `tailadmin`, `tailwind` | `rose` | Тема. `rose` — Rose UI, `tailadmin` — токены TailAdmin v2, `tailwind` — штатная палитра Tailwind |
| `stylesheet` | `true`, `false` | `true` | Подключать готовый CSS `bundles/pagerender/themes/<name>.css`. Выключите, если CSS собирает приложение (см. [своя сборка Tailwind](themes.md#own-tailwind)) |
| `color_scheme` | `auto`, `light`, `dark` | `auto` | `auto`: выбор пользователя или системы, который ставит `theme-head.js` до первой отрисовки. `light` и `dark` фиксируют схему атрибутом `<html data-theme>` с сервера |
| `style` | `petal`, `rail` | `petal` | Только Rose UI: «Лепесток» (парящие карточки, заголовки с засечками) или «Рельс» (компактнее, строгие рамки). Атрибут `<html data-style>` |
| `fonts` | `true`, `false` | `true` | Только Rose UI: подключать шрифты Manrope, Lora и Onest (лицензия SIL OFL 1.1). `false` — системные шрифты |

Ключи `style` и `fonts` у тем `tailadmin` и `tailwind` принимаются, но ни на что не влияют.
Подробности про темы, тёмную схему и CSS: [Темы](themes.md).

## `layout`

Шаблон, который наследует шаблон страницы. Значение по умолчанию `@PageRender/layout.html.twig` — минимальный HTML5-документ.
Для настоящей админки укажите свой layout:

```yaml
page_render:
    layout: 'admin/base.html.twig'
```

Layout обязан объявить блоки `title`, `stylesheets`, `body` и `javascripts`. Как это сделать, показано на странице
[Установка и первая страница](getting-started.md#layout).

## `template`

Шаблон страницы. По умолчанию `@PageRender/page.html.twig`: он наследует `layout` и заполняет четыре блока.
Свой шаблон нужен, если в вашем layout блоки названы по-другому. Для одной страницы шаблон задаётся методом `Page::template()`.

## `form_theme`

Тема форм Symfony, которой рисуются `FormBlock` и `TabbedFormBlock`. По умолчанию `@PageRender/form/theme.html.twig`.
Частично её можно переопределить, расширив версию темы, см. [Свои шаблоны и оформление](customization.md#form-theme).

## `breadcrumbs`

### `breadcrumbs.root`

Крошка, которая добавляется в начало каждой страницы, у которой есть свои крошки. По умолчанию не задана.

| Ключ | Тип | Описание |
|---|---|---|
| `label` | строка, обязательный | Текст крошки |
| `route` | строка | Имя роута |
| `route_params` | массив | Параметры роута |
| `url` | строка | Готовый URL вместо роута |
| `translation_domain` | строка | Домен, в котором переводится `label` |

`route` и `url` взаимоисключающие: если указаны оба, конфигурация не пройдёт проверку.
Корневую крошку убирает на конкретной странице метод `Page::withoutRootBreadcrumb()`.
У страницы без собственных крошек корневой крошки нет вовсе.

```yaml
page_render:
    breadcrumbs:
        root:
            label: 'breadcrumbs.home'
            translation_domain: admin
            route: app_admin
            route_params: { section: dashboard }
```

## `date_format`

Формат дат по умолчанию, `d.m.Y H:i`. Применяется к значениям `DateTimeInterface`, которые выводятся без форматтера,
и к `Format::date()` без аргумента формата. Даты выводятся в таймзоне Twig (`twig.date.timezone`).

## `empty_value`

Как выводится пустое значение (`null`), по умолчанию `—`. Используется таблицами, карточками просмотра и форматтерами.

## `pagination`

| Ключ | Тип | По умолчанию | Описание |
|---|---|---|---|
| `window` | целое, не меньше 1 | `5` | Сколько ссылок на страницы показывать вокруг текущей |

## `csrf_token_id`

Идентификатор CSRF-токена POST-действий (`Action::delete()`, `Action::post()`). По умолчанию `page_render_action`.
Идентификатор один на все строки таблицы, поэтому сессия не разрастается. Проверка токена в контроллере описана в разделе [Безопасность](security.md).

## `script`

Подключать `bundles/pagerender/page-render.js` на каждой странице. По умолчанию `true`. Скрипт отвечает за вкладки, меню, подтверждения,
коллекции форм, ссылки строк и закрываемые сообщения. С `script: false` эти элементы остаются без поведения,
подробности и способы заменить скрипт описаны на странице [JavaScript](javascript.md#disable-script).

## `form.widgets`

Свои виджеты форм. Ключ — имя виджета (строчные буквы, цифры и `_`, начинается с буквы), значение — массив.

| Ключ | Тип | Описание |
|---|---|---|
| `template` | строка, обязательный | Twig-шаблон виджета |
| `scripts` | список строк | Скрипты виджета (пути для `asset()` или абсолютные URL) |
| `stylesheets` | список строк | Стили виджета |

Ассеты виджета подключаются только на страницах, где виджет используется. Использовать виджет в поле можно так:
`Field::create('body')->widget('editorjs')`. Встроенные виджеты: `switch`, `code`, `choice_buttons`, `collection`.
Если задать виджет с таким же именем, он заменит встроенный. Пример полного виджета: [Свои блоки, форматтеры, виджеты](extending.md#form-widgets).

## Требования окружения

Контейнер не соберётся и бросит `LogicException` с подсказкой, если выключены:

- `framework.assets` (`symfony/asset`): шаблоны используют функцию `asset()`;
- `framework.translator` (`symfony/translation`): без переводчика все метки превратились бы в ключи.

## Глобальная переменная `page_render_config` { #page-render-config }

Часть настроек доступна во всех Twig-шаблонах как глобальная переменная `page_render_config`.
Она нужна для layout и своих шаблонов.

| Ключ | Значение |
|---|---|
| `layout` | `page_render.layout` |
| `template` | `page_render.template` |
| `form_theme` | `page_render.form_theme` |
| `date_format` | `page_render.date_format` |
| `empty_value` | `page_render.empty_value` |
| `pagination_window` | `page_render.pagination.window` |
| `script` | `page_render.script` |
| `script_path` | путь скрипта бандла: `bundles/pagerender/page-render.js` |
| `theme` | настройки темы (таблица ниже) |

Ключи `page_render_config.theme`:

| Ключ | Значение |
|---|---|
| `name` | имя темы: `rose`, `tailadmin` или `tailwind` |
| `color_scheme` | `auto`, `light` или `dark` |
| `style` | `petal` или `rail` для Rose UI, `null` у других тем |
| `stylesheet` | путь готового CSS темы для `asset()` или `null`, если `stylesheet: false` |
| `fonts_stylesheet` | путь CSS шрифтов или `null` (шрифты есть только у Rose UI, и только при `fonts: true`) |
| `head_script` | путь `theme-head.js` или `null`, если схема зафиксирована (`light` или `dark`) |
| `html_attributes` | атрибуты `<html>`, которые задаёт сервер: `data-style` (Rose UI) и `data-theme`, если схема зафиксирована |

Пример использования в layout:

```twig
<html{{ page_render_attrs({lang: 'ru'}|merge(page_render_config.theme.html_attributes)) }}>
<head>
    {% if page_render_config.theme.name == 'rose' %}
        {# что-то только для Rose UI #}
    {% endif %}
    <link rel="stylesheet" href="{{ asset('styles/app.css') }}">
</head>
```

Функция `page_render_attrs()` проверяет имена атрибутов, запрещает обработчики `on*`, убирает атрибуты с небезопасными URL и экранирует значения. Подробнее о ней и об остальных функциях: [Свои блоки, форматтеры, виджеты](extending.md#twig-functions).

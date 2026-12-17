# PageRender Bundle

Документация: [ivan08.github.io/page-render-bundle](https://ivan08.github.io/page-render-bundle/)

Symfony-бандл для страниц админки, которые собираются из PHP-объектов. Контроллер описывает страницу конструктором
(`Page`, таблица, карточка просмотра, форма, вкладки, действия) и возвращает её. Бандл сам рендерит её общими
Twig-шаблонами, поэтому шаблон под каждый роут писать не нужно.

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

- Все значения экранируются в одном месте. Форматтеры отдают либо текст, либо `Twig\Markup`, собранный из экранированных частей.
  В шаблонах бандла нет `|raw`, а URL проходят allow-list схем.
- Готовое оформление без сборки CSS в приложении. По умолчанию это Rose UI; на выбор — TailAdmin или чистый Tailwind,
  либо свои шаблоны. Во всех темах есть тёмная схема, ARIA и клавиатурная навигация.
  Небольшой скрипт без зависимостей работает через `data-*` и совместим с CSP: нет ни inline-обработчиков, ни Alpine.
- Невалидная отправленная форма автоматически получает ответ 422. Есть поддержка Turbo: фреймы и ленивые вкладки.
- Требования: PHP 8.4+, Symfony 7.4 или 8.x, Twig 3.21+.

Содержание: [Установка](#установка) · [Темы](#темы) · [Конфигурация](#конфигурация) · [Страница](#страница) · [Блоки](#блоки) ·
[Значения и форматтеры](#значения-и-форматтеры) · [Действия](#действия) · [Таблицы](#таблицы) · [Формы](#формы) ·
[Вкладки и Turbo](#вкладки-и-turbo) · [Расширение](#расширение) · [Безопасность](#безопасность) · [Разработка](#разработка)

Полный пример CRUD лежит в [`examples/Admin`](examples/Admin). Устройство бандла описано в [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md).

## Установка

```bash
composer require ivan08/page-render-bundle
```

Если пакет ещё не опубликован на Packagist, подключите репозиторий GitHub напрямую:

```json
{
    "repositories": [{ "type": "vcs", "url": "https://github.com/Ivan08/page-render-bundle" }],
    "require": { "ivan08/page-render-bundle": "^1.0" }
}
```

Бандл регистрируется в `config/bundles.php` (Symfony Flex без рецепта этого не делает):

```php
// config/bundles.php
return [
    // ...
    PageRender\PageRenderBundle::class => ['all' => true],
];
```

```bash
php bin/console assets:install   # public/bundles/pagerender: CSS тем, шрифты, page-render.js, theme-head.js
```

Бандлу нужны включённые `framework.assets` и `framework.translator` (в Symfony они включены по умолчанию).
Если что-то из этого выключено, контейнер не соберётся, а ошибка подскажет, что включить. Необязательные пакеты:

| Пакет | Что даёт |
|---|---|
| `symfony/form` | `FormBlock`, `TabbedFormBlock`, виджеты |
| `symfony/security-csrf` (+ `framework.csrf_protection`) | CSRF-токены POST-действий (удаление и т.п.) |
| `symfony/security-bundle` | `grantedIf()` у действий, колонок, полей и вкладок; `page_render_is_granted()`; атрибут `#[IsCsrfTokenValid]` |
| `doctrine/orm` | `PageRender\Bridge\Doctrine\DoctrinePaginator` |

Если пакета нет, а возможность используется, бандл бросает `LogicException` с подсказкой, что установить.

### Темы

Бандл приходит с готовым оформлением: шаблоны, собранный CSS, шрифты и иконки. Ставить Node и собирать CSS в приложении
не нужно. Тема выбирается в конфиге:

| Тема | Что это |
|---|---|
| `rose` (по умолчанию) | [Rose UI](https://github.com/Ivan08/rose-ui): компоненты на Tailwind CSS v4, стили «Лепесток» (`petal`) и «Рельс» (`rail`), шрифты Manrope, Lora и Onest |
| `tailadmin` | токены TailAdmin v2 на Tailwind v4 |
| `tailwind` | штатная палитра Tailwind v4 без своих токенов: indigo, gray, emerald, amber, red, sky |

```yaml
# config/packages/page_render.yaml
page_render:
    theme: rose                 # rose | tailadmin | tailwind
    # полная форма:
    # theme:
    #     name: rose
    #     style: petal          # только Rose UI: petal | rail
    #     color_scheme: auto    # auto (выбор пользователя или системы) | light | dark
    #     fonts: true           # только Rose UI: свои шрифты; false — системные
    #     stylesheet: true      # подключать готовый CSS темы; false — CSS собирает приложение
```

После `assets:install` готовые файлы лежат в `public/bundles/pagerender/`:
- `themes/<тема>.css` — CSS темы;
- `themes/rose-fonts.css` и `themes/fonts/` — шрифты Rose UI;
- `theme-head.js` — ставит `<html data-theme>` до первой отрисовки;
- `page-render.js` — поведение компонентов.

Layout бандла подключает их сам. В свой layout добавьте include `theme_head` и атрибуты `<html>` (см. [Layout](#layout)):
без атрибутов `style: rail` и фиксированная `color_scheme` не действуют.

**Тёмная тема** во всех темах включается атрибутом `<html data-theme="dark">`.
- `color_scheme: auto` (по умолчанию): `theme-head.js` берёт выбор пользователя из `localStorage['rose:theme']` (`light`/`dark`),
  а без него — системную настройку. Ключ тот же, что у переключателя темы Rose UI.
- `light` или `dark` фиксируют схему атрибутом с сервера, и скрипт не нужен.

**Стиль Rose UI** задаётся атрибутом `<html data-style="petal|rail">`.
- «Лепесток» (`petal`) — парящие карточки и заголовки с засечками.
- «Рельс» (`rail`) — компактнее, со строгими рамками.

**Свой фирменный цвет для Rose UI** задаётся двумя числами в CSS приложения. Объявите их после CSS темы и вне `@layer`:

```css
:root { --rose-brand-h: 250; --rose-brand-c: 0.12; }   /* оттенок и насыщенность в OKLCH */
```

**Своя сборка Tailwind.** Если приложение собирает Tailwind само, например чтобы использовать утилиты Tailwind или классы
Rose UI в своих шаблонах (нужен Tailwind CSS 4.1 или новее):
1. выключите готовый CSS (`stylesheet: false`);
2. импортируйте исходник темы после Tailwind.

```css
/* assets/styles/app.css */
@import "tailwindcss";
@import "../../vendor/ivan08/page-render-bundle/themes/rose/theme.css";  /* или tailadmin/theme.css, tailwind/theme.css */
```

`theme.css` подключает токены и компоненты темы и сканирует шаблоны бандла (`@source`). Шаблоны приложения,
в том числе переопределённые в `templates/bundles/PageRenderBundle/`, Tailwind сканирует как исходники приложения.

Не подключайте готовый CSS темы вместе с собственной сборкой Tailwind:
- обе сборки содержат preflight;
- обе объявляют одни и те же переменные `--color-*`.

**Свои шаблоны.** Любой шаблон бандла переопределяется файлом `templates/bundles/PageRenderBundle/<путь>`. Как это устроено:
- Шаблон ищется сначала в приложении, затем в слое выбранной темы (`themes/<тема>/templates/`), затем в базовых шаблонах бандла.
- Версия темы доступна как `@PageRenderTheme/<путь>`, базовая версия бандла как `@!PageRender/<путь>`.
  Свой файл расширяет или подключает версию темы только под этими именами: `@PageRender/<путь>` указывает на сам файл.
- Иконки лежат по одной в `icons/<имя>.svg.twig`.

Частично переопределяются два шаблона:
- **Макросы оформления**, `components/_theme.html.twig`. Классы всех компонентов собраны в этих макросах.
  Файл расширяет версию темы и объявляет только изменённые макросы, остальные Twig берёт из версии темы.
  Аргументы макроса те же, что у макроса темы: имена и порядок. Макросы темы не вызывают друг друга, поэтому переопределённый макрос меняет только себя.
  Файл без `extends` заменяет все макросы сразу: пропущенный макрос ломает страницы ошибкой `Macro "…" is not defined`.
- **Тема форм**, `form/theme.html.twig`. Файл расширяет версию темы и переопределяет нужные блоки.
  Список блоков описан в комментарии шаблона бандла, `templates/form/theme.html.twig`.

```twig
{# templates/bundles/PageRenderBundle/components/_theme.html.twig #}
{% extends '@PageRenderTheme/components/_theme.html.twig' %}

{% macro page_title() -%}
    text-3xl font-bold tracking-tight
{%- endmacro %}
```

```twig
{# templates/bundles/PageRenderBundle/form/theme.html.twig #}
{% extends '@PageRenderTheme/form/theme.html.twig' %}

{%- block page_render_switch -%}
    <span class="my-switch">{{ parent() }}</span>
{%- endblock -%}
```

Новые классы попадают в CSS только при своей сборке Tailwind (см. выше): готовый CSS темы собран из классов шаблонов бандла.

Остальные шаблоны переопределяются файлом целиком:
- Twig-блоки есть только у `layout.html.twig`, `page.html.twig` и `form/theme.html.twig`.
  У остальных шаблонов их нет: `{% block %}` в наследнике ничего не изменит и не даст ошибки.
- Возьмите исходный файл (`themes/<тема>/templates/<путь>`, а если его там нет, то `templates/<путь>`) и измените копию.
- Чтобы только обернуть вывод, подключите версию темы: `{{ include('@PageRenderTheme/<путь>') }}`.

### Layout

Шаблон страницы `@PageRender/page.html.twig` наследует layout из `page_render.layout` и заполняет в нём четыре блока:
`title`, `stylesheets`, `body` и `javascripts`. В `stylesheets` и `javascripts` вызывается `parent()`, а скрипт бандла подключается с `defer`.

```yaml
# config/packages/page_render.yaml
page_render:
    layout: 'admin/base.html.twig'
```

```twig
{# templates/admin/base.html.twig #}
<!DOCTYPE html>
<html{{ page_render_attrs({lang: 'ru'}|merge(page_render_config.theme.html_attributes)) }}>
<head>
    {{ include('@PageRender/components/theme_head.html.twig') }}   {# CSS и шрифты темы, theme-head.js: первыми в <head> #}
    <title>{% block title %}{% endblock %} — Админка</title>
    {% block stylesheets %}<link rel="stylesheet" href="{{ asset('styles/app.css') }}">{% endblock %}
    {% block javascripts %}{% endblock %}
</head>
<body>
    {{ include('admin/_menu.html.twig', {active: page.activeMenu|default(null)}) }}
    <main id="main">{% block body %}{% endblock %}</main>
</body>
</html>
```

`theme_head.html.twig` выводит то, что включено в `page_render.theme`: `theme-head.js`, шрифты и CSS темы.
`html_attributes` — это атрибуты `<html>` из конфига: `data-style` (Rose UI) и `data-theme`, если схема зафиксирована.

Layout также получает переменные `page` (объект `Page`, например `page.activeMenu`) и `page_render` (view-модель страницы).
Если блока с нужным именем в layout нет, `PageRenderer` бросает исключение со списком недостающих блоков.
Twig в такой ситуации ничего не сообщает, и страница вышла бы пустой.

Если в layout блоки названы по-другому (`content`, `scripts`, ...), укажите свой шаблон страницы:

```yaml
page_render:
    template: 'admin/page.html.twig'
```

```twig
{# templates/admin/page.html.twig #}
{% extends 'admin/base.html.twig' %}
{% block page_title %}{{ page_render.title }}{% endblock %}
{% block content %}{{ include('@PageRender/_page_content.html.twig') }}{% endblock %}
{% block scripts %}
    {{ parent() }}
    {% for src in page_render.scripts %}<script src="{{ asset(src) }}" defer></script>{% endfor %}
{% endblock %}
```

Шаблон по умолчанию `@PageRender/layout.html.twig` — минимальный HTML5-документ с ресурсами темы, skip-link,
`<main>` и flash-сообщениями. Его хватает для простых админок. Меню и шапку приложения добавляет свой layout:
- для Rose UI это каркас `.app`/`.sidebar`/`.topbar` из [документации Rose UI](https://ivan08.github.io/rose-ui/docs/layout.html);
- его классы уже есть в готовом CSS темы `rose`.

## Конфигурация

```yaml
page_render:
    theme: rose                                      # тема или { name, style, color_scheme, fonts, stylesheet }, см. «Темы»
    layout: '@PageRender/layout.html.twig'           # шаблон, который наследует шаблон страницы
    template: '@PageRender/page.html.twig'           # шаблон страницы (для одной страницы — Page::template())
    form_theme: '@PageRender/form/theme.html.twig'
    breadcrumbs:
        root: { label: 'Главная', route: app_admin }  # или url: '/admin'; route_params; translation_domain
    date_format: 'd.m.Y H:i'                         # формат дат по умолчанию (в таймзоне Twig)
    empty_value: '—'                                 # как выводится пустое значение
    pagination: { window: 5 }                        # сколько номеров страниц показывать вокруг текущей
    csrf_token_id: page_render_action                # id CSRF-токена POST-действий
    script: true                                     # подключать bundles/pagerender/page-render.js
    form:
        widgets:                                     # свои виджеты форм
            editorjs: { template: 'admin/widgets/editorjs.html.twig', scripts: ['js/editorjs.js'], stylesheets: [] }
```

## Страница

```php
return Page::create('Редактирование статьи')       // string или TranslatableInterface
    ->activeMenu('posts')                           // ключ пункта меню для layout
    ->breadcrumb('Статьи', 'app_post_index')        // label, route, params | url
    ->breadcrumb($post->getTitle())                 // последняя крошка — текущая страница
    ->actions(Action::back('app_post_index'))        // кнопки в шапке страницы
    ->add($form, $sidebar)                          // блоки
    ->stylesheet('css/posts.css')->script('js/posts.js')
    ->with('post', $post)                           // переменные для своих шаблонов
    ->status(Response::HTTP_ACCEPTED);              // необязательно
```

- Если контроллер возвращает `Page`, листенер `kernel.view` превращает её в `Response`.
  Для ручного рендера есть сервис `PageRender\Rendering\PageRenderer` с методами `render()`, `renderResponse()` и `renderBlock()`.
- Статус ответа выбирается так: сначала `Page::status()`, затем 422, если на странице есть отправленная невалидная форма, иначе 200.
- `withoutRootBreadcrumb()` убирает корневую крошку из конфига. `template()` задаёт свой шаблон страницы.
  `turboFrame(id)` описан в разделе [Вкладки и Turbo](#вкладки-и-turbo).
- Имена `page`, `page_render` и `block` зарезервированы и в `with()` не принимаются.

## Блоки

| Блок | Назначение |
|---|---|
| `TableBlock` | таблица: колонки, сортировка, пагинация, действия строки, ссылка на строку |
| `DetailsBlock` | карточка просмотра «метка — значение» в одну или две колонки |
| `FormBlock` | форма Symfony: обычная (`create`) или фильтр (`filter`) |
| `TabbedFormBlock` | форма с вкладками (вкладки, вертикальные вкладки, вкладки-ссылки, вкладки-шаблоны) |
| `TabsBlock` + `TabPanel` | вкладки с любыми блоками внутри, ленивые вкладки через turbo-frame |
| `SectionBlock` | карточка с заголовком, описанием, действиями и дочерними блоками |
| `GridBlock` | адаптивная сетка из 1–4 колонок (`add(...)`, `addSpanning(block, span)`) |
| `ActionBarBlock` | панель действий (`start(...)`, `end(...)`) |
| `AlertBlock` | сообщение `info/success/warning/danger`, может закрываться |
| `TemplateBlock` | любой шаблон приложения со своими переменными и ассетами |

У каждого блока есть `id()` (DOM id; если не задан, генерируется случайный) и `cssClass()`.
Блоки рендерятся в изолированном контексте и получают только `block`, `page`, `page_render` и переменные `Page::with()`.

```php
DetailsBlock::create($order)
    ->title('Заказ')
    ->columns(2)
    ->field('Номер', 'number')
    ->field('Клиент', 'customer.name', Format::route('app_customer_show', ['id' => Row::path('customer.id')]))
    ->field('Сумма', 'total', Format::number(2, ',', ' ', ' ₽'))
    ->row('Комментарий менеджера', $note)            // значение, а не путь
    ->actions(Action::edit('app_order_edit', ['id' => Row::path('id')]));

SectionBlock::create('Доставка')->add(
    GridBlock::create(3)->addSpanning($addressDetails, 2)->add($mapBlock),
);
```

## Значения и форматтеры

Путь (`'customer.name'`) или `Closure(row)` выбирает значение строки. Затем значение проходит через цепочку форматтеров.
Без форматтеров вывод по умолчанию такой:
- `null` → `empty_value`;
- bool → «Да/Нет»;
- `BackedEnum` → value, `UnitEnum` → имя case;
- `TranslatableInterface` переводится;
- даты выводятся в формате `date_format` в таймзоне Twig;
- `Stringable` → строка, iterable → значения через запятую.

Фасад `PageRender\Formatter\Format`:

| Фабрика | Результат |
|---|---|
| `date(?format, timezone)` | дата; таймзона по умолчанию — Twig, `false` — таймзона самого значения |
| `number(decimals, decPoint, thousandsSep, suffix)` | число |
| `boolean(?true, ?false)`, `booleanBadge(...)` | метки для bool |
| `badge(variants, labels, default)` | цветной бейдж; варианты по значению или `Closure(value): Variant` |
| `enumLabel(labels)` | метка enum: карта, затем `TranslatableInterface`, затем метод `label()`/`getLabel()` |
| `route(name, params)`, `url('…/{value}' \| Closure(value, row))`, `linkValue()`, `email()`, `tel()` | ссылки, `->external()->title()->label()` |
| `truncate(length)` | обрезка по символам, полный текст в `title` |
| `list(?item, separator)`, `badges(...)`, `keyValue(labels, ?item)` | коллекции |
| `chain(...formatters)` | несколько форматтеров как один (например, для элементов `list()`) |
| `json(pretty)`, `capitalize()`, `image(url, w, h, alt)`, `default(text)` | прочее |
| `template(name, vars)`, `callback(Closure(value, ctx))` | свой шаблон или функция |

```php
->column('Языки', 'langs', Format::list(Format::chain(Format::capitalize(), Format::badge(), Format::url('https://{value}.example.com/'))))
->column('Аватар', 'avatar', Format::image('/uploads/avatars/{value}', 32, 32))
```

Свой форматтер реализует `FormatterInterface::format(mixed $value, FormatContext $context): mixed`.
Он возвращает текст (бандл его экранирует) или `Twig\Markup`; разметку собирайте через `Html::tag()` или `$context->render()`.

## Действия

Модель `PageRender\Action\Action` одна для шапки страницы, панелей, строк таблиц, карточек и подвала формы.

```php
Action::create('app_user_new');                                    // GET-ссылка с иконкой «плюс»
Action::show('app_user_show', ['id' => Row::path('id')]);          // параметр берётся из строки таблицы
Action::edit('app_user_edit', ['id' => $user->getId()]);
Action::delete('app_user_delete', ['id' => Row::path('id')]);      // POST + CSRF + подтверждение
Action::post('Опубликовать', 'app_post_publish', ['id' => Row::path('id')])->confirm('Опубликовать?');
Action::link('Сайт', url: fn (Shop $shop) => $shop->getUrl())->target('_blank');
Action::link('Экспорт', 'app_user_export')
    ->icon(Icon::Download)->variant(Variant::Secondary)->iconOnly()
    ->visibleIf(fn (User $u) => $u->isActive())->grantedIf('USER_EXPORT');
Dropdown::more(Action::show(...), Action::delete(...));            // меню «⋯»
```

- POST-действие рендерится отдельной формой. Внутри другой формы это кнопка с атрибутом `form="…"`, поэтому вложенных `<form>` не бывает.
  `_method` не подставляется.
- Действие скрывается, если `visibleIf` вернул не `true`, если `grantedIf` не прошёл или если параметр роута из строки
  (`Row::path()` или `Closure`) оказался null. Статический `null` передаётся роутеру, и тот отбрасывает необязательный параметр.
- URL проверяются: допустимы относительные, `http(s)`, `mailto:` и `tel:`. Опасный статический URL вызывает исключение,
  а опасный URL, пришедший из данных, просто скрывает действие.
- `target('_blank')` и именованный target с абсолютным URL получают `rel="noopener noreferrer"` (POST-формы — `noopener`).
  `attr(['rel' => 'opener'])` сохраняет `window.opener`.
- Ссылка с `confirm()` получает `data-turbo-prefetch="false"`, чтобы Turbo 8 не отправил запрос при наведении, до подтверждения.
- Иконка, которой нет среди встроенных и в `templates/bundles/PageRenderBundle/icons/<name>.svg.twig`, в режиме debug вызывает
  исключение со списком доступных иконок. Без debug действие показывает текстовую метку вместо пустой кнопки.

### CSRF

POST-действия получают токен с id `page_render_action` (опция `csrf_token_id`) в поле `_token`. Id один на все строки, поэтому сессия не разрастается.
Проверка в контроллере:

```php
#[Route('/{id}/delete', name: 'app_user_delete', methods: ['POST'])]
#[IsCsrfTokenValid('page_render_action')]          // нужен symfony/security-bundle: без него атрибут молча игнорируется
public function delete(User $user): Response { /* ... */ }

// Без SecurityBundle:
public function delete(User $user, Request $request, CsrfTokenProvider $csrf): Response
{
    if (!$csrf->isTokenValid($request)) {
        throw $this->createAccessDeniedException();
    }
    // ...
}
```

Токен по умолчанию прикладывается только к запросам на тот же origin: к роутам и к относительным URL. POST на абсолютный
или protocol-relative адрес получает токен только при явном `csrfTokenId('…')`. Свой id можно задать строкой или
`Closure(row)`; `csrfTokenId(false)` отключает токен.

## Таблицы

```php
$result = $paginator->paginate(                                  // DoctrinePaginator
    $repository->createListQueryBuilder($filter),
    Pagination::fromRequest($request, perPage: 20),               // ?page=; мусор в query безопасен
    Sort::fromRequest($request, ['name' => 'u.name', 'createdAt' => 'u.createdAt'], default: 'createdAt', direction: Sort::DESC),
);

TableBlock::fromResult($result)
    ->title('Пользователи')->showTotal()
    ->column('Имя', 'name')->sortable()
    ->column('Email', 'email', Format::email())
    ->column('Баланс', 'balance', Format::number(2))->align('right')->nowrap()
    ->column('Роль', 'role')->grantedIf('ROLE_SUPER_ADMIN')
    ->rowLink(Action::show('app_user_show', ['id' => Row::path('id')]))
    ->rowActions(Action::edit(...), Dropdown::more(Action::delete(...)))
    ->actions(Action::create('app_user_new'))
    ->emptyMessage('Пользователей нет');
```

- Без Doctrine: `TableBlock::create($rows)->pagination($pagination->withTotal($count))->sort($sort)`, либо `new PaginatedResult($items, $pagination, $sort)`.
- Сортировать можно только по полям из allow-list `Sort`. Ссылки пагинации и сортировки сохраняют остальные query-параметры и параметры роута.
  У каждой таблицы свои имена параметров (`Pagination(parameter: 'p2')`, `Sort(parameter: …)`).

## Формы

```php
FormBlock::create($form)
    ->title('Профиль')
    ->rows(
        Row::create(Field::create('firstName')->width(Width::Half), Field::create('lastName')->width(Width::Half)),
        'email',
        Field::create('active')->widget('switch'),
    )
    ->submit('Сохранить')
    ->cancel(Action::cancel('app_user_index'))
    ->secondary(Action::delete('app_user_delete', ['id' => $user->getId()]));

FormBlock::filter($filterForm);          // GET-фильтр: сворачивается, кнопка «Сбросить», счётчик активных фильтров

TabbedFormBlock::create($form)
    ->header('title')
    ->tab(
        Tab::create('main', 'Основное')->rows('slug', 'body'),
        Tab::create('seo', 'SEO')->tabs(VerticalTab::create('meta', 'Meta')->rows('metaTitle', 'metaDescription')),
        LinkTab::create('history', 'История', Action::link('История', 'app_post_history', ['id' => $id])),
        TemplateTab::create('preview', 'Превью', 'admin/post/_preview.html.twig', ['post' => $post]),
    );
```

- Тема формы дописывает свои классы к `attr.class`, а не затирает их. Ошибки и подсказки связаны через `aria-describedby`.
  Root-ошибки, в том числе CSRF, выводятся над формой. Поля, которые не размещены явно, выводятся в конце.
- Неизвестное поле вызывает исключение со списком доступных; поле, размещённое дважды, тоже вызывает исключение.
- Вкладки с ошибками помечаются, и после отправки открывается первая вкладка с ошибкой.
- Фильтр без имени формы (`getBlockPrefix() === ''`) требует `'allow_extra_fields' => true`, потому что в query есть
  ещё `page`, `sort` и `direction`. Проще дать форме имя (`filter[status]=…`).
- Встроенные виджеты: `switch`, `code`, `choice_buttons`, `collection` (добавление и удаление элементов по prototype).
  Свои виджеты объявляются в `page_render.form.widgets`. Шаблон виджета получает `field, config, block, label, help, vars`,
  а его ассеты подключаются только на страницах, где виджет используется.

## Вкладки и Turbo

```php
TabsBlock::create()->tab(
    TabPanel::create('main', 'Основное')->add($details),
    TabPanel::create('orders', 'Заказы')->count($ordersCount)->add($ordersTable),
    TabPanel::create('log', 'Журнал')->lazy($this->generateUrl('app_user_log', ['id' => $id])),
)->active('main');
```

- Вкладки реализуют ARIA tabs pattern со стрелками и Home/End. Активная вкладка хранится в `#hash` (несколько групп на странице: `#tab=orders,seo/meta`),
  поэтому сохраняется после перезагрузки и пагинации, в том числе для вложенных групп вкладок.
- `Page::turboFrame('items')` оборачивает блоки страницы в `<turbo-frame id="items" target="_top">`.
  Запрос с заголовком `Turbo-Frame: items` получает только содержимое фрейма, без layout.
  Пагинация, сортировка и фильтр остаются внутри фрейма, а обычные ссылки (просмотр, редактирование) открывают страницу целиком.
- Ленивая вкладка (`lazy(url, ?frameId)`) выводит `<turbo-frame src loading="lazy">`. Целевая страница должна объявить
  `Page::turboFrame(frameId)`; по умолчанию frameId совпадает с id вкладки.
- Turbo необязателен: без него `<turbo-frame>` остаётся инертным элементом, а ленивая вкладка показывает ссылку на содержимое.

## Расширение

- **Свой блок.** Унаследуйте `AbstractBlock` (или реализуйте `BlockInterface`) и укажите шаблон в `getTemplate()`.
  Если блоку нужны ассеты — `AssetAwareBlockInterface`, дочерние блоки — `ContainerBlockInterface`, форма — `FormAwareBlockInterface`
  (тогда работает статус 422). Дочерние блоки выводятся через `{{ page_render_block(child) }}`.
- **Шаблон приложения как блок:** `TemplateBlock::create('admin/stats/_chart.html.twig', ['data' => $data])->script('js/chart.js')`.
- **Свой форматтер:** `FormatterInterface`, либо `Format::template()` или `Format::callback()`.
- **Виджеты форм:** `page_render.form.widgets` или `Field::create('x')->template('admin/form/_x.html.twig')`.
- **Переопределение шаблонов:** `templates/bundles/PageRenderBundle/<путь>.html.twig`.
  - Классы оформления собраны в макросах `@PageRender/components/_theme.html.twig`; иконки лежат в `@PageRender/icons/<name>.svg.twig`.
  - Версия выбранной темы доступна как `@PageRenderTheme/<путь>`, базовая — как `@!PageRender/<путь>` (см. [Темы](#темы)).
  - У темы `rose` есть все 133 иконки Rose UI по их именам: `Action::link(...)->icon('bell')`.
- **Twig-функции** для своих шаблонов: `page_render_value()`, `page_render_path()`, `page_render_text()`, `page_render_attrs()`,
  `page_render_json()`, `page_render_block()`, `page_render_action(s)()`, `page_render_row_action(s)()`, `page_render_is_granted()`.
- **Переводы:** метки бандла лежат в домене `PageRenderBundle` (`ru`, `en`); переопределяются в `translations/PageRenderBundle.<locale>.*`.

## Безопасность

- Данные выводятся только через форматтеры и `page_render_value()`/`page_render_path()`, которые всё экранируют.
  `Twig\Markup` в данных считается доверенным HTML: не оборачивайте в него пользовательский ввод без санитайзера.
- Ссылки и `src` проходят `Html::safeUrl()`: `javascript:`, `data:` и обфусцированные варианты отклоняются.
  Это касается и атрибутов из `attr()` и `page_render_attrs()`: небезопасный URL убирает атрибут, а обработчики `on*` и `srcdoc` запрещены.
  Значения, подставляемые в шаблоны URL, кодируются, а dot-сегменты и protocol-relative результат отклоняются.
- `grantedIf()` только скрывает элементы интерфейса. Права проверяйте и в контроллерах.
- Подтверждение (`confirm()`) — это удобство, а не защита. Опасные операции делайте через POST.
- **Content Security Policy.** Страницы бандла работают без `'unsafe-inline'`:
  - в HTML нет inline-скриптов, обработчиков `on*` и атрибутов `style`;
  - `page-render.js` и `theme-head.js` подключаются файлами.

  Нужны такие источники:
  - `script-src 'self'`, `style-src 'self'`, `font-src 'self'`.
  - Тема `rose` дополнительно требует `img-src 'self' data:`: стрелки select, галочки, разделители крошек и иконка пустой
    таблицы нарисованы встроенными SVG (`data:image/svg+xml`), как в Bootstrap. Без `data:` эти элементы пропадают.
  - Темам `tailadmin` и `tailwind` `data:` не нужен.

## Разработка

```bash
composer install
npm install                  # jsdom, Tailwind CLI, шрифты: только для разработки бандла
vendor/bin/phpunit           # unit, integration, functional
vendor/bin/phpstan analyse   # level 8
npm test                     # public/page-render.js
npm run build:css            # public/themes/*.css, шрифты и иконки Rose UI из исходников тем
npm run check:css            # готовые файлы совпадают с исходниками (для CI)
bin/update-rose-ui.sh <ref>  # обновить исходники Rose UI в themes/rose/vendor/rose-ui, затем npm run build:css
php tests/bin/render-demo.php /tmp/page-render-demo --theme=rose --style=rail   # витрина и пример CRUD в статическом HTML
```

После изменения шаблонов или CSS тем пересоберите `public/themes` (`npm run build:css`) и закоммитьте результат:
приложения получают готовые файлы и сами CSS не собирают.

Тестовое ядро — `tests/Fixtures/TestKernel.php`, витрина со всеми блоками — `tests/Fixtures/Controller/ShowcaseController.php`.

## Лицензия

MIT, см. [`LICENSE`](LICENSE).

## Сторонние компоненты

В пакет входят компоненты со своими лицензиями:

| Компонент | Где | Лицензия |
|---|---|---|
| [Rose UI](https://github.com/Ivan08/rose-ui) 0.1.0: CSS и иконки | `themes/rose/vendor/rose-ui/` (без изменений, коммит в `UPSTREAM`), `public/themes/rose.css`, `themes/rose/templates/icons/` | MIT, © 2026 Ivan08 and Rose UI contributors (`themes/rose/vendor/rose-ui/LICENSE`) |
| Tailwind CSS 4.3.5 | `public/themes/*.css` | MIT, © Tailwind Labs, Inc. |
| Шрифты Manrope, Lora, Onest (Fontsource) | `public/themes/fonts/` | SIL Open Font License 1.1 (`public/themes/fonts/LICENSE-*.txt`) |
| Токены TailAdmin v2 | `themes/tailadmin/tokens.css` | MIT |
| Иконки Heroicons | `templates/icons/` (темы `tailadmin` и `tailwind`) | MIT, © Tailwind Labs, Inc. |

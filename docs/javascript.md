# JavaScript

Бандл приходит с одним небольшим скриптом `page-render.js`. Он отвечает за поведение компонентов бандла и не требует ничего, кроме браузера.

- Чистый JavaScript (ES2020), без зависимостей, без Alpine и jQuery.
- Работает через атрибуты `data-pr-*` и делегирование событий на `document`. Содержимое, которое появилось позже
  (Turbo Drive, Turbo-фреймы, `fetch`), работает без повторной привязки обработчиков.
- Совместим с CSP: нет inline-обработчиков, `eval` и разбора HTML-строк. Инлайн-стили задаются только через CSSOM (`style.setProperty`).
- Повторное подключение безопасно: второй экземпляр скрипта увидит, что обработчики уже навешены, и ничего не сделает.

## Что делает скрипт

| Компонент | Что происходит |
|---|---|
| Вкладки | Переключение мышью и клавиатурой (ARIA tabs pattern), состояние хранится в `#hash`, вкладка с ошибкой открывается сама |
| Меню «⋯» (dropdown) | Открытие и закрытие, позиционирование в окне, закрытие по `Escape` и клику вне меню |
| Подтверждения | `confirm(...)` перед удалением и другими опасными действиями |
| Коллекции форм | Кнопки «Добавить» и «Удалить» для `CollectionType` |
| «Выбрать все» / «Снять все» | Группы чекбоксов в формах |
| Ссылка строки таблицы | Клик по строке открывает страницу |
| Закрываемые сообщения | Кнопка закрытия у flash-сообщений и алертов |

Скрипт подключается автоматически: страница бандла добавляет `bundles/pagerender/page-render.js` с атрибутом `defer` последним среди своих скриптов.
Опция `page_render.script` (по умолчанию `true`) включает и выключает это подключение, см. [Конфигурация](configuration.md#script).
Файл появляется в `public/bundles/pagerender/` после `assets:install`.

## Контракт разметки { #markup-contract }

Поведение навешивается на атрибуты `data-pr-*`. Шаблоны бандла их уже выводят. Контракт одинаковый для всех тем:
темы меняют только классы, а `data-pr-*`, ARIA-атрибуты, связи `id` и `for`, вложенность элементов остаются прежними.

Атрибуты можно использовать в своих шаблонах: например, свои вкладки, меню или подтверждение.
Если вы [переопределяете шаблон бандла](customization.md), сохраните разметку из этого раздела.

### Вкладки

```html
<div data-pr-tabs id="user-tabs" data-pr-tabs-hash>
  <div role="tablist" aria-label="Разделы" aria-orientation="horizontal">
    <button type="button" role="tab" id="user-tabs-tab-main" aria-controls="user-tabs-panel-main"
            aria-selected="true" tabindex="0" data-pr-tab="main">Основное</button>
    <button type="button" role="tab" id="user-tabs-tab-orders" aria-controls="user-tabs-panel-orders"
            aria-selected="false" tabindex="-1" data-pr-tab="orders">Заказы</button>
  </div>
  <div role="tabpanel" id="user-tabs-panel-main" aria-labelledby="user-tabs-tab-main"
       data-pr-tab-panel="main" tabindex="0">…</div>
  <div role="tabpanel" id="user-tabs-panel-orders" aria-labelledby="user-tabs-tab-orders"
       data-pr-tab-panel="orders" tabindex="0" hidden>…</div>
</div>
```

| Атрибут | Где | Смысл |
|---|---|---|
| `data-pr-tabs` | контейнер | группа вкладок |
| `data-pr-tabs-hash` | контейнер | синхронизировать активную вкладку с `location.hash` |
| `data-pr-tab="{id}"` | кнопка вкладки | идентификатор вкладки |
| `data-pr-tab-panel="{id}"` | панель | панель вкладки с тем же идентификатором |
| `data-pr-tab-error` | кнопка вкладки | в панели есть ошибки: скрипт не перебивает выбор сервера |

Как это работает:

- Начальную вкладку выбирает сервер: первая с ошибками, иначе заданная, иначе первая.
- Клик, `←`/`→` (`↑`/`↓` у вертикальных вкладок) и `Home`/`End` переключают вкладку: у выбранной `aria-selected="true"`, меняются `tabindex` и `hidden` у панелей.
- Со `data-pr-tabs-hash` выбор попадает в адрес как `#tab={id}`. Для вложенных групп путь составной: `#tab=внешняя/внутренняя`.
  Несколько независимых групп (не вложенных друг в друга) пишут по записи через запятую: `#tab=orders,seo/meta`.
  Выбор вкладки заменяет только запись своей группы, порядок записей совпадает с порядком групп в документе.
  Id вкладок в разных группах с хэшем должны различаться: запись находит группу по id.
  Ссылки внутри панелей (пагинация, сортировка) сохраняют хэш целиком, поэтому после перехода открыты те же вкладки.
- Если поле формы с невалидным значением лежит в скрытой панели, панель открывается (браузер не может сфокусировать скрытое поле).
- Вкладка-ссылка (`<a role="tab" href="…">`, `LinkTab`) остаётся обычной ссылкой, скрипт её не перехватывает.
- Разметка Rose UI (`[data-rose-tabs]`) и вкладки других библиотек скрипт не трогает.

### Меню (dropdown)

```html
<div data-pr-dropdown>
  <button type="button" id="menu-1-toggle" data-pr-dropdown-toggle
          aria-haspopup="menu" aria-expanded="false" aria-controls="menu-1">Действия</button>
  <div id="menu-1" role="menu" aria-labelledby="menu-1-toggle" data-pr-dropdown-menu hidden>
    <a href="/edit" role="menuitem">Изменить</a>
  </div>
</div>
```

- Клик по кнопке переключает меню. Клик вне меню и `Escape` закрывают его, фокус возвращается на кнопку. `↓` на кнопке открывает меню и фокусирует первый пункт.
  Одновременно открыто только одно меню.
- Состояние для CSS: на `[data-pr-dropdown]` ставится `data-state="open"` или `data-state="closed"`. В серверной разметке он не нужен.
  Атрибут `hidden` на закрытом меню нужен во всех темах.
- Меню позиционируется в окне (`position: fixed`), поэтому `overflow` у таблиц и карточек его не обрезает. Если снизу не хватает места, оно открывается вверх.
  Меню закрывается при изменении размера окна и при прокрутке, которая сдвинула кнопку.
- Не оборачивайте меню в предков с `transform: scale`, `scale` или `zoom`: положение меню в таком случае посчитается неверно.

### Подтверждение

```html
<form method="post" action="/users/1/delete" data-pr-confirm="Удалить пользователя?">…</form>
<a href="/users/1/archive" data-pr-confirm="Архивировать?">Архив</a>
```

`form[data-pr-confirm]` проверяется на `submit`, `a[data-pr-confirm]` на `click`. Скрипт показывает `confirm(текст)`, и при отказе действие отменяется.
Отправка через `<button form="id">` тоже вызывает `submit` у формы. Для ссылки добавляйте `data-turbo-prefetch="false"`:
Turbo 8 предзагружает ссылки при наведении, и запрос ушёл бы до подтверждения. Скрипт сам отменяет предзагрузку таких ссылок,
а атрибут нужен на случай страниц без скрипта. Подтверждение — удобство, а не защита: опасные операции делайте через POST с CSRF-токеном.

### Коллекции форм

```html
<div data-pr-collection data-prototype-name="__name__" data-index="2">
  <div data-pr-collection-items>
    <p data-pr-collection-empty hidden>Нет элементов</p>
    <div data-pr-collection-item>… <button type="button" data-pr-collection-remove>Удалить</button></div>
  </div>
  <template data-pr-collection-prototype>{разметка нового элемента}</template>
  <button type="button" data-pr-collection-add>Добавить</button>
</div>
```

- «Добавить» клонирует `<template data-pr-collection-prototype>`, подставляет номер вместо `__name__` (и метку прототипа Symfony),
  увеличивает `data-index`, добавляет элемент в `[data-pr-collection-items]` и переводит фокус на его первое поле.
- «Удалить» убирает ближайший `[data-pr-collection-item]`, а фокус переходит на кнопку «Добавить».
- HTML никогда не берётся из атрибутов. `data-prototype` не поддерживается: разметка из атрибута игнорируется.
  Прототип должен быть `<template>`, прямым потомком `[data-pr-collection]`.
- Исполняемые `<script>` прототипа удаляются.
- Вложенные коллекции работают, если у них разные `prototype_name`.
- `[data-pr-collection-empty]` показывается, когда в коллекции нет элементов.

### «Выбрать все»

```html
<div data-pr-check-group>
  <button type="button" data-pr-check-all>Выбрать все</button>
  <button type="button" data-pr-check-none>Снять все</button>
  <label><input type="checkbox" name="roles[]" value="a"> A</label>
  <label><input type="checkbox" name="roles[]" value="b"> B</label>
</div>
```

Кнопки переключают все чекбоксы группы и отправляют на них события `input` и `change`. Форма Symfony делает это сама для выбора из пяти и более вариантов.

### Ссылка строки

```html
<tr data-pr-href="/users/1">
  <td><a href="/users/1">Анна</a></td>
  …
</tr>
```

Клик по строке открывает адрес (с `Ctrl`, `Cmd`, `Shift` или средней кнопкой мыши: в новой вкладке). Клик по ссылкам, кнопкам, полям,
меню и другим интерактивным элементам внутри строки работает как обычно, а выделение текста строку не открывает.
Принимаются только адреса `http` и `https`. В строке всё равно нужна настоящая ссылка: для клавиатуры и экранных дикторов.
Исключить элемент из клика по строке можно атрибутом `data-pr-no-row-link`.

### Закрытие

```html
<div data-pr-dismissible role="status">
  Сохранено.
  <button type="button" data-pr-dismiss aria-label="Закрыть">×</button>
</div>
```

`[data-pr-dismiss]` удаляет ближайший `[data-pr-dismissible]`. Так работают flash-сообщения и `AlertBlock::dismissible()`.

## События { #events }

Скрипт отправляет три события. Они всплывают (`bubbles`), отменить их нельзя. Подписывайтесь на `document`:

| Событие | Цель | `event.detail` |
|---|---|---|
| `pr:tab-change` | `[data-pr-tabs]` | `{tab, panel, id}`: кнопка вкладки, её панель (или `null`) и идентификатор вкладки |
| `pr:collection-add` | новый `[data-pr-collection-item]` | `{collection, index}`: элемент коллекции и индекс нового элемента |
| `pr:collection-remove` | `[data-pr-collection]` | `{collection}`: элемент коллекции |

```js
// public/js/app.js
document.addEventListener('pr:tab-change', (event) => {
    const { id, panel } = event.detail;
    if (id === 'stats') {
        initCharts(panel);              // ленивая инициализация тяжёлой вкладки
    }
});

document.addEventListener('pr:collection-add', (event) => {
    const item = event.target;           // новый элемент коллекции
    initWidgets(item);                   // инициализируйте свои виджеты в нём
});

document.addEventListener('pr:collection-remove', (event) => {
    recalculateTotals(event.detail.collection);
});
```

`pr:tab-change` приходит только когда вкладка действительно сменилась. `pr:collection-add` отправляется после добавления элемента в DOM
и до перевода фокуса на его первое поле.

## `window.PageRender`

Скрипт публикует замороженный объект `window.PageRender`. Он появляется до первой инициализации, поэтому доступен, даже если инициализация упала на разметке приложения.

| Член | Что делает |
|---|---|
| `PageRender.loaded` | `true` после загрузки скрипта |
| `PageRender.init(root?)` | заново синхронизирует вкладки с `location.hash` в поддереве `root` (по умолчанию во всём документе) |
| `PageRender.activateTab(tab)` | делает вкладку активной и обновляет `#hash`. `tab` — элемент кнопки вкладки (`[role="tab"][data-pr-tab]`) |

```js
// открыть вкладку «Заказы» из своего кода
const tab = document.getElementById('user-tabs-tab-orders');
window.PageRender?.activateTab(tab);

// после ручной вставки в DOM блока с вкладками, который должен открыться по #tab=… из адреса
window.PageRender?.init(container);
```

Идентификатор кнопки вкладки состоит из идентификатора группы и вкладки: `{tabsId}-tab-{tabId}`. У `TabsBlock` `tabsId` равен `id()` блока.
У `TabbedFormBlock` группа получает идентификатор `{blockId}-tabs`, поэтому кнопка называется `{blockId}-tabs-tab-{tabId}`.
Задавайте `id()` блока явно, когда на него нужно ссылаться.

`init()` нужен только для вкладок: обработчики остальных компонентов делегированы на `document` и работают для любого содержимого, которое уже есть в DOM.

## Turbo { #turbo }

Скрипт совместим с Hotwire Turbo, но не требует его.

- Инициализация (синхронизация вкладок с `#hash`) запускается на `DOMContentLoaded`, `turbo:load`, `turbo:render`, `turbo:frame-load` и `hashchange`. Повторный запуск безопасен.
- Страницы, подгруженные Turbo Drive, и содержимое фреймов работают без повторной привязки: обработчики стоят на `document`.
- Перед сохранением снимка страницы в кэш (`turbo:before-cache`) открытое меню закрывается, чтобы снимок не показал его открытым.
- Для ссылок с `data-pr-confirm` скрипт отменяет `turbo:before-prefetch`.
- При навигации по ссылке строки скрипт кликает по настоящей ссылке строки, поэтому `data-turbo-*` атрибуты ссылки учитываются.
  Если подходящей ссылки нет, используется `Turbo.visit()`, а без Turbo обычный переход.

Подробнее о фреймах страницы и ленивых вкладках: [Вкладки и Turbo](tabs-and-turbo.md).

## Отключение скрипта { #disable-script }

Если вы подключаете поведение сами, выключите автоматическое подключение:

```yaml
# config/packages/page_render.yaml
page_render:
    script: false
```

С `script: false` бандл не добавляет `page-render.js` на страницы. Что перестаёт работать:

- вкладки не переключаются: неактивные панели остаются скрытыми, а кнопки вкладок без обработчика;
- меню «⋯» не открываются;
- подтверждения не показываются. **Кнопка «Удалить» отправит форму без вопроса**;
- коллекции форм не добавляют и не удаляют элементы;
- ссылка строки не срабатывает по клику на строку (настоящая ссылка в строке остаётся);
- сообщения не закрываются.

!!! warning "Не отключайте скрипт без замены"
    Скрипт — единственный слой поведения компонентов бандла. Если вы его отключили, подключите свою реализацию контракта разметки
    или подключите тот же файл из вашей сборки: `public/bundles/pagerender/page-render.js` (путь есть в `page_render_config.script_path`).

Типичные причины отключить автоматическое подключение:

- вы собираете все скрипты в один файл своим сборщиком (возьмите `page-render.js` в сборку);
- вы хотите сами управлять местом и способом подключения в layout;
- вы заменяете скрипт своей реализацией того же контракта разметки.

Пример подключения в своём layout:

```twig
{# templates/admin/base.html.twig #}
{% block javascripts %}
    <script src="{{ asset(page_render_config.script_path) }}" defer></script>
{% endblock %}
```

Если оставить `script: true` и подключить тот же файл ещё раз, ничего не сломается: повторный экземпляр увидит `window.PageRender.loaded` и выйдет.

## Совместимость с CSP

`page-render.js` и `theme-head.js` подключаются файлами, а не inline-кодом, поэтому страницы работают с `script-src 'self'` без `'unsafe-inline'`.
Скрипт не использует `eval`, `innerHTML` и разбор HTML-строк, а положение меню задаёт через CSSOM. Подробнее: [Темы](themes.md#csp) и [Безопасность](security.md).

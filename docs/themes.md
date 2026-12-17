# Темы

Бандл приходит с готовым оформлением: шаблоны, собранный CSS, шрифты и иконки. Ставить Node и собирать CSS в приложении не нужно.

## Выбор темы

Тема выбирается в конфиге:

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

| Тема | Что это |
|---|---|
| `rose` (по умолчанию) | [Rose UI](https://github.com/Ivan08/rose-ui): компоненты на Tailwind CSS v4, стили «Лепесток» (`petal`) и «Рельс» (`rail`), шрифты Manrope, Lora и Onest |
| `tailadmin` | токены TailAdmin v2 на Tailwind v4 |
| `tailwind` | штатная палитра Tailwind v4 без своих токенов: indigo, gray, emerald, amber, red, sky |

Во всех темах есть светлая и тёмная схема, ARIA-разметка и клавиатурная навигация. Структура страниц и контракт `data-pr-*` у тем одинаковые,
различаются только классы и цвета. Поэтому тему можно сменить, не трогая контроллеры.

=== "Rose UI"

    ![Тема Rose UI](assets/screenshots/rose-list.png)

=== "TailAdmin"

    ![Тема TailAdmin](assets/screenshots/tailadmin-list.png)

=== "Tailwind"

    ![Тема Tailwind](assets/screenshots/tailwind-list.png)

### Что лежит в `public/bundles/pagerender/`

После `assets:install` готовые файлы лежат в `public/bundles/pagerender/`:

- `themes/<тема>.css` — CSS темы;
- `themes/rose-fonts.css` и `themes/fonts/` — шрифты Rose UI;
- `theme-head.js` — ставит `<html data-theme>` до первой отрисовки;
- `page-render.js` — поведение компонентов.

Layout бандла подключает их сам. В свой layout добавьте `include('@PageRender/components/theme_head.html.twig')`
и атрибуты `<html>` (см. [Layout](getting-started.md#layout)): без атрибутов стиль `rail` и фиксированная `color_scheme` не действуют.

## Rose UI: стили «Лепесток» и «Рельс» { #rose-styles }

Стиль Rose UI задаётся атрибутом `<html data-style="petal|rail">`, который ставит бандл по опции `theme.style`.

- «Лепесток» (`petal`, по умолчанию) — парящие карточки и заголовки с засечками (шрифты Manrope и Lora).
- «Рельс» (`rail`) — компактнее, со строгими рамками (шрифт Onest).

```yaml
page_render:
    theme:
        name: rose
        style: rail
```

=== "petal"

    ![Rose UI, стиль petal](assets/screenshots/rose-list.png)

=== "rail"

    ![Rose UI, стиль rail](assets/screenshots/rose-rail-list.png)

Бандл не подключает JS Rose UI, но `theme-head.js` читает ключи `localStorage`, в которые пишут переключатели Rose UI:
`rose:theme`, `rose:style` и `rose:sidebar` (состояние сайдбара). Если приложение подключило Rose JS для своего каркаса,
выбор пользователя применится до первой отрисовки. Скрипт `theme-head.js` работает только при `color_scheme: auto`.

!!! note "Атрибуты `<html>` нужны своему layout"
    Бандл ставит `data-style` на `<html>` через `page_render_config.theme.html_attributes`.
    В layout по умолчанию это уже сделано. В своём layout добавьте
    `<html{{ page_render_attrs({lang: 'ru'}|merge(page_render_config.theme.html_attributes)) }}>`.

## Тёмная схема { #dark-mode }

Тёмная схема во всех темах включается атрибутом `<html data-theme="dark">`. Опция `theme.color_scheme` управляет тем, кто его ставит.

| `color_scheme` | Что происходит |
|---|---|
| `auto` (по умолчанию) | Скрипт `theme-head.js` берёт выбор пользователя из `localStorage['rose:theme']` (`light` или `dark`), а без него системную настройку `prefers-color-scheme`. Ключ тот же, что у переключателя темы Rose UI |
| `light` или `dark` | Схема зафиксирована атрибутом `data-theme` на `<html>` с сервера. Скрипт `theme-head.js` не подключается |

![Rose UI в тёмной схеме](assets/screenshots/rose-list-dark.png)

`theme-head.js` подключается синхронно (без `defer`) в начале `<head>`: он должен выставить `data-theme` до того, как браузер нарисует страницу.
Без него при тёмной системной схеме страница мигнула бы светлой. Скрипт лежит файлом, поэтому работает под CSP без `'unsafe-inline'`.

### Свой переключатель

При `color_scheme: auto` свой переключатель должен писать выбор в `localStorage['rose:theme']`, и тогда `theme-head.js` применит его при следующей загрузке:

```js
// public/js/theme-toggle.js
document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    localStorage.setItem('rose:theme', next);
});
```

Во всех темах вариант `dark:` в Tailwind настроен на тот же атрибут:
`@custom-variant dark (&:where([data-theme='dark'], [data-theme='dark'] *))`. Поэтому ваши собственные классы `dark:...` тоже подчиняются `data-theme`, а не системной настройке.
Темы также задают CSS-свойство `color-scheme` для светлой и тёмной схемы, и нативные элементы (полосы прокрутки, чекбоксы, выбор даты) следуют схеме страницы.

## Свой фирменный цвет Rose UI { #rebrand }

Фирменный цвет Rose UI задаётся двумя числами в OKLCH: оттенок `--rose-brand-h` и насыщенность `--rose-brand-c`.
По умолчанию это `12` и `0.13` (приглушённая красная роза). Из них считается вся палитра `brand-50 … brand-950`.

Объявите свои значения в CSS приложения **после** CSS темы и **вне** `@layer`:

```css
/* public/styles/app.css */
:root { --rose-brand-h: 250; --rose-brand-c: 0.12; }   /* оттенок и насыщенность в OKLCH */
```

```twig
{# layout: сначала CSS темы (theme_head), затем CSS приложения #}
{{ include('@PageRender/components/theme_head.html.twig') }}
<link rel="stylesheet" href="{{ asset('styles/app.css') }}">
```

Значения самой темы объявлены внутри `@layer base`, а правила вне слоя всегда сильнее правил в слое.
Поэтому ваше значение победит, если не заворачивать его в `@layer`.

Остальные цвета Rose UI настраиваются так же, парами оттенок и насыщенность:

| Пара переменных | По умолчанию | Роль |
|---|---|---|
| `--rose-brand-h`, `--rose-brand-c` | `12`, `0.13` | бренд |
| `--rose-gray-h`, `--rose-gray-c` | `70`, `0.006` | серые |
| `--rose-success-h`, `--rose-success-c` | `152`, `0.16` | успех |
| `--rose-warning-h`, `--rose-warning-c` | `72`, `0.17` | предупреждение |
| `--rose-danger-h`, `--rose-danger-c` | `33`, `0.2` | опасность |
| `--rose-info-h`, `--rose-info-c` | `235`, `0.14` | информация |

!!! note "Другие темы"
    В теме `tailadmin` цвета бренда — токены `--color-brand-*` из `themes/tailadmin/tokens.css`. С собственной сборкой Tailwind их можно переопределить в `@theme`.
    Тема `tailwind` использует штатную палитру Tailwind (indigo как бренд).

## Готовый CSS и своя сборка Tailwind { #own-tailwind }

По умолчанию бандл подключает готовый файл `bundles/pagerender/themes/<тема>.css`. Он собран из классов шаблонов бандла.
Для большинства админок этого достаточно.

Но готовый CSS не содержит классов, которых нет в шаблонах бандла: утилит Tailwind или классов Rose UI в ваших собственных шаблонах.
Если они нужны, соберите Tailwind сами. Нужен Tailwind CSS 4.1 или новее.

1. Выключите готовый CSS:

    ```yaml
    page_render:
        theme:
            name: rose
            stylesheet: false
    ```

2. Импортируйте исходник темы после Tailwind:

    ```css
    /* assets/styles/app.css */
    @import "tailwindcss";
    @import "../../vendor/ivan08/page-render-bundle/themes/rose/theme.css";  /* или tailadmin/theme.css, tailwind/theme.css */
    ```

3. Соберите CSS любым способом, например Tailwind CLI:

    ```bash
    npx @tailwindcss/cli -i assets/styles/app.css -o public/styles/app.css --minify
    ```

4. Подключите результат в своём layout (в блоке `stylesheets`).

`theme.css` подключает токены и компоненты темы и сканирует шаблоны бандла (`@source`). Шаблоны приложения,
в том числе переопределённые в `templates/bundles/PageRenderBundle/`, Tailwind сканирует как исходники приложения.
Поэтому новые классы из ваших переопределений попадают в CSS только при своей сборке: готовый CSS темы собран из классов шаблонов бандла.

!!! warning "Не подключайте оба CSS сразу"
    Не подключайте готовый CSS темы вместе с собственной сборкой Tailwind: обе сборки содержат preflight и обе объявляют одни и те же переменные `--color-*`.
    С `stylesheet: false` готовый файл не подключается, а `theme_head.html.twig` выводит только шрифты и `theme-head.js`.

С `stylesheet: false` остальные настройки работают как раньше: `color_scheme`, `style` и `fonts` управляют `<html>`, `theme-head.js` и шрифтами.

## Шрифты

Шрифты есть только у темы `rose`. Бандл несёт Manrope, Lora и Onest (variable, `woff2`, латиница и кириллица, лицензия SIL OFL 1.1).
Они подключаются файлом `themes/rose-fonts.css`, который лежит рядом с CSS темы, и грузятся по `unicode-range`: браузер скачивает только нужные начертания.

- `fonts: true` (по умолчанию) — свои шрифты Rose UI: Manrope и Lora в стиле `petal`, Onest в стиле `rail`.
- `fonts: false` — системные шрифты (`ui-sans-serif`, `system-ui` и т.д.). Файл со шрифтами не подключается.

Свой шрифт задаётся переменными Rose UI, которые объявляют в CSS приложения вне `@layer` (как и цвет бренда):

```css
:root {
    --rose-font-body: 'Inter Variable', ui-sans-serif, system-ui, sans-serif;
    --rose-font-display: var(--rose-font-body);   /* шрифт заголовков */
}
```

Саму загрузку шрифта (`@font-face`) вы подключаете сами, а `fonts: false` отключает шрифты бандла.

## Content Security Policy { #csp }

Страницы бандла работают без `'unsafe-inline'`:

- в HTML нет inline-скриптов, обработчиков `on*` и атрибутов `style`;
- `page-render.js` и `theme-head.js` подключаются файлами.

Нужны такие источники:

```text
Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self' data:
```

- `script-src 'self'`, `style-src 'self'`, `font-src 'self'` нужны всем темам.
- Тема `rose` дополнительно требует `img-src 'self' data:`: стрелки select, галочки, разделители крошек и иконка пустой таблицы нарисованы
  встроенными SVG (`data:image/svg+xml`), как в Bootstrap. Без `data:` эти элементы пропадают.
- Темам `tailadmin` и `tailwind` `data:` не нужен, им достаточно `img-src 'self'`.

Страницы вашего приложения (меню, шапка и свои шаблоны) должны соблюдать ту же политику сами. Подробнее: [Безопасность](security.md).

## Что дальше

- [Свои шаблоны и оформление](customization.md): переопределить отдельные макросы, шаблоны и иконки или написать свою тему.
- [Конфигурация](configuration.md): все опции `theme`.

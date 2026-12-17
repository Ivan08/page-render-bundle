# Безопасность

Эта страница собирает в одном месте то, что бандл делает для защиты, и то, что остаётся на вас.

Коротко:

- Весь текст экранируется. HTML попадает на страницу, только если вы сами передали `Twig\Markup`.
- Все ссылки проходят проверку схемы: `javascript:` и `data:` не выводятся.
- POST-действия получают CSRF-токен, но **проверять его должен ваш контроллер**.
- `grantedIf()` только скрывает кнопки. Права проверяйте и в контроллере.
- CSP: бандл не использует inline-скрипты и inline-стили.

## Экранирование { #escaping }

Бандл экранирует данные в одном месте: между значением и HTML.

```text
значение  ->  путь  ->  форматтеры  ->  ValueRenderer  ->  Twig\Markup (безопасный HTML)
```

1. Значение читается из строки (`ValueAccessor`).
2. Форматтеры превращают его в текст или в `Twig\Markup`.
3. `ValueRenderer` экранирует **текст**, а `Markup` оставляет как есть. Только он создаёт HTML ячеек, карточек и списков.

Что из этого следует:

- Подписи колонок, заголовки, сообщения `AlertBlock`, flash-сообщения и подписи действий принимают только строки и
  `TranslatableInterface`, и они всегда экранируются. Передать туда HTML нельзя: `Markup` не подходит по типу.
- Значения в таблицах и карточках экранируются независимо от формата: `<script>` в имени пользователя превращается в текст.
- Переменные из `Page::with()` и всё, что вы выводите в своих шаблонах, экранирует автоэкранирование Twig.
- Шаблоны бандла не используют `|raw` и не отключают автоэкранирование.
- `Format::json()` кодирует JSON безопасно для HTML. `Html::json()` безопасна и внутри атрибутов, и внутри `<script>`.

### Доверенный HTML: Markup { #markup }

`Twig\Markup` значит «этот HTML безопасен, не экранировать». Встроенные форматтеры (`badge()`, `route()`, `truncate()`, `list()`…)
сами собирают разметку и экранируют каждую вставленную строку. Опасно, когда вы создаёте `Markup` сами:

```php
use PageRender\Value\Html;

// Плохо: данные пользователя попали в разметку без экранирования
Format::callback(fn (string $name) => Html::markup('<b>'.$name.'</b>'));

// Хорошо: данные экранируются
Format::callback(fn (string $name) => Html::markup('<b>'.Html::escape($name).'</b>'));

// Ещё лучше: HTML собирает шаблон Twig, он экранирует сам
Format::template('admin/user/_name_cell.html.twig');
```

Правила:

- `Markup` строится только из констант и из того, что прошло через `Html::escape()`, `Html::text()`, `Html::tag()` или шаблон Twig.
- `Html::tag($name, $attributes, $content)` экранирует атрибуты и текст содержимого и проверяет имена атрибутов.
- Не оборачивайте ввод пользователя в `Html::markup()`, `new Markup()` или `|raw`.
- `Html::attributes()` (и `page_render_attrs()`, `Action::attr()`, `Field::attr()`, `Field::rowAttr()`, `Row::attr()`):
  - проверяет имена атрибутов (буквы, цифры, `_`, `-`, `:`, `.`, `@`);
  - запрещает обработчики `on*` и `srcdoc` (`InvalidArgumentException`);
  - пропускает URL-атрибуты (`href`, `src`, `action`, `formaction`, `poster`, `cite`, `ping`, `xlink:href`, `data-pr-href`)
    через `Html::safeUrl()` и убирает атрибут с небезопасным адресом;
  - экранирует значения.

  `style` не проверяется: стили из данных пользователя не подставляйте.

## URL { #urls }

Допустимые схемы: относительные URL, `http`, `https`, `mailto`, `tel`. `javascript:`, `data:`, `vbscript:` и обфусцированные варианты
(`java\nscript:`, пробелы и управляющие символы внутри схемы, `\\host`, `/\host`) отклоняются функцией `Html::safeUrl()`.

Что происходит с небезопасным URL:

| Где | Результат |
|---|---|
| `Action` со статическим URL | `InvalidArgumentException` |
| `Action` с URL из замыкания | действие скрывается |
| POST-действие на `mailto:` или `tel:` | статический URL: `InvalidArgumentException`, из замыкания: скрывается |
| `Format::route()`, `url()`, `linkValue()`, `email()`, `tel()` | вместо ссылки обычный текст |
| `Format::url('javascript:…')` статический шаблон | `InvalidArgumentException` при создании |
| `Format::image()` | вместо картинки значение как есть (текст). Допустимы только относительные и `http(s)` |
| Хлебные крошки | вместо ссылки текст: подписи и URL часто приходят из данных |
| `LinkTab::create()` со строкой, `reset('…')` формы | `InvalidArgumentException` |
| `TabPanel::lazy($url)` | допустимы только относительные и `http(s)`, иначе `InvalidArgumentException` |
| `Page::script()`, `Page::stylesheet()`, ресурсы блоков и виджетов | допустимы только относительные пути и `http(s)`, иначе `InvalidArgumentException` |

Правило: **статические** адреса из вашего кода считаются ошибкой программиста и вызывают исключение, а адреса **из данных**
не ломают страницу, а молча скрываются или превращаются в текст.

### Ссылки в другое окно { #links-rel }

`target="_blank"` и именованные окна с внешним адресом получают `rel="noopener noreferrer"`. Для POST-форм добавляется только
`noopener`. Подробнее в [Действиях](actions.md#target).

### Открытые перенаправления { #open-redirect }

Бандл не принимает адрес возврата из запроса. Если вы делаете «Отмена» или «Назад» на адрес из `?return=…`, проверьте его сами:
разрешайте только свои пути (`str_starts_with($url, '/') && !str_starts_with($url, '//')`) или собирайте адрес роутером
(`Action::cancel('app_user_index')`).

## CSRF { #csrf }

Каждое POST-действие (`Action::delete()`, `Action::post()`) выводится маленькой формой с полем `_token`.

- Токен создаёт `CsrfTokenProvider` (нужны `symfony/security-csrf` и `framework.csrf_protection`).
- Id токена по умолчанию `page_render_action` (опция `page_render.csrf_token_id`), поле `_token`.
- Токен не прикладывается к запросам на другой origin (абсолютный или protocol-relative адрес): общий токен не утекает на чужой хост.
- **Бандл не проверяет токен за вас.** Проверка живёт в контроллере: `#[IsCsrfTokenValid('page_render_action')]` или `CsrfTokenProvider::isTokenValid()`.

```php
#[Route('/admin/users/{id}/delete', name: 'app_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
#[IsCsrfTokenValid('page_render_action')]
public function delete(User $user, EntityManagerInterface $em): RedirectResponse
{
    // ...
}
```

!!! warning "Атрибут без SecurityBundle не работает"
    `#[IsCsrfTokenValid]` обрабатывает слушатель из `symfony/security-bundle`. Без бандла атрибут **молча игнорируется**
    и проверки не будет. В проекте без SecurityBundle вызывайте `CsrfTokenProvider::isTokenValid()` сами.

Подробно (свой id токена на строку, отключение токена, примеры): [Действия: POST и CSRF](actions.md#post-and-csrf).

Формы Symfony (`FormBlock`) защищены обычной CSRF-защитой Symfony Form (поле `_token` формы, если она включена для типа формы).
Фильтры (GET-формы) токена не используют: они ничего не меняют.

### Когда токен можно отключить { #csrf-off }

- `csrfTokenId(false)` отключает токен у действия: делайте это только для безопасных операций, у которых нет побочных эффектов.
- GET-запрос не должен менять данные: его вызовет предзагрузка Turbo, закладка или чужая страница. Меняющие действия делайте POST.

## Права доступа { #access-control }

У бандла есть три места, где можно указать условие по правам:

- `Action::grantedIf($attribute, $subject)`;
- `TabPanel::grantedIf($attribute, $subject)`;
- `Column::grantedIf($attribute)` и `TableBlock::grantedIf($attribute)` для последней колонки таблицы (без предмета);
- `DetailsBlock::grantedIf($attribute, $subject)` для последнего поля карточки.

Всё это использует `isGranted()` из `symfony/security-bundle`. Без бандла вы получите `LogicException`.

!!! danger "grantedIf() это не защита"
    `grantedIf()` только скрывает кнопки, вкладки и колонки. Маршрут остаётся доступным: пользователь может открыть
    адрес руками или отправить POST. Права **всегда** проверяйте в контроллере (`#[IsGranted]` или `$this->denyAccessUnlessGranted()`)
    и в `security.yaml` (`access_control`).

```php
#[Route('/admin/users/{id}/delete', name: 'app_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
#[IsGranted('USER_DELETE', subject: 'user')]
#[IsCsrfTokenValid('page_render_action')]
public function delete(User $user, EntityManagerInterface $em): RedirectResponse
```

То же для `visibleIf()`: это логика интерфейса, а не защита. Скрытая кнопка не защищает контроллер.

Для ленивых вкладок защищайте и целевую страницу: она открывается напрямую по адресу.

## Подтверждение действия { #confirm }

`Action::confirm()` показывает `window.confirm()` через `page-render.js`. Это защита от случайного клика, а не от злоумышленника:
JavaScript можно отключить, а запрос отправить вручную. Опасные операции делайте POST-запросом с CSRF-токеном и проверкой прав.

## Ввод пользователя в таблицах { #input }

- **Сортировка.** `Sort::fromRequest($request, $allowed)` пропускает только поля из списка `$allowed`. Выражения в запрос подставляются из
  списка, а не из запроса, поэтому подмена поля сортировки в URL не приводит к SQL-инъекции. Всегда задавайте список явно.
- **Пагинация.** `Pagination::fromRequest()` ограничивает страницу и размер страницы: отрицательные, нулевые и очень большие значения
  приводятся к допустимым.
- **Параметры запроса.** Массивы вместо строк (`?sort[]=x`, `?page[]=1`) игнорируются: берётся значение по умолчанию.
- **Фильтры.** Значения формы фильтра подставляйте в запрос параметрами (`setParameter()`), а не конкатенацией строк.
  Бандл формирует `WHERE` не за вас: это код вашего репозитория.

## Content Security Policy { #csp }

Бандл не использует inline-скрипты, inline-стили и обработчики `onclick=`:

- `page-render.js` и `theme-head.js` загружаются файлами. Стили для динамических элементов (позиция меню) выставляются через CSSOM
  (`element.style.setProperty()`), который работает под CSP без `unsafe-inline`.
- Темы поставляются готовыми CSS-файлами. Шрифты темы Rose UI лежат рядом и загружаются со своего домена.

Минимальная политика для бандла:

```text
Content-Security-Policy:
  default-src 'self';
  script-src 'self';
  style-src 'self';
  font-src 'self';
  img-src 'self' data:
```

Замечания:

- `img-src data:` нужен теме `rose`: в её CSS встроена SVG-картинка через `data:`. Для тем `tailadmin` и `tailwind` достаточно `img-src 'self'`.
- Если `Format::image()` выводит картинки с внешних хостов, добавьте эти хосты в `img-src`.
- Если вы отключили шрифты (`theme.fonts: false`), `font-src` не нужен.
- Turbo, Stimulus и другие библиотеки подключает приложение, их требования к CSP смотрите в их документации. Бандл собственных
  inline-вставок не делает, поэтому `nonce` для него не нужен.
- Если ваш layout добавляет inline-скрипты или стили, их политику вы настраиваете сами.

## Список для проверки { #checklist }

- В `Markup`/`|raw` нет данных пользователя без `Html::escape()`.
- В `attr()` и `page_render_attrs()` не попадают стили из ввода пользователя (`style`).
- Каждый меняющий запрос это POST с `#[IsCsrfTokenValid]` или `CsrfTokenProvider::isTokenValid()`.
- Каждый контроллер проверяет права сам (`#[IsGranted]`), а `grantedIf()` служит только для скрытия кнопок.
- `Sort::fromRequest()` получает явный список полей.
- Адреса возврата («Назад», «Отмена») строятся роутером или проверяются.
- CSP: `script-src 'self'`, `style-src 'self'`, `font-src 'self'` и `img-src` под вашу тему.
- Для `Format::image()` и внешних URL добавлены нужные хосты в CSP.

Связанные страницы: [Действия](actions.md), [Форматтеры](formatters.md), [Страницы и блоки](pages-and-blocks.md),
[Вкладки и Turbo](tabs-and-turbo.md), [Конфигурация](configuration.md).

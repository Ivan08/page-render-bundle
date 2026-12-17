# Действия

Действие это кнопка или ссылка: «Создать», «Изменить», «Удалить», «Экспорт». В бандле одна модель
`PageRender\Action\Action` на все места, где нужны кнопки:

| Где | Метод |
|---|---|
| шапка страницы | `Page::actions()` |
| карточка (секция) | `SectionBlock::actions()` |
| карточка просмотра | `DetailsBlock::actions()` |
| шапка таблицы | `TableBlock::actions()` |
| строки таблицы | `TableBlock::rowActions()`, `TableBlock::rowLink()` |
| панель кнопок | `ActionBarBlock::start()`, `ActionBarBlock::end()` |
| подвал формы | `secondary()`, `cancel()`, `reset()` |
| вкладка-ссылка формы | `LinkTab::create()` |

GET-действие рисуется ссылкой, POST-действие маленькой формой с CSRF-токеном.

## Создание действия { #factories }

Действие создаётся фабрикой. Цель это **либо роут** (с параметрами), **либо URL**. Ровно одно из двух,
иначе `InvalidArgumentException`.

```php
use PageRender\Action\Action;

Action::create('app_user_new');                                        // «Создать»
Action::show('app_user_show', ['id' => Row::path('id')]);              // «Просмотр»
Action::edit('app_user_edit', ['id' => $user->getId()]);               // «Изменить»
Action::delete('app_user_delete', ['id' => Row::path('id')]);          // «Удалить»: POST + CSRF + подтверждение
Action::back('app_user_index');                                        // «Назад»
Action::cancel('app_user_index');                                      // «Отмена»
Action::link('Экспорт', 'app_user_export');                            // своя подпись, GET
Action::link('Сайт', url: fn (Shop $shop) => $shop->getUrl());         // URL из данных строки
Action::post('Опубликовать', 'app_post_publish', ['id' => Row::path('id')]);
```

Сигнатуры у всех фабрик одинаковые: `(?string $route = null, array $params = [], string|\Closure|null $url = null)`.
У `link()` и `post()` первым аргументом идёт подпись.

| Фабрика | Подпись | Иконка | Вариант | Метод | Прочее |
|---|---|---|---|---|---|
| `Action::link($label, …)` | ваша | нет | `Secondary` | GET | |
| `Action::post($label, …)` | ваша | нет | `Primary` | POST | |
| `Action::create(…)` | «Создать» | `Plus` | `Primary` | GET | |
| `Action::show(…)` | «Просмотр» | `Eye` | `Secondary` | GET | |
| `Action::edit(…)` | «Изменить» | `Edit` | `Primary` | GET | |
| `Action::delete(…)` | «Удалить» | `Trash` | `Danger` | POST | подтверждение «Удалить запись? Это действие нельзя отменить.» |
| `Action::back(…)` | «Назад» | `ArrowLeft` | `Secondary` | GET | |
| `Action::cancel(…)` | «Отмена» | нет | `Secondary` | GET | |

Стандартные подписи переводятся (домен `PageRenderBundle`, языки `ru` и `en`) и меняются через переводы приложения.

### Цель: роут или URL { #target }

- **Роут:** `Action::link('Профиль', 'app_user_show', ['id' => 5])`. URL строит роутер как путь без хоста.
- **URL строкой:** `Action::link('Справка', url: '/help')` или `url: 'https://example.com/docs'`.
- **URL замыканием:** `url: fn (Shop $shop): ?string => $shop->getUrl()`. Замыкание получает строку и возвращает строку или `null`.
- Параметры (`$params`) допустимы только вместе с роутом.
- Параметры роута нормализуются: `BackedEnum` превращается в значение, `\Stringable` в строку.

`Row::path('id')` и замыкание `fn (Order $o) => $o->getId()` в параметрах читают значение из строки. Это работает там,
где есть строка (см. ниже).

### Где есть строка (Row::path) { #row-context }

| Место | Что такое «строка» |
|---|---|
| `TableBlock::rowActions()`, `TableBlock::rowLink()` | строка таблицы |
| `DetailsBlock::actions()` | предмет карточки (`subject`) |
| `Page::actions()`, `SectionBlock::actions()`, `ActionBarBlock`, `TableBlock::actions()`, подвал формы | **строки нет** |

Там, где строки нет, `Row::path()` даёт `LogicException`, а замыкания `visibleIf` и `url` получают `null`. Передавайте
конкретные значения: `['id' => $user->getId()]`.

## Методы Action { #methods }

Все методы fluent. Свойства (`label`, `route`, `routeParams`, `url`, `method`, `variant`, `icon`, `iconOnly`, `csrfTokenId`,
`confirm`, `title`, `visibleIf`, `grantedAttribute`, `attr`, `target`) доступны для чтения.

| Метод | Что делает |
|---|---|
| `to(?string $route, array $params, string|\Closure|null $url)` | Меняет цель |
| `label($label)` | Меняет подпись |
| `method(string $method)` | `GET` или `POST` (регистр не важен). Другое, например `DELETE`, даёт `InvalidArgumentException`: HTML-формы не умеют |
| `variant(Variant $variant)` | Цвет кнопки |
| `icon(Icon|string|null $icon)` | Иконка |
| `iconOnly(bool $iconOnly = true)` | Только значок, подпись скрыта визуально |
| `title($title)` | Подсказка (`title`). У `iconOnly`-действия без `title` это подпись |
| `confirm($message)` | Подтверждение перед выполнением. `null` снимает |
| `visibleIf(?\Closure $condition)` | Условие видимости, получает строку |
| `grantedIf(?string $attribute, mixed $subject = null)` | Показывать только при `isGranted()` |
| `csrfTokenId(string|\Closure|false|null $tokenId)` | Id CSRF-токена POST-действия |
| `attr(array $attr)` | Дополнительные HTML-атрибуты |
| `target(?string $target)` | `target` ссылки или формы |
| `isPost()` | Проверка метода |

### Variant { #variant }

`PageRender\Action\Variant` это цвет кнопки и бейджа:

| Значение | Назначение |
|---|---|
| `Variant::Primary` | главное действие |
| `Variant::Secondary` | обычное действие (по умолчанию) |
| `Variant::Success` | успех, подтверждение |
| `Variant::Danger` | опасное действие |
| `Variant::Warning` | предупреждение |
| `Variant::Info` | информационное |

```php
Action::show('app_user_show', ['id' => Row::path('id')])->variant(Variant::Info);
```

Так же используется в `Format::badge()`, `AlertBlock` и `submit()` формы.

### Icon { #icon }

`icon()` принимает встроенную иконку (enum `PageRender\Action\Icon`) или строку с именем своей иконки.

Встроенные: `Plus`, `Edit`, `Eye`, `Trash`, `ArrowLeft`, `ArrowRight`, `Search`, `Filter`, `Download`, `Upload`, `Copy`, `Check`,
`Close`, `ChevronDown`, `ChevronUp`, `ChevronLeft`, `ChevronRight`, `ChartBar`, `ExternalLink`, `Refresh`, `Settings`,
`Sort`, `SortAsc`, `SortDesc`, `Link`, `Calendar`, `Dots`, `Info`, `Warning`, `Lock`, `User`.

```php
Action::link('Экспорт', 'app_export')->icon(Icon::Download)->variant(Variant::Secondary);
Action::link('Уведомления', 'app_notifications')->icon('bell');      // иконка по имени (в теме rose доступны все иконки Rose UI)
Action::delete('app_user_delete', ['id' => Row::path('id')])->iconOnly();
```

- Имя иконки в строке: строчные буквы, цифры и дефисы (`bell`, `chart-bar`). Иначе `InvalidArgumentException`.
- Своя иконка: файл `templates/bundles/PageRenderBundle/icons/<имя>.svg.twig` в приложении. Тот же путь заменяет встроенную иконку.
  В теме `rose` по именам доступны все иконки Rose UI. Подробнее: [Свои шаблоны и оформление](customization.md).
- Если иконки нет, в режиме debug будет исключение со списком доступных иконок, а без debug действие покажет текстовую подпись вместо пустой кнопки.
- `iconOnly()` без иконки показывает подпись.

Как действие выглядит в разных местах:

| Место | Вид |
|---|---|
| Шапка страницы, секция, панель кнопок, подвал формы | кнопка с подписью и иконкой. `iconOnly()` оставляет только значок |
| `TableBlock::rowActions()` | действие **с иконкой** показывается только значком, без иконки подписью |
| Пункт `Dropdown` | строка меню с иконкой и подписью |

В режиме «только значок» подпись остаётся в `aria-label` или скрытом тексте, а `title()` или подпись становится подсказкой.

### Dropdown { #dropdown }

`PageRender\Action\Dropdown` это кнопка, открывающая меню действий.

```php
use PageRender\Action\Dropdown;

Dropdown::more(
    Action::link('Сбросить пароль', 'app_user_reset', ['id' => Row::path('id')]),
    Action::delete('app_user_delete', ['id' => Row::path('id')]),
);

Dropdown::create('Экспорт', Icon::ChevronDown, Variant::Secondary)
    ->add(Action::link('CSV', 'app_export', ['format' => 'csv']), Action::link('XLSX', 'app_export', ['format' => 'xlsx']));
```

| Метод | Что делает |
|---|---|
| `Dropdown::create($label, Icon|string|null $icon = Icon::ChevronDown, Variant $variant = Variant::Secondary)` | Кнопка с подписью |
| `Dropdown::more(Action ...$actions)` | Меню «⋯»: значок «три точки», подпись «Действия» для скринридера. Обычно для строк таблицы |
| `add(Action ...$actions)` | Добавляет пункты |
| `iconOnly(bool $iconOnly = true)` | Только значок |
| `visibleIf(?\Closure $condition)` | Условие видимости, получает строку |

- В меню лежат `Action`, вложенные `Dropdown` не поддерживаются.
- Скрытые пункты (по `visibleIf`, `grantedIf`, `null` в параметре) убираются, а меню без видимых пунктов не выводится совсем.
- POST-пункты (удаление) работают. Каждый выводится маленькой формой, а внутри другой формы бандл печатает её отдельно, так что формы не вкладываются.
- Меню открывает `page-render.js`. Без него меню остаётся закрытым.

## Видимость { #visibility }

Действие скрывается (не выводится вообще), если:

1. `visibleIf()` вернул не `true`;
2. не прошёл `grantedIf()`;
3. параметр роута, ссылающийся на строку (`Row::path()` или замыкание), оказался `null`;
4. URL из замыкания пустой, `null` или небезопасный.

Проверки выполняются в этом порядке. Скрытие в таблице действует **только для этой строки**.

### visibleIf { #visible-if }

```php
Action::edit('app_post_edit', ['id' => Row::path('id')])
    ->visibleIf(static fn (Post $post): bool => !$post->isArchived());
```

- Замыкание получает строку (вне строк `null`) и должно вернуть `bool`.
- Скрывает действие всё, что не равно **строго** `true`: `1`, непустая строка или объект тоже скроют его. Возвращайте именно `bool`.

### grantedIf { #granted-if }

```php
Action::edit('app_post_edit', ['id' => Row::path('id')])->grantedIf('POST_EDIT');           // предмет: строка таблицы
Action::edit('app_post_edit', ['id' => $post->getId()])->grantedIf('POST_EDIT', $post);     // явный предмет
Action::link('Настройки', 'app_settings')->grantedIf('ROLE_ADMIN');                         // без предмета
```

- Предмет для `isGranted()`: явный второй аргумент (в том числе `null`), иначе строка, если действие выводится в строке, иначе без предмета.
- Нужен `symfony/security-bundle`. Без него будет `LogicException` с подсказкой.
- `grantedIf()` только скрывает кнопку. Проверяйте права и в контроллере: см. [Безопасность](security.md).

### null в параметрах строки { #null-params }

```php
Action::show('app_category_show', ['id' => Row::path('parent.id')]);
```

Если у строки нет `parent`, `Row::path('parent.id')` вернёт `null`, и действие в этой строке **скроется**. Ошибки нет.
Статический `null` (`['page' => null]`) скрытия не вызывает: он уходит в роутер, который отбросит необязательный параметр.

## Безопасность URL { #url-safety }

Допустимые URL: относительные, `http`, `https`, `mailto`, `tel`. Остальные схемы (`javascript:`, `data:`, `vbscript:`,
обфусцированные варианты вроде `java\nscript:`) отклоняются.

| Откуда URL | Что будет с опасным URL |
|---|---|
| Статическая строка в `url:` | `InvalidArgumentException` при рендеринге |
| Замыкание `url: fn …` | Действие скрывается без ошибки: URL пришёл из данных |
| Роут | URL строит роутер, схемы не бывает |

- POST-действие не может вести на `mailto:` и `tel:`: статический URL даёт `InvalidArgumentException`, из замыкания действие скрывается.
- Подробнее о фильтрации URL по всему бандлу: [Безопасность](security.md).

## Цель и rel { #target }

```php
Action::link('Документация', url: 'https://example.com/docs')->target('_blank');
```

Защита от reverse tabnabbing включена по умолчанию:

- `target('_blank')` получает `rel="noopener noreferrer"`.
- Именованное окно (`target('preview')`) с **абсолютным** или protocol-relative URL получает то же. С относительным URL окно сохраняет связь с открывшей страницей и может быть использовано повторно.
- `_self`, `_parent`, `_top` ничего не добавляют.
- У POST-форм добавляется только `noopener`: `noreferrer` отправил бы `Origin: null` и сломал проверки CSRF по заголовку Origin.
- `attr(['rel' => 'opener'])` отключает автоматические значения и сохраняет `window.opener`. Любой другой `rel` из `attr()` объединяется с автоматическими. Для POST-действия `rel` попадает на `<form>`.

## Подтверждение: confirm { #confirm }

```php
Action::post('Опубликовать', 'app_post_publish', ['id' => Row::path('id')])->confirm('Опубликовать статью?');
Action::delete('app_post_delete', ['id' => Row::path('id')])->confirm(null);   // без вопроса
```

- Подтверждение показывает `page-render.js` через стандартный `confirm()` браузера. Для GET-ссылки текст лежит в `data-pr-confirm` на ссылке, для POST на форме.
- Ссылка с `confirm()` получает `data-turbo-prefetch="false"`: Turbo 8 запрашивает ссылки при наведении, а здесь запрос должен идти только после подтверждения.
- Подтверждение это удобство, а не защита. При выключенном JavaScript или `page_render.script: false` оно не работает. Опасные операции делайте POST-запросом с CSRF-токеном.

## POST-действия и CSRF { #post-and-csrf }

`Action::delete()` и `Action::post()` отправляют POST. Они рисуются отдельной формой:

- В таблице или карточке это маленькая форма `method="post"` со скрытым полем `_token` и кнопкой.
- Внутри другой формы (подвал `FormBlock`) выводится кнопка с атрибутом `form="…"`, а скрытая форма с токеном выводится после закрывающего `</form>`. Вложенных `<form>` не бывает.
- Заголовок `_method` не подставляется: поддерживаются только GET и POST.

```php
->rowActions(Action::delete('app_user_delete', ['id' => Row::path('id')]))
```

### Токен { #token }

- Каждое POST-действие получает токен с id из конфига `page_render.csrf_token_id` (по умолчанию `page_render_action`) в поле `_token`.
  Id один на все строки: сессия не разрастается.
- Токен прикладывается только к запросам на тот же origin: к роутам и относительным URL. POST на абсолютный или protocol-relative адрес **не получает** общий токен, чтобы он не утёк на чужой хост.
- Свой id: `csrfTokenId('delete_item')`. Для разных строк: `csrfTokenId(fn (Item $i): string => 'delete_item_'.$i->getId())`. Замыкание может вернуть `null` или `false`: для этой строки токена не будет.
- `csrfTokenId(false)` отключает токен. Пустая строка даёт `InvalidArgumentException`.
- Явный `csrfTokenId('…')` прикладывается к любой цели, в том числе внешней: это ваше осознанное решение.

!!! warning "Нужны пакеты"
    Токены создаются сервисом `symfony/security-csrf` при включённом `framework.csrf_protection`. Без них POST-действие даёт
    `LogicException` с подсказкой, как установить пакет или отключить токен (`csrfTokenId(false)`).

### Проверка токена в контроллере { #verify }

=== "#[IsCsrfTokenValid]"

    Нужен `symfony/security-bundle`:

    ```php
    use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

    #[Route('/admin/users/{id}/delete', name: 'app_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('page_render_action')]
    public function delete(User $user, EntityManagerInterface $em): RedirectResponse
    {
        $em->remove($user);
        $em->flush();
        $this->addFlash('success', 'Пользователь удалён.');

        return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
    }
    ```

    Атрибут обрабатывает слушатель SecurityBundle. Если бандл не установлен, атрибут **молча игнорируется**, и проверки не будет.

=== "CsrfTokenProvider"

    Работает без SecurityBundle, нужен только `symfony/security-csrf`:

    ```php
    use PageRender\Security\CsrfTokenProvider;

    #[Route('/admin/users/{id}/delete', name: 'app_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(User $user, Request $request, CsrfTokenProvider $csrf, EntityManagerInterface $em): RedirectResponse
    {
        if (!$csrf->isTokenValid($request)) {
            throw $this->createAccessDeniedException();
        }
        // ...
    }
    ```

    Для своего id: `$csrf->isTokenValid($request, 'delete_item_'.$user->getId())`.

`CsrfTokenProvider`:

| Член | Что делает |
|---|---|
| `isTokenValid(Request $request, ?string $tokenId = null): bool` | Проверяет поле `_token` запроса. Без `$tokenId` использует id из конфига. Пустой или отсутствующий токен даёт `false` |
| `getToken(?string $tokenId = null): string` | Значение токена, если нужно положить его в свою форму |
| `getDefaultTokenId(): string` | Id по умолчанию |
| `CsrfTokenProvider::FIELD` | Имя поля, `_token` |

!!! note "Только POST"
    Действие, которое меняет данные, всегда делайте POST. GET-ссылка может быть открыта предзагрузкой, закладкой или чужой страницей.

## Дополнительные атрибуты: attr { #attr }

```php
Action::link('Отчёт', 'app_report')->attr(['data-controller' => 'tracker', 'class' => 'ml-2']);
```

- `class` дописывается к классам темы.
- Имя атрибута проверяется: буквы, цифры, `_`, `-`, `:`, `.`, `@`. Недопустимое имя даёт `InvalidArgumentException` сразу.
- Обработчики `on*` и `srcdoc` запрещены (`InvalidArgumentException`). URL-атрибуты (`href`, `src`, `formaction`, …) проходят
  `Html::safeUrl()`: небезопасный адрес убирает атрибут. Значения экранируются.
- Чтобы ссылка внутри Turbo-фрейма осталась во фрейме: `attr(['data-turbo-frame' => 'items'])`.

## Типичные ошибки { #pitfalls }

- **`An action needs exactly one target`.** Нужно указать роут или URL, а не оба и не ни одного. `Action::back()` без аргументов тоже даёт эту ошибку.
- **`Row::path("id") is used outside of a row context`.** Действие находится в шапке страницы, секции или панели. Передайте конкретные параметры.
- **Кнопка пропала в одной строке.** `Row::path()` вернул `null`, либо `visibleIf` вернул не `true`, либо не прошёл `grantedIf`.
- **`visibleIf` возвращает `1` или строку.** Сработает только `true`.
- **`Cannot check access`.** Используется `grantedIf()` без `symfony/security-bundle`.
- **POST-действие падает с `LogicException` про CSRF.** Установите `symfony/security-csrf` и включите `framework.csrf_protection`, либо отключите токен.
- **`#[IsCsrfTokenValid]` ничего не проверяет.** SecurityBundle не установлен. Используйте `CsrfTokenProvider`.
- **Действие `DELETE` или `PATCH`.** `method()` принимает только GET и POST. Обрабатывайте POST-роут.
- **Таблица внутри `<form>`.** POST-кнопки строк работают как отдельные формы: вложенные формы недопустимы.
- **Меню `Dropdown` не открывается.** Подключён ли `page-render.js` (`page_render.script: true`)?

# Значения и форматтеры

В таблице, карточке просмотра и других местах бандл выводит значения: имя, дату, статус, список тегов.
Путь значения говорит, **откуда его взять**, а форматтеры говорят, **как его показать**.

```php
->column('Создан', 'createdAt', Format::date('d.m.Y'))
//        подпись  путь         форматтер
```

Где принимаются путь и форматтеры:

- `TableBlock::column($label, $path, ...$formatters)` и `Column::create()`;
- `DetailsBlock::field($label, $path, ...$formatters)` и `DetailsBlock::row($label, $value, ...$formatters)`;
- элементы `Format::list()` и `Format::keyValue()`;
- Twig-функции `page_render_value()` и `page_render_path()` в своих шаблонах (см. [Свои блоки, форматтеры, виджеты](extending.md)).

## Путь к значению { #paths }

Путь выбирает значение из строки таблицы или предмета карточки.

| Путь | Что значит |
|---|---|
| `'name'` | свойство, геттер или ключ массива `name` |
| `'author.address.city'` | вложенный путь через точки |
| `fn (User $u) => $u->getFullName()` | замыкание получает строку и возвращает любое значение |
| `null` | у колонки нет своего значения (только для `TableBlock::column()`) |

Как читается строка:

- **Массивы и `ArrayAccess`:** отсутствующий ключ даёт `null`.
- **Объекты** (через Symfony PropertyAccess): геттер `getName()`, методы `isActive()`, `hasPhone()`, `canEdit()` и публичные свойства. Путь `active` найдёт `isActive()`.
- **`null` посередине пути** (например, у заказа нет клиента, путь `customer.name`) даёт `null`, а не ошибку.
- **Неинициализированное типизированное свойство** даёт `null`.
- **Нечитаемое свойство** (опечатка, приватное поле без геттера) даёт `PageRender\Exception\UnreadablePathException`. Ошибка выбрасывается намеренно: опечатка не должна тихо превратиться в пустую ячейку. В таблице сообщение содержит подпись колонки.
- Пустой путь или пустой сегмент (`'a..b'`) даёт `InvalidArgumentException`.

### Row::path { #row-path }

`Row::path('id')` это ссылка на значение строки, которая вычисляется при рендеринге. Она нужна в параметрах роутов:

```php
use PageRender\Value\Row;

Action::edit('app_user_edit', ['id' => Row::path('id')]);
Format::route('app_customer_show', ['id' => Row::path('customer.id')]);
```

- Путь читается по тем же правилам, что и путь колонки.
- В параметрах можно использовать и замыкание: `['id' => fn (User $u) => $u->getUuid()]`.
- Результат `null` скрывает действие, а форматтер ссылки выводит просто текст.
- Вне строки (шапка страницы, секция, панель кнопок) `Row::path()` даёт `LogicException`.
- В карточке просмотра «строкой» является предмет (`subject`), в таблице строка таблицы.
- Пустой путь даёт `InvalidArgumentException`.

## Вывод по умолчанию { #default-output }

Без форматтеров значение превращается в текст по таким правилам. Любой текст экранируется.

| Значение | Результат |
|---|---|
| `null` | пустое значение: «—» (опция `page_render.empty_value`) |
| `string` | как есть |
| `bool` | «Да» или «Нет» (переводится) |
| `int`, `float` | число как строка |
| `TranslatableInterface` | перевод |
| `BackedEnum` | **значение** (`active`, а не метка) |
| `UnitEnum` | имя case |
| `DateTimeInterface` | формат `page_render.date_format` (`d.m.Y H:i`) в часовом поясе Twig |
| `\Stringable` | строка |
| `iterable` | элементы через запятую; пустой список даёт пустое значение |
| любой другой объект | `UnrenderableValueException`: добавьте форматтер или реализуйте `\Stringable` |

Для `BackedEnum` значение вместо понятной метки обычно не то, что нужно. Используйте `Format::enumLabel()` или `Format::badge()`.

Формат даты, пустое значение и таймзона задаются в [Конфигурации](configuration.md).

## Цепочки и порядок { #chaining }

Форматтеры применяются **по порядку**: каждый получает результат предыдущего. Исходное значение, прочитанное из строки,
доступно форматтеру как `FormatContext::$original`.

```php
->column('Языки', 'langs', Format::list(Format::chain(Format::capitalize(), Format::badge())))
->column('Название', 'title', Format::truncate(40), Format::route('app_post_show', ['id' => Row::path('id')]))
```

Правила цепочки:

- **Текстовые форматтеры** (`date`, `number`, `boolean`, `enumLabel`, `capitalize`, `default`) возвращают `Twig\Markup` без изменений.
  **HTML-форматтеры** (`badge`, `route`, `url`, `list`, `keyValue`, `json`, `image`, `template`, `truncate` с подсказкой) ставьте **последними**.
- Значение, которое форматтер не умеет обрабатывать, он возвращает без изменений. `Format::date()` на строке ничего не делает: строки не разбираются как даты.
- `null` остаётся `null`, и тогда печатается пустое значение. Исключения: `Format::default()`, `Format::template()` и `Format::callback()`
  вызываются и для `null`.
- Ссылки строят URL из **исходного** значения, поэтому текстовый форматтер перед ними меняет только видимый текст. Бейдж ищет цвет сначала по пришедшему значению, затем по исходному.
- `Format::chain()` соединяет несколько форматтеров в один: нужно там, где принимается только один (элемент `list()` и `keyValue()`).

## Фабрики Format { #factories }

Все встроенные форматтеры создаются фабриками класса `PageRender\Formatter\Format`.

| Фабрика | Что выводит |
|---|---|
| `date(?string $format = null, \DateTimeZone|string|false|null $timezone = null)` | дату |
| `number(int $decimals = 0, string $decPoint = ',', string $thousandsSep = "\u{00A0}", string|TranslatableInterface|null $suffix = null)` | число |
| `boolean(string|TranslatableInterface|null $true = null, string|TranslatableInterface|null $false = null)` | текстовые метки для `bool` |
| `booleanBadge($true = null, $false = null, Variant|string $trueVariant = Variant::Success, Variant|string $falseVariant = Variant::Secondary)` | цветной бейдж для `bool` |
| `badge(array|\Closure $variants = [], array $labels = [], Variant|string $default = Variant::Secondary)` | цветной бейдж |
| `enumLabel(array $labels = [])` | метку enum |
| `route(string $route, array $params = [])` | ссылку на роут |
| `url(string|\Closure $url)` | ссылку на URL |
| `linkValue()` | ссылку, где значение само URL |
| `email()` | `mailto:`-ссылку |
| `tel()` | `tel:`-ссылку |
| `truncate(int $length = 50, string $ellipsis = '…', bool $title = true)` | обрезанный текст |
| `list(?FormatterInterface $item = null, string $separator = ', ')` | список через разделитель |
| `badges(array|\Closure $variants = [], array $labels = [], Variant|string $default = Variant::Secondary)` | группу бейджей |
| `keyValue(array $labels = [], ?FormatterInterface $item = null)` | пары «ключ — значение» (`<dl>`) |
| `json(bool $pretty = true)` | JSON в `<pre>` |
| `capitalize()` | текст с заглавной буквы |
| `image(string|\Closure|null $url = null, ?int $width = null, ?int $height = null, $alt = null)` | картинку |
| `default(string|TranslatableInterface $text)` | текст для пустого значения |
| `template(string $template, array $vars = [])` | результат вашего Twig-шаблона |
| `callback(\Closure $callback)` | результат вашей функции |
| `chain(FormatterInterface ...$formatters)` | несколько форматтеров как один |

### Даты: date { #date }

```php
Format::date();                           // page_render.date_format (по умолчанию d.m.Y H:i)
Format::date('d.m.Y');                    // только дата
Format::date('H:i', 'UTC');               // в заданном часовом поясе
Format::date('d.m.Y', timezone: false);   // в поясе самого значения (например, колонки DATE)
```

- `$format`: формат PHP `date()`. Пустая строка даёт `InvalidArgumentException`.
- `$timezone`: `null` значит пояс Twig (`twig.date.timezone`), `false` значит не менять пояс значения, строка или `\DateTimeZone` значит указанный пояс. Неизвестное имя пояса даёт `InvalidArgumentException`.
- Обрабатывает только `\DateTimeInterface`. Строка с датой не разбирается, а выводится как текст.

Для `DateTimeImmutable('2026-03-05 21:30 UTC')` и пояса Twig `Europe/Moscow`: `Format::date('d.m.Y H:i')` даёт `06.03.2026 00:30`,
`Format::date('H:i', 'UTC')` даёт `21:30`.

### Числа: number { #number }

```php
Format::number();                                 // 1 234 568
Format::number(2, suffix: "\u{00A0}₽");           // 1 234 567,50 ₽
Format::number(1, '.', ',', '%');                 // 12,345.7%
```

- По умолчанию запятая как десятичный разделитель и неразрывный пробел (`U+00A0`) между тысячами: число не переносится внутри ячейки.
- Принимает `int`, `float` и числовые строки (например, `DECIMAL` из Doctrine). Строка переводится во `float`, поэтому у значений длиннее 15 значащих цифр точность теряется.
- Остальное (`bool`, нечисловые строки, `INF`, `NAN`, объекты) возвращается без изменений.
- Суффикс дописывается как есть: пробел перед ним добавьте сами (`"\u{00A0}₽"`). Суффикс может быть `TranslatableInterface`.
- Отрицательное число знаков после запятой даёт `InvalidArgumentException`.

### Булевы значения: boolean, booleanBadge { #boolean }

```php
Format::boolean();                              // Да / Нет (переведённые)
Format::boolean('Активен', 'Заблокирован');
Format::booleanBadge('Активен', 'Заблокирован');                              // зелёный / серый бейдж
Format::booleanBadge(trueVariant: Variant::Info, falseVariant: Variant::Danger);
```

Не-булевы значения возвращаются без изменений. `booleanBadge()` это `badge()` с картой `true → Success`, `false → Secondary`.

### Бейджи: badge, badges { #badge }

`Format::badge()` выводит значение цветным бейджем.

```php
use PageRender\Action\Variant;

Format::badge(['active' => Variant::Success, 'blocked' => Variant::Danger]);
Format::badge(['published' => 'success'], ['draft' => 'Черновик']);                // строки вариантов и карта подписей
Format::badge(fn (Status $s): Variant => $s->variant());                            // вариант считает замыкание
Format::badge([], [], Variant::Warning);                                            // цвет неизвестных значений
```

| Параметр | Что значит |
|---|---|
| `$variants` | Карта «значение → вариант» или замыкание `fn (mixed $value): Variant|string|null`. `null` из замыкания даёт цвет по умолчанию |
| `$labels` | Карта «значение → подпись» (строка или `TranslatableInterface`) |
| `$default` | Вариант значений, которых нет в карте. По умолчанию `Variant::Secondary` |

**Как ищется значение в карте.** Для значения пробуются такие ключи:

- `BackedEnum`: сначала значение (`'active'`), затем имя case (`'Active'`);
- `UnitEnum`: имя case;
- `bool`: `1`/`0`, затем `'true'`/`'false'`;
- строка и `int`: они сами;
- `float` и `\Stringable`: строкой.

Поиск идёт по пришедшему значению, затем по исходному: бейдж сохраняет цвет и после текстовых форматтеров (например, `truncate()`).

**Подпись бейджа:**

1. значение из `$labels`;
2. для enum: метка из `TranslatableInterface` (переводится) или результат публичного метода `label()` / `getLabel()`;
3. иначе текст значения.

Варианты-строки должны быть значениями `Variant` (`primary`, `secondary`, `success`, `danger`, `warning`, `info`), иначе `InvalidArgumentException`
при создании форматтера. Пустая строка остаётся пустой, `null` остаётся `null`.

`Format::badges()` те же аргументы, но выводит каждый элемент коллекции бейджем в одной группе:

```php
->column('Теги', 'tags', Format::badges(['php' => Variant::Info]))
```

Типичный приём: enum сам знает свой вариант и метку:

```php
enum AdminStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) { self::Active => 'Активный', self::Disabled => 'Неактивный' };
    }

    public function variant(): Variant
    {
        return match ($this) { self::Active => Variant::Success, self::Disabled => Variant::Danger };
    }
}

->column('Статус', 'status', Format::badge(static fn (mixed $s): ?Variant => $s instanceof AdminStatus ? $s->variant() : null))
```

### Метки enum: enumLabel { #enum-label }

```php
Format::enumLabel();                                                       // метка из enum
Format::enumLabel(['Draft' => 'Черновик', 'published' => new TranslatableMessage('status.published')]);
```

Порядок поиска метки для `UnitEnum`:

1. карта `$labels` по имени case или по значению;
2. сам enum реализует `TranslatableInterface`;
3. публичный метод `label()` или `getLabel()` без обязательных аргументов (результат: строка или `TranslatableInterface`);
4. текст по умолчанию: значение (`BackedEnum`) или имя case.

Строки и числа (статусы, хранимые как строки) ищутся в карте, а если их там нет, остаются как есть. Всё остальное возвращается без изменений.

### Ссылки: route, url, linkValue, email, tel { #links }

Все пять фабрик создают `LinkFormatter`.

```php
Format::route('app_user_show', ['id' => Row::path('id')]);          // ссылка на роут
Format::url('https://github.com/{value}');                           // {value} подставляется из значения
Format::url(fn (mixed $value, User $row): ?string => $row->getProfileUrl());
Format::linkValue();                                                 // значение само является URL
Format::email();                                                     // mailto:
Format::tel();                                                       // tel:
```

| Фабрика | Откуда URL |
|---|---|
| `route($route, $params)` | роутер. Параметры: `Row::path()`, замыкание `fn ($row)` или готовые значения. Значения `BackedEnum` и `\Stringable` приводятся к строке |
| `url('…{value}…')` | шаблон; `{value}` заменяется на `rawurlencode()` значения. Без `{value}` URL используется как есть |
| `url(Closure)` | замыкание `fn ($value, $row): ?string` |
| `linkValue()` | само значение |
| `email()` | `mailto:` из значения (нужна `@`). Всё кодируется, поэтому `?bcc=` добавить нельзя |
| `tel()` | `tel:` из значения: остаются цифры и ведущий `+`. Меньше 3 цифр: просто текст |

Дополнительно у ссылки есть настройки:

| Метод | Что делает |
|---|---|
| `external(bool $external = true)` | Открыть в новой вкладке: `target="_blank" rel="noopener noreferrer"`, значок и скрытая подсказка для скринридера |
| `title($title)` | Подсказка (`title`) |
| `label($label)` | Фиксированный текст ссылки вместо значения. Ссылка выводится, даже если значение `null` |

```php
->column('Автор', 'author.name', Format::route('app_user_show', ['id' => Row::path('author.id')])->title('Профиль автора'))
->column('Репозиторий', 'repo', Format::url('https://github.com/{value}')->external())
->column('', 'id', Format::route('app_post_show', ['id' => Row::path('id')])->label('Открыть'))
```

Результат `Format::route('app_user_show', ['id' => Row::path('id')])->label('Открыть')` для строки с `id = 5`:
`<a href="/admin/users/5" …>Открыть</a>`.

Правила безопасности ссылок:

- Текст ссылки это пришедшее значение (экранируется), а `Markup` от предыдущего HTML-форматтера (например, `truncate()`) сохраняется.
- URL строится из **исходного** значения ячейки, а не из текста после предыдущих форматтеров.
- `href` всегда проходит проверку схем: `javascript:`, `data:` и пустой URL дают **обычный текст** вместо ссылки.
- Параметр роута из строки, оказавшийся `null`, даёт обычный текст.
- В шаблоне `{value}` значение кодируется. Значение `.`/`..` в пути и результат, начинающийся с `//` (protocol-relative), отклоняются: ссылка превращается в текст.
- Статическая часть URL проверяется сразу при создании: `Format::url('javascript:alert(1)')` даёт `InvalidArgumentException`.

### Обрезка: truncate { #truncate }

```php
Format::truncate(40);                          // <span title="полный текст">первые 39 символов…</span>
Format::truncate(40, '...', title: false);     // обычный текст
```

- `$length` включает многоточие. Он не меньше 1, а многоточие должно быть короче `$length`, иначе `InvalidArgumentException`.
- Считаются символы, а не байты: кириллица не ломается.
- Текст, который помещается, возвращается без изменений (с исходным типом: `badge()` после него ещё видит enum).
- Если текст обрезан и `title: true`, результат это `Markup` с полным текстом в `title`. Следом можно поставить `route()` или `badge()`: они сохранят содержимое.
- Работает со строками, числами, `\Stringable`, `TranslatableInterface`, enum и датами. Остальное возвращается как есть.

Например, `Format::truncate(20)` для «Очень длинный текст для обрезки в таблице» даёт
`<span title="Очень длинный текст для обрезки в таблице">Очень длинный текст…</span>`.

### Списки: list, keyValue, json { #collections }

**`Format::list()`** выводит `iterable` (массив, `Collection`, генератор) по элементам.

```php
Format::list();                                        // php, twig
Format::list(null, ' / ');                             // php / twig
Format::list(Format::enumLabel(), '; ');               // форматтер элементов и разделитель
Format::list(Format::chain(Format::capitalize(), Format::badge()));
```

- Каждый элемент проходит через форматтер элементов (если он есть) и экранируется.
- Элементы, которые стали `null`, пропускаются. Разделитель экранируется.
- Пустой список даёт `null`, то есть печатается пустое значение. Чтобы показать свой текст, добавьте `Format::default('Нет тегов')`.
- Не `iterable` возвращается без изменений.
- Форматтер элементов видит элемент как `FormatContext::$original`, а строка остаётся прежней.

**`Format::keyValue($labels, $item)`** выводит ассоциативный массив, `\stdClass` или `Traversable` (например, JSON-колонку) списком `<dl>`.

```php
Format::keyValue(['utm_source' => 'Источник', 'utm_medium' => new TranslatableMessage('utm.medium')]);
Format::keyValue(item: Format::truncate(80));
```

- Ключи выводятся через карту подписей или как есть (экранируются).
- Вложенные ассоциативные массивы становятся вложенными списками (до 8 уровней), обычные списки склеиваются через запятую.
- Пустое значение даёт `null`.

**`Format::json(bool $pretty = true)`** выводит JSON в `<pre>`. Принимает массивы, `\stdClass`, `\JsonSerializable`, скаляры и `BackedEnum`.
Строка, которая является JSON-объектом или массивом, декодируется и форматируется заново. Кодировка безопасна для HTML.
`Format::json(false)` даёт компактную запись. Некорректные данные (например, невалидный UTF-8) дают `InvalidArgumentException` с путём.

### Прочие: capitalize, image, default { #misc }

**`Format::capitalize()`** делает первую букву заглавной (`иван` → `Иван`). Остальной текст не меняется. Работает со строками, `\Stringable`,
`TranslatableInterface` и enum.

**`Format::image($url, $width, $height, $alt)`** выводит `<img loading="lazy">`.

```php
Format::image();                                                  // значение это URL картинки
Format::image('/uploads/avatars/{value}', 40, 40);                // шаблон URL
Format::image(fn (string $file, User $row): string => $storage->publicUrl($file), alt: fn ($v, User $u) => $u->getName());
Format::image(width: 64)->cssClass('size-16 rounded-full object-cover');
```

- `{value}` подставляется кодированным по сегментам: `a b.png` даёт `a%20b.png`, слэши сохраняются.
- Допустимы только относительные и `http(s)` адреса. `javascript:` и `data:` отклоняются, значение выводится текстом.
- `$alt`: строка, `TranslatableInterface` или замыкание `fn ($value, $row)`. По умолчанию пустой `alt`: картинка декоративная. Если картинка несёт информацию, задайте `alt`.
- `width` и `height` в пикселях, положительные числа. `cssClass()` заменяет классы картинки.

**`Format::default($text)`** заменяет пустое значение текстом. Пустыми считаются `null`, `''`, `[]` и пустой `\Countable` (в том числе пустой `Markup`).
Ставьте его **последним** или после форматтеров, которые превращают пустое в `null` (например, `list()`).

```php
->column('Теги', 'tags', Format::list(), Format::default('Нет тегов'))
```

### Свой вывод: template, callback { #custom }

**`Format::template($template, $vars)`** выводит значение вашим Twig-шаблоном. Шаблон экранирует данные автоэкранированием.

```php
Format::template('admin/user/_avatar_cell.html.twig', ['size' => 32]);
```

```twig
{# templates/admin/user/_avatar_cell.html.twig #}
<img src="{{ value }}" width="{{ size }}" alt="{{ row.name }}">
```

Шаблон получает:

- `value`: значение после предыдущих форматтеров (`Markup` выводится как есть);
- `original`: исходное значение;
- `row`: текущая строка или `null`;
- ваши `$vars`.

Имена `value`, `original`, `row` зарезервированы: в `$vars` они дают `InvalidArgumentException`. Шаблон вызывается для каждого значения, в том числе `null`.

**`Format::callback(Closure $callback)`** вызывает функцию `fn (mixed $value, FormatContext $context): mixed`.

```php
Format::callback(fn (?Money $m): ?string => $m?->format());
Format::callback(fn (mixed $v, FormatContext $ctx): string => $ctx->translate('order.status.'.$v));
```

- Функция вызывается для каждого значения, включая `null`.
- Верните текст (он будет экранирован) или `Twig\Markup` для HTML. Если возвращаете `Markup`, **сами экранируйте** каждый кусок данных:
  через `PageRender\Value\Html` или шаблон Twig. См. [Безопасность](security.md).
- `FormatContext` даёт `$original`, `$row`, `$hasRow`, `$path` и методы `text()`, `translate()`, `render()`, `generateUrl()`, `resolve()`.

## Свой форматтер { #own-formatter }

Для разового случая хватит `Format::callback()` или `Format::template()`. Для повторяющегося форматирования реализуйте
`PageRender\Formatter\FormatterInterface`:

```php
use PageRender\Formatter\FormatContext;
use PageRender\Formatter\FormatterInterface;

final class MoneyFormatter implements FormatterInterface
{
    public function format(mixed $value, FormatContext $context): mixed
    {
        return $value instanceof Money ? $value->amount().' '.$value->currency() : $value;
    }
}
```

Контракт: значение, которое форматтер не обрабатывает, возвращается без изменений; текст экранируется автоматически;
HTML возвращается как `Twig\Markup`. Подробное описание, примеры и регистрацию смотрите на странице [Свои блоки, форматтеры, виджеты](extending.md).

## Типичные ошибки { #pitfalls }

- **В ячейке «active» вместо метки.** `BackedEnum` без форматтера выводится значением. Добавьте `Format::enumLabel()` или `Format::badge()`.
- **`Format::date()` ничего не делает.** Значение строка, а не `\DateTimeInterface`. Строки не разбираются: приведите дату в `Closure` или сущности.
- **Бейдж серый у всех значений.** Ключи карты не совпадают со значением. Для enum подойдёт значение (`'active'`) или имя case (`'Active'`).
- **HTML-форматтер перед текстовым.** Текстовые форматтеры возвращают `Markup` без изменений, поэтому `Format::badge(), Format::capitalize()` ничего не капитализирует. Порядок: текстовые, затем HTML.
- **Ссылка превратилась в текст.** `href` отклонён: небезопасная схема, `null` в параметре роута, значение `..` или результат `//host`.
- **`UnreadablePathException`.** Опечатка в пути или у объекта нет геттера. Проверьте путь или используйте замыкание.
- **`UnrenderableValueException`.** Объект без строкового представления: добавьте форматтер, `\Stringable` или путь к скалярному значению.
- **`Row::path()` в шапке страницы.** Там нет строки: передайте значение.
- **`Markup` из пользовательских данных.** Не оборачивайте ввод пользователя в `Html::markup()` или `Markup`: это доверенный HTML, и он не экранируется.

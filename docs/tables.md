# Таблицы

`TableBlock` выводит данные таблицей: колонки с форматированием, сортировка, пагинация, кнопки в строках,
ссылка на строку целиком и действия в шапке. Блок не ходит в базу: он получает уже выбранные строки.
Выборку, сортировку и постраничность делает ваш код или `DoctrinePaginator`.

На этой странице:

- сам `TableBlock` и все его методы;
- колонки и их настройки;
- `Pagination` и `Sort`: чтение из запроса, allow-list, параметры для нескольких таблиц;
- `PaginatedResult`, `DoctrinePaginator` и работа без Doctrine.

## Минимальный пример { #minimal }

```php
use PageRender\Block\TableBlock;
use PageRender\Page\Page;

return Page::create('Пользователи')->add(
    TableBlock::create($users)
        ->column('Имя', 'name')
        ->column('Email', 'email'),
);
```

`$users` может быть массивом, `Collection`, генератором или любым другим `iterable`. Строка может быть объектом или массивом.
Генератор обходится один раз.

Типичный вариант для списка из базы:

```php
use PageRender\Bridge\Doctrine\DoctrinePaginator;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;

#[Route('/admin/users', name: 'app_user_index')]
public function index(Request $request, UserRepository $users, DoctrinePaginator $paginator): Page
{
    $result = $paginator->paginate(
        $users->createQueryBuilder('u'),
        Pagination::fromRequest($request, perPage: 20),
        Sort::fromRequest($request, ['name' => 'u.name', 'createdAt' => 'u.createdAt'], default: 'createdAt', direction: Sort::DESC),
    );

    return Page::create('Пользователи')->add(
        TableBlock::fromResult($result)
            ->title('Пользователи')->showTotal()
            ->column('Имя', 'name')->sortable()
            ->column('Создан', 'createdAt', Format::date('d.m.Y'))->sortable(),
    );
}
```

## TableBlock { #table-block }

### Создание { #create }

| Метод | Что делает |
|---|---|
| `TableBlock::create(iterable $rows = [])` | Таблица над любым `iterable` строк |
| `TableBlock::fromResult(PaginatedResult $result)` | Таблица над одной страницей результата: строки, пагинация и сортировка берутся из него |
| `rows(iterable $rows)` | Заменяет строки |

### Шапка и оформление { #header }

| Метод | Что делает |
|---|---|
| `title($title)` | Заголовок таблицы. Таблица получает `aria-labelledby` на него |
| `description($description)` | Текст под заголовком |
| `showTotal(bool $show = true)` | Выводит «Всего: N» в шапке |
| `actions(Action|Dropdown ...$actions)` | Кнопки в шапке таблицы, рядом с заголовком |
| `card(bool $card = true)` | `false` убирает рамку и фон карточки: нужно, когда таблица лежит внутри другой карточки |
| `emptyMessage($message)` | Текст пустой таблицы. По умолчанию переведённое «Нет данных» |
| `id()`, `cssClass()` | Общие методы блоков, см. [Страница и блоки](pages-and-blocks.md) |

Про `showTotal()`:

- Общее число берётся из `pagination->total`. Если пагинации нет, считаются строки, но только когда они `Countable` (массив, `Collection`).
- Для генератора без пагинации счётчик не выводится.

Кнопки в шапке таблицы выводятся без строки: параметры роутов должны быть конкретными.

### Строки и действия { #rows-and-actions }

| Метод | Что делает |
|---|---|
| `rowActions(Action|Dropdown ...$actions)` | Кнопки в последней колонке каждой строки |
| `rowLink(?Action $action)` | Делает строку кликабельной. Только GET-действие |

**Действия строки.** В `rowActions()` параметры роутов могут ссылаться на строку: `Row::path('id')` или замыкание.

```php
->rowActions(
    Action::show('app_user_show', ['id' => Row::path('id')]),
    Action::edit('app_user_edit', ['id' => Row::path('id')]),
    Dropdown::more(
        Action::link('Сбросить пароль', 'app_user_reset', ['id' => Row::path('id')]),
        Action::delete('app_user_delete', ['id' => Row::path('id')]),
    ),
)
```

- В строках действие с иконкой выводится только значком (подпись остаётся для скринридера и в `title`). Действие без иконки показывает подпись.
  Фабрики `show()`, `edit()`, `delete()` иконку имеют, `link()` и `post()` нет, пока вы не вызовете `icon()`.
- POST-действие (`Action::delete()`) рендерится маленькой отдельной формой с CSRF-токеном. Не вкладывайте таблицу в свою `<form>`.
- Действие, у которого `visibleIf` вернул не `true`, не прошёл `grantedIf` или параметр `Row::path()` оказался `null`, скрывается **только в этой строке**.
- Колонка действий добавляется, если `rowActions()` вызван. Решение статическое, поэтому у всех строк одинаковое число ячеек.

Подробно о действиях: [Действия](actions.md).

**Ссылка на строку.** `rowLink()` делает всю строку кликабельной: на `<tr>` ставится `data-pr-href`, а клик обрабатывает
`page-render.js`. Кроме того, в первой ячейке выводится настоящая ссылка для клавиатуры и скринридеров.

```php
->rowLink(Action::show('app_user_show', ['id' => Row::path('id')]))
```

- Клики по ссылкам, кнопкам и ячейке с действиями строку не открывают. Выделение текста в строке тоже.
- Ctrl, Cmd или Shift вместе с кликом и средняя кнопка мыши открывают ссылку в новой вкладке.
- В строках, где действие скрыто, строка не кликабельна.
- POST-действие в `rowLink()` даёт `InvalidArgumentException`: клик по строке это обычная навигация.
  Для POST используйте `rowActions()`.
- Если действие переключить на POST после `rowLink()` (`->method('POST')`), ошибка возникнет при рендеринге.

!!! note "Без JavaScript"
    Без `page-render.js` строка не кликабельна, но ссылка в первой ячейке остаётся, и таблица работает с клавиатуры.

## Колонки { #columns }

```php
->column(string|TranslatableInterface $label, string|\Closure|null $path = null, FormatterInterface ...$formatters)
```

`column()` добавляет колонку. Методы `sortable()`, `align()`, `nowrap()`, `columnClass()` и `grantedIf()`
относятся к **последней добавленной колонке**. Вызвать их до первого `column()` нельзя: `LogicException`.

```php
->column('Имя', 'name')->sortable()
->column('Баланс', 'balance', Format::number(2))->align('right')->nowrap()
->column('Роль', 'role')->grantedIf('ROLE_SUPER_ADMIN')
->column('Автор', 'author.name')->columnClass('hidden md:table-cell')
```

### Значение колонки { #column-path }

Второй аргумент говорит, откуда брать значение:

| `$path` | Что происходит |
|---|---|
| Строка `'name'` | Свойство или ключ строки |
| Строка с точками `'author.address.city'` | Вложенный путь. `null` посередине даёт `null`, а не ошибку |
| `Closure` `fn (User $u) => …` | Любое значение, посчитанное из строки |
| `null` | У колонки нет своего значения: форматтеры получают `null`, а строку берут из контекста |

- Как читаются пути и что бывает при опечатке: [Значения и форматтеры](formatters.md).
- Пустая строка вместо пути даёт `InvalidArgumentException`.
- Колонки без пути и без форматтеров выводят пустую ячейку.
- Колонка без пути полезна с `Format::template()` или `Format::callback()`: они видят всю строку.

```php
->column('Контакты', null, Format::template('admin/user/_contacts_cell.html.twig'))
```

```twig
{# templates/admin/user/_contacts_cell.html.twig #}
{{ row.email }}<br>{{ row.phone }}
```

- Одинаковые пути и подписи допустимы: заголовок и ячейки всегда берутся из одного списка колонок.
- Форматтеры идут в порядке указания; HTML-форматтеры (`badge`, ссылки) ставьте последними.

### Все параметры колонки { #column-options }

| Метод `TableBlock` (последняя колонка) | Метод `Column` | Что делает |
|---|---|---|
| `sortable(?string $field = null)` | `sortable()` | Заголовок становится ссылкой сортировки, см. [Сортировка](#sorting) |
| — | `notSortable()` | Снимает сортировку |
| `align(Align|string $align)` | `align()` | `Align::Left`, `Center`, `Right` или строки `'left'`, `'center'`, `'right'`. Иначе `InvalidArgumentException` |
| `nowrap(bool $nowrap = true)` | `nowrap()` | Содержимое в одну строку |
| `columnClass(?string $css)` | `cssClass()` | Дополнительные классы заголовка и всех ячеек колонки |
| `grantedIf(?string $attribute)` | `grantedIf()` | Колонка видна только при `isGranted($attribute)` |
| — | `label($label)` | Меняет подпись |
| — | `format(FormatterInterface ...$f)` | Дописывает форматтеры в цепочку |
| — | `describe()` | Подпись текстом для сообщений об ошибках |

`grantedIf()` колонки:

- Права проверяются **без предмета**: атрибут вроде `ROLE_ADMIN` или голосование без объекта.
- Скрывается вся колонка: заголовок и ячейки.
- Нужен `symfony/security-bundle`. Без него будет `LogicException` при рендеринге.
- Это правило интерфейса. Данные в `$rows` всё равно попали в PHP: не загружайте то, чего пользователю видеть нельзя.
- Пустая строка вместо атрибута даёт `InvalidArgumentException`; `null` снимает условие.

### Готовые колонки { #prebuilt-columns }

`Column::create()` создаёт колонку отдельно. Так колонки можно использовать в нескольких таблицах:

```php
use PageRender\Table\Align;
use PageRender\Table\Column;

$email = Column::create('Email', 'email', Format::email())->sortable();
$total = Column::create('Сумма', fn (Order $o) => $o->getTotal(), Format::number(2))->align(Align::Right)->nowrap();

TableBlock::create($orders)->addColumn($email, $total);
```

## Сортировка { #sorting }

Сортировка в `TableBlock` состоит из двух частей, и они независимы:

1. **Интерфейс.** Колонка `->sortable()` делает заголовок ссылкой вида `?sort=name&direction=asc`. Повторный клик меняет направление.
   Текущая колонка получает `aria-sort`, а ссылка при смене сортировки возвращает таблицу на первую страницу.
2. **Данные.** Блок **не сортирует** строки. Сортирует тот, кто их выбирает: `DoctrinePaginator` или ваш код по `Sort`.

```php
->column('Имя', 'name')->sortable()                // поле сортировки = путь колонки
->column('Создан', 'createdAt')->sortable()
->column('Автор', fn (Post $p) => $p->getAuthor()->getName())->sortable('author')   // у замыкания поле указывается явно
```

Правила `sortable(?string $field = null)`:

- Поле по умолчанию равно пути колонки. У колонки с замыканием или без пути поле нужно указать, иначе `InvalidArgumentException`.
- Поле должно быть ключом в allow-list вашего `Sort`. Если `Sort` задан в таблице, а поля в нём нет, будет `LogicException` при рендеринге
  с понятным списком допустимых полей.
- Если `sort()` у таблицы не задан (например, `TableBlock::create()` без `Sort`), ссылки сортировки работают, но блок не подсвечивает
  текущую колонку и не проверяет allow-list.

### Sort { #sort }

`PageRender\Table\Sort` неизменяемый. Он хранит allow-list допустимых полей и текущий выбор.

```php
$sort = Sort::fromRequest(
    $request,
    ['name' => 'u.name', 'createdAt' => 'u.createdAt'],   // публичное имя => выражение для источника данных
    default: 'createdAt',
    direction: Sort::DESC,
);
```

Параметры `Sort::fromRequest()`:

| Параметр | Что значит |
|---|---|
| `array $allowed` | Allow-list: `['поле' => 'выражение']` или список `['name', 'email']` (тогда выражение равно полю). Пустой список даёт `InvalidArgumentException` |
| `?string $default` | Поле, если запрос не дал допустимого. `null` значит «без сортировки» |
| `string $direction` | Направление по умолчанию: `Sort::ASC` или `Sort::DESC` |
| `string $parameter` | Имя query-параметра поля. По умолчанию `sort` |
| `string $directionParameter` | Имя параметра направления. По умолчанию `direction` |

Как `fromRequest()` защищает от подделки запроса:

- Неизвестное поле в запросе **не вызывает ошибку**: берётся `$default`.
- Направление регистронезависимо. Всё, кроме `asc` и `desc`, заменяется направлением по умолчанию.
- Значения-массивы игнорируются.
- В источник данных попадают только выражения из вашего allow-list, поэтому подставить произвольный `ORDER BY` через запрос нельзя.

Конструктор `new Sort($allowed, $field, $direction, $parameter, $directionParameter)` строг: недопустимое поле или направление
даёт `InvalidArgumentException`.

Что даёт объект:

| Член | Значение |
|---|---|
| `$sort->field` | Текущее публичное поле или `null` |
| `$sort->expression` | Выражение текущего поля (`u.name`) или `null` |
| `$sort->direction` | `asc` или `desc` |
| `$sort->allowed` | Весь allow-list |
| `$sort->parameter`, `$sort->directionParameter` | Имена query-параметров |
| `isAllowed($field)`, `isSorted()`, `isSortedBy($field)`, `isDescending()` | Проверки |
| `toggledDirection($field)` | Направление для ссылки: обратное, если уже сортируем по этому полю, иначе `asc` |
| `withField(?string $field, ?string $direction = null)` | Копия с другим полем |

Имена параметров должны подходить под `^[A-Za-z_][A-Za-z0-9_-]*$`: без точек и скобок, PHP их переписывает. Параметры поля и
направления не могут совпадать.

## Пагинация { #pagination }

`PageRender\Pagination\Pagination` неизменяемый. Он хранит страницу, размер страницы, общее число записей и имя параметра.

```php
$pagination = Pagination::fromRequest($request, perPage: 20);   // ?page=3
```

Параметры `Pagination::fromRequest()`:

| Параметр | Что значит |
|---|---|
| `int $perPage` | Размер страницы. По умолчанию 20 |
| `string $parameter` | Имя параметра номера страницы. По умолчанию `page` |
| `?int $maxPerPage` | Верхний предел размера страницы из запроса. По умолчанию `max($perPage, 100)` |
| `?string $perPageParameter` | Имя параметра, которым пользователь может выбрать размер страницы (`per_page`). `null` отключает |

```php
// Пользователь может выбрать 10, 20, 50 или 100 записей: ?per_page=50
Pagination::fromRequest($request, perPage: 20, perPageParameter: 'per_page');
```

Что делает `fromRequest()` безопасным:

- Всё, что не является положительным целым (`abc`, `-3`, `0`, массив, переполнение), даёт страницу 1 и размер по умолчанию.
- Размер страницы из запроса обрезается до `maxPerPage`.
- Размер страницы должен быть от 1 до `Pagination::MAX_PER_PAGE` (1000). `perPage` больше `maxPerPage` даёт `InvalidArgumentException`.

После подсчёта записей нужен `withTotal()`:

```php
$pagination = $pagination->withTotal($count);   // страница обрезается до последней
```

| Член | Что делает |
|---|---|
| `withTotal(int $total)` | Копия с общим числом записей. Страница обрезается до последней (у пустого списка последняя страница 1) |
| `withPage(int $page)` | Копия на другой странице |
| `hasTotal()` | Известно ли общее число |
| `getOffset()` | Сколько записей пропустить (`OFFSET`) |
| `getLastPage()` | Номер последней страницы, не меньше 1 |
| `getFrom()`, `getTo()` | Номера первой и последней записей страницы; 0 у пустого списка |
| `hasPrevious()`, `hasNext()`, `hasPages()` | Есть ли предыдущая, следующая страница и больше одной страницы. `hasNext()` без total всегда `false` |
| `pages(int $window = 5)` | Номера страниц для пейджера: первая, последняя, окно вокруг текущей и `null` вместо многоточия |
| `$page`, `$perPage`, `$total`, `$parameter` | Свойства для чтения |

Как выглядит пейджер:

- Под таблицей выводится текст «Показано 21–40 из 95». Номера страниц и стрелки появляются, только если страниц больше одной.
- Для пейджера нужно общее число записей. Без `withTotal()` или при общем числе 0 пейджер не выводится.
- Окно вокруг текущей страницы по умолчанию 5 страниц. Меняется в конфиге: `page_render.pagination.window` (см. [Конфигурация](configuration.md)).
- Ссылки сохраняют роут, его параметры и остальные query-параметры (например, фильтры `filter[status]=…`). Первая страница убирает параметр из URL.
- Внутри `Page::turboFrame()` ссылки пагинации и сортировки остаются во фрейме, см. [Вкладки и Turbo](tabs-and-turbo.md).

### Несколько таблиц на странице { #several-tables }

У каждой таблицы свои параметры страницы и сортировки, иначе сортировка одной таблицы сломает другую.

```php
$users = $paginator->paginate(
    $userRepository->createQueryBuilder('u'),
    Pagination::fromRequest($request, 10, 'users_page'),
    Sort::fromRequest($request, ['name' => 'u.name'], parameter: 'users_sort', directionParameter: 'users_direction'),
);
$logs = $paginator->paginate(
    $logRepository->createQueryBuilder('l'),
    Pagination::fromRequest($request, 10, 'logs_page'),
    Sort::fromRequest($request, ['at' => 'l.at'], default: 'at', direction: Sort::DESC, parameter: 'logs_sort', directionParameter: 'logs_direction'),
);

return Page::create('Обзор')->add(
    TableBlock::fromResult($users)->id('users')->title('Пользователи')->column('Имя', 'name')->sortable(),
    TableBlock::fromResult($logs)->id('logs')->title('Журнал')->column('Время', 'at', Format::date())->sortable(),
);
```

Ссылка сортировки одной таблицы сбрасывает только её параметр страницы, а параметры другой таблицы остаются.

## PaginatedResult { #paginated-result }

`PageRender\Pagination\PaginatedResult` это одна страница данных вместе с пагинацией и сортировкой.
Его возвращает `DoctrinePaginator`, а в `TableBlock::fromResult()` он превращается в готовую таблицу.

```php
new PaginatedResult($items, $pagination->withTotal($total), $sort);
```

- Пагинация в нём **обязана** иметь общее число записей, иначе `InvalidArgumentException`.
- `$result->items`: список записей страницы; `$result->pagination`; `$result->sort`.
- Реализует `IteratorAggregate` и `Countable`. `count($result)` это число записей на странице, `$result->getTotal()` это общее число.

## DoctrinePaginator { #doctrine-paginator }

`PageRender\Bridge\Doctrine\DoctrinePaginator` постранично читает `QueryBuilder`. Нужен `doctrine/orm`. Сервис доступен для автовайринга.

```php
public function paginate(QueryBuilder $queryBuilder, Pagination $pagination, ?Sort $sort = null, bool $fetchJoinCollection = true): PaginatedResult
```

Что он делает:

1. Копирует `QueryBuilder`: исходный не меняется.
2. Если у `Sort` выбрано поле, подставляет его выражение вместо `ORDER BY` запроса. Без выбранного поля `ORDER BY` остаётся вашим.
3. Считает записи и обрезает страницу до последней: страница за пределами списка показывает последнюю.
4. Читает текущую страницу.

Параметр `$fetchJoinCollection`:

- `true` (по умолчанию): запрос делает `fetch join` коллекции (`->addSelect('t')->leftJoin('u.tags', 't')`). Подсчёт и лимит работают правильно, но запрос медленнее.
- `false`: запрос без коллекций. Быстрее.

Репозиторий отвечает только за фильтрацию:

```php
final class AdminRepository extends ServiceEntityRepository
{
    /**
     * Сортировку и пагинацию добавит DoctrinePaginator.
     */
    public function createListQueryBuilder(?AdminStatus $status): QueryBuilder
    {
        $qb = $this->createQueryBuilder('a')->orderBy('a.id', 'DESC');
        if (null !== $status) {
            $qb->andWhere('a.status = :status')->setParameter('status', $status);
        }

        return $qb;
    }
}
```

!!! note "Без doctrine/orm"
    Без пакета `doctrine/orm` создание `DoctrinePaginator` даёт `LogicException` с подсказкой, что установить.
    Остальные части бандла работают без Doctrine.

## Без Doctrine { #without-doctrine }

`TableBlock` ничего не знает о Doctrine. Вам нужны три шага: прочитать `Pagination` и `Sort`, узнать общее число записей и выбрать страницу.

```php
$sort = Sort::fromRequest($request, ['name', 'email'], default: 'name');
$pagination = Pagination::fromRequest($request, perPage: 25);

$all = $this->loadAll();                              // массивы, DBAL, API, что угодно
if ($sort->isSorted()) {
    usort($all, static fn (array $a, array $b): int => $a[$sort->field] <=> $b[$sort->field]);
    if ($sort->isDescending()) {
        $all = array_reverse($all);
    }
}

$pagination = $pagination->withTotal(\count($all));   // сначала total, потом offset
$rows = \array_slice($all, $pagination->getOffset(), $pagination->perPage);

return Page::create('Клиенты')->add(
    TableBlock::create($rows)
        ->pagination($pagination)
        ->sort($sort)
        ->column('Имя', 'name')->sortable()
        ->column('Email', 'email')->sortable(),
);
```

Те же данные можно упаковать в `PaginatedResult` и вызвать `TableBlock::fromResult()`:

```php
TableBlock::fromResult(new PaginatedResult($rows, $pagination, $sort));
```

!!! warning "Сначала withTotal(), потом getOffset()"
    `withTotal()` обрезает страницу до последней. Если посчитать смещение до этого, на «слишком далёкой» странице вы
    запросите пустой срез, а таблица покажет последнюю страницу без данных. Всегда считайте `getOffset()` у объекта,
    вернувшегося из `withTotal()`.

Для SQL подставляйте `$sort->expression`: он берётся только из вашего allow-list, поэтому безопасен:

```php
$order = $sort->isSorted() ? \sprintf(' ORDER BY %s %s', $sort->expression, strtoupper($sort->direction)) : '';
$rows = $connection->fetchAllAssociative('SELECT id, name, email FROM clients'.$order.' LIMIT :limit OFFSET :offset', [
    'limit' => $pagination->perPage,
    'offset' => $pagination->getOffset(),
]);
```

Значения из запроса (`$request->query`) в SQL подставлять нельзя, только `$sort->expression` и `$sort->direction`.

## Полный пример { #full-example }

```php
#[Route('/admin/orders', name: 'app_order_index', methods: ['GET'])]
public function index(Request $request, OrderRepository $orders, DoctrinePaginator $paginator): Page
{
    $result = $paginator->paginate(
        $orders->createListQueryBuilder(),
        Pagination::fromRequest($request, perPage: 20, perPageParameter: 'per_page'),
        Sort::fromRequest($request, ['number' => 'o.number', 'total' => 'o.total', 'createdAt' => 'o.createdAt'], default: 'createdAt', direction: Sort::DESC),
    );

    return Page::create('Заказы')
        ->activeMenu('orders')
        ->breadcrumb('Заказы')
        ->actions(Action::create('app_order_new'))
        ->add(
            TableBlock::fromResult($result)
                ->id('orders')
                ->title('Заказы')
                ->showTotal()
                ->emptyMessage('Заказов пока нет')
                ->column('Номер', 'number')->sortable()
                ->column('Клиент', 'customer.name', Format::route('app_customer_show', ['id' => Row::path('customer.id')]))
                ->column('Статус', 'status', Format::badge(['paid' => Variant::Success, 'new' => Variant::Info]))
                ->column('Сумма', 'total', Format::number(2, suffix: "\u{00A0}₽"))->sortable()->align('right')->nowrap()
                ->column('Создан', 'createdAt', Format::date('d.m.Y H:i'))->sortable()->nowrap()
                ->rowLink(Action::show('app_order_show', ['id' => Row::path('id')]))
                ->rowActions(
                    Action::edit('app_order_edit', ['id' => Row::path('id')]),
                    Action::delete('app_order_delete', ['id' => Row::path('id')])->visibleIf(static fn (Order $o): bool => $o->isDeletable()),
                ),
        );
}
```

Фильтр над таблицей описан в разделе [Формы](forms.md), а построчный разбор готового списка лежит в [Примере CRUD](example-crud.md).

## Типичные ошибки { #pitfalls }

- **Сортировка «не работает».** Блок ничего не сортирует сам. Передайте `Sort` в источник данных (`DoctrinePaginator` делает это сам).
- **Поле сортировки не из allow-list.** `LogicException` при рендеринге. Ключ в `Sort::fromRequest()` и аргумент `sortable()` должны совпадать.
- **`sortable()` у колонки с замыканием.** Укажите поле явно: `->sortable('author')`.
- **Пейджера нет.** У `Pagination` не задано общее число (`withTotal()`), записей 0 или страница одна (тогда выводится только текст «Показано …»).
- **Две таблицы мешают друг другу.** Дайте им разные параметры страницы и сортировки, а блокам разные `id`.
- **Опечатка в пути колонки.** `UnreadablePathException` с именем колонки и путём. Это сделано намеренно, чтобы пустые ячейки не скрывали баги.
- **Объект без строкового представления в ячейке.** `UnrenderableValueException`: добавьте форматтер или путь к скалярному значению.
- **`Row::path()` возвращает `null`.** Действие скрыто в этой строке. Проверьте путь и данные.
- **Таблица внутри формы.** POST-действия строк рендерятся отдельными формами, вложенные формы недопустимы.
- **`showTotal()` ничего не показывает.** Строки это генератор, а пагинации нет. Передайте `Pagination` с общим числом или массив.

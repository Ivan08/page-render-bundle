# Формы

Бандл не заменяет формы Symfony, а показывает их. Вы создаёте обычный `FormType`, обрабатываете запрос в контроллере
и передаёте форму в блок. Блок рисует карточку с полями, ошибками и кнопками.

Что нужно для форм: пакет `symfony/form` (и `symfony/validator` для проверок). Без `symfony/form` использование формы-блоков даёт
`LogicException` с подсказкой.

Есть три блока:

| Блок | Для чего |
|---|---|
| `FormBlock::create($form)` | обычная форма: создание и редактирование |
| `FormBlock::filter($form)` | компактный GET-фильтр над таблицей |
| `TabbedFormBlock::create($form)` | длинная форма, разбитая на вкладки |

## Обычная форма { #form-block }

### Контроллер { #controller }

```php
use App\Form\UserType;
use PageRender\Action\Action;
use PageRender\Block\FormBlock;
use PageRender\Page\Page;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[Route('/admin/users/{id}/edit', name: 'app_user_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
public function edit(Request $request, User $user, EntityManagerInterface $em): Page|RedirectResponse
{
    $form = $this->createForm(UserType::class, $user);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        $em->flush();
        $this->addFlash('success', 'Изменения сохранены.');

        return $this->redirectToRoute('app_user_show', ['id' => $user->getId()], Response::HTTP_SEE_OTHER);
    }

    return Page::create('Редактирование пользователя')
        ->breadcrumb('Пользователи', 'app_user_index')
        ->breadcrumb('Редактирование')
        ->add(
            FormBlock::create($form)
                ->title('Профиль')
                ->submit('Сохранить')
                ->cancel(Action::cancel('app_user_show', ['id' => $user->getId()]))
                ->secondary(Action::delete('app_user_delete', ['id' => $user->getId()])),
        );
}
```

Что важно:

- Передавайте в блок **корневую форму** (`FormInterface`) или её корневое представление (`FormView`). Дочернее поле даёт `InvalidArgumentException`.
- Невалидная отправленная форма автоматически получает ответ **422**. Редирект после успеха возвращайте кодом 303 (`Response::HTTP_SEE_OTHER`): так делает Turbo.
- Действие формы (`action`) берётся из `FormType`. Если его нет, используется текущий URL. Это важно для форм внутри ленивых вкладок Turbo: адрес документа там чужой.
- Метод (`GET`/`POST`) берётся из формы.

### Методы FormBlock { #form-block-methods }

Эти методы общие у `FormBlock` и `TabbedFormBlock`:

| Метод | Что делает |
|---|---|
| `title($title)` | Заголовок карточки |
| `description($description)` | Текст под заголовком |
| `submit(string|TranslatableInterface|null $label = null, Variant $variant = Variant::Primary)` | Кнопка отправки. Без подписи «Сохранить» («Применить» у фильтра) |
| `noSubmit()` | Убирает кнопку отправки, если в форме свои `SubmitType` |
| `cancel(?Action $action)` | Ссылка «Отмена» рядом с кнопкой отправки |
| `secondary(Action|Dropdown ...$actions)` | Дополнительные действия слева в подвале, например «Удалить» |
| `reset(Action|string|bool|null $reset = true)` | Ссылка «Сбросить»: `true` значит текущий URL без параметров формы; строка это URL; `Action` это действие; `false` и `null` убирают ссылку |
| `getFormView()` | Представление, которое рисуется. Создаётся один раз |
| `getForm()` | Форма, переданная в `create()`, или `null`, если блок создан из `FormView` |
| `id()`, `cssClass()` | Общие методы блоков |

Только у `FormBlock`:

| Метод | Что делает |
|---|---|
| `FormBlock::create(FormInterface|FormView $form)` | Обычная форма в карточке |
| `FormBlock::filter(FormInterface|FormView $form, string|array $pageParameter = 'page')` | Фильтр, см. [Фильтры](#filter) |
| `rows(Row|Field|string ...$rows)` | Явная раскладка. Можно вызывать несколько раз |
| `field(Field|string $field, ?Field $config = null)` | Настраивает вывод поля, не меняя раскладку |

Подвал формы собирается так:

1. Слева: `secondary()`.
2. Справа: `reset()`, `cancel()`, кнопка отправки.

`reset()` это ссылка, а не `type="reset"`: кнопка сброса вернула бы только что отправленные значения.

POST-действия в подвале, например `Action::delete()`, рендерятся так, чтобы формы не вкладывались друг в друга.
Кнопка внутри формы получает атрибут `form="…"`, а отдельная скрытая форма с CSRF-токеном выводится **после** закрывающего `</form>`.

### Раскладка: rows, Row, Field, Width { #layout }

Без `rows()` каждое видимое поле выводится отдельной строкой в порядке `FormType`. Скрытые поля (`HiddenType`) выводятся в конце.
С `rows()` сначала идут ваши строки, потом всё, что не размещено.

```php
use PageRender\Form\Field;
use PageRender\Form\Row;
use PageRender\Form\Width;

FormBlock::create($form)->rows(
    Row::create('firstName', 'lastName'),                                        // две половинки
    Row::create(Field::create('city')->width(Width::TwoThirds), 'zip'),          // 2/3 + 1/3
    'email',                                                                     // одно поле во всю ширину
    Field::create('bio')->widget('code')->help('Поддерживается Markdown'),
);
```

**Row.** Строка полей рядом друг с другом. На телефоне поля идут друг под другом.

| Метод | Что делает |
|---|---|
| `Row::create(Field|string ...$fields)` | Создаёт строку. Строка в аргументах это имя поля. Вызов без полей даёт `InvalidArgumentException` |
| `Row::of(Row|Field|string $row)` | Приводит элемент раскладки к `Row` |
| `attr(array $attr)` | Атрибуты элемента строки, например `['data-controller' => 'price']`. `class` дописывается |

Везде, где принимаются строки раскладки (`rows()`, `header()`, `Tab::rows()`, `VerticalTab::rows()`), имя поля или `Field`
это сокращение для строки из одного поля.

**Field.** Настройка вывода одного поля.

| Метод | Что делает |
|---|---|
| `Field::create(string $name)` | Поле по имени из `FormType`. `address.city` указывает на дочернее поле составного поля |
| `widget(?string $widget)` | Виджет: `switch`, `code`, `choice_buttons`, `collection`, ваш из конфига. `null` и `auto` это обычный `form_row()` |
| `label(string|TranslatableInterface|false|null $label)` | Подпись. `false` скрывает подпись, `null` оставляет подпись из `FormType` |
| `help(string|TranslatableInterface|null $help)` | Подсказка под полем вместо `help` из `FormType` |
| `width(?Width $width)` | Ширина в строке |
| `template(?string $template)` | Свой шаблон поля. Побеждает `widget()` |
| `attr(array $attr)` | Атрибуты виджета. `class` **дописывается** к классам `FormType`, остальные ключи заменяются, `null` и `false` убирают атрибут |
| `rowAttr(array $attr)` | Атрибуты элемента-обёртки поля (подпись, виджет, подсказка, ошибки). `class` дописывается |

Имя поля проверяется: буквы, цифры, `_`, `-`, `:`; части вложенного пути через точку. Иначе `InvalidArgumentException`.
Подписи и подсказки: строка выводится как есть, `TranslatableInterface` переводится.

**Width.** Ширина поля в строке из 12 колонок. На экранах меньше средних все поля занимают всю ширину.

| Значение | Колонок из 12 |
|---|---|
| `Width::Full` | 12 |
| `Width::ThreeQuarters` | 9 |
| `Width::TwoThirds` | 8 |
| `Width::Half` | 6 |
| `Width::Third` | 4 |
| `Width::Quarter` | 3 |

Поля без ширины делят **оставшиеся** колонки поровну:

- два поля без ширины: две половины;
- три поля: три трети;
- поле `TwoThirds` и поле без ширины: 2/3 и 1/3.

**Настройка без раскладки: `field()`.** Если порядок вас устраивает, но поле нужно настроить:

```php
FormBlock::create($form)
    ->field('body', Field::create('body')->widget('code')->attr(['rows' => 20]))
    ->field('active', Field::create('active')->widget('switch'));
```

`field()` не размещает поле. С `rows()` настройка применяется там, где поле названо строкой. Поле, настроенное через `field()`, но
нигде не размещённое, выводится после строк.

!!! warning "Поле можно разместить один раз"
    Имя поля, которого нет в форме, неизвестный виджет, поле в двух местах и поле вместе с его дочерним полем вызывают
    `InvalidArgumentException` при рендеринге. Сообщение называет место и перечисляет доступные поля.
    Один `Field` с настройкой нельзя задать и в `Row`, и в `field()` одновременно.

Вложенные поля (`address.city`) требуют явной раскладки. Без `rows()` каждое поле верхнего уровня выводится целиком,
и дочернее поле оказалось бы размещено дважды:

```php
FormBlock::create($form)
    ->rows('name', Row::create('address.street', 'address.city'))
    ->field('address.city', Field::create('address.city')->label('Город'));
```

### Что выводится кроме полей { #form-extras }

- **Корневые ошибки формы** (в том числе неверный CSRF-токен, лишние поля) выводятся красным блоком над формой с заголовком «Форма содержит ошибки».
- **Размещённые поля** выводятся в вашем порядке. Всё остальное, включая скрытые поля и токен формы, выводит `form_rest()` в конце.
- **Тема форм** (см. [Поведение темы форм](#form-theme)) применяется только к формам бандла.

## Вкладки в форме: TabbedFormBlock { #tabbed-form }

Для длинных форм: поля делятся по вкладкам, над вкладками можно оставить строки, которые видны всегда.

```php
use PageRender\Action\Action;
use PageRender\Action\Icon;
use PageRender\Block\TabbedFormBlock;
use PageRender\Form\LinkTab;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use PageRender\Form\VerticalTab;

TabbedFormBlock::create($form)
    ->id('post_form')
    ->title('Статья')
    ->header(Row::create('title', 'status'))
    ->tab(
        Tab::create('main', 'Основное')->icon(Icon::Edit)->rows('slug', 'body', Row::create('publishedAt', 'author')),
        Tab::create('i18n', 'Переводы')->tabs(
            VerticalTab::create('ru', 'Русский')->rows('titleRu', 'bodyRu'),
            VerticalTab::create('en', 'English')->rows('titleEn', 'bodyEn'),
        ),
        TemplateTab::create('preview', 'Превью', 'admin/post/_preview.html.twig', ['post' => $post]),
        LinkTab::create('history', 'История', Action::link('История', 'app_post_history', ['id' => $post->getId()])),
    )
    ->active('main')
    ->cancel(Action::cancel('app_post_index'));
```

### Методы TabbedFormBlock { #tabbed-form-methods }

Кроме общих методов (`title`, `description`, `submit`, `noSubmit`, `cancel`, `secondary`, `reset`):

| Метод | Что делает |
|---|---|
| `TabbedFormBlock::create(FormInterface|FormView $form)` | Создаёт форму с вкладками |
| `header(Row|Field|string ...$rows)` | Строки над вкладками, всегда видны |
| `tab(Tab|LinkTab|TemplateTab ...$tabs)` | Добавляет вкладки. Повтор id даёт `InvalidArgumentException` |
| `active(?string $tabId)` | Вкладка, открытая по умолчанию. Это должна быть вкладка с панелью, не `LinkTab` |
| `syncHash(bool $sync = true)` | Хранить выбранную вкладку в `#tab=…` адреса. По умолчанию включено. Несколько групп вкладок на странице хранят свои записи через запятую |

### Виды вкладок { #tab-types }

У всех вкладок есть `id` (буква, затем буквы, цифры, `_`, `-`), подпись и необязательная иконка `icon(Icon|string|null)`.
Id используется в DOM и в хэше адреса, поэтому он уникален в группе.

| Класс | Что это | Особенности |
|---|---|---|
| `Tab::create($id, $label)` | Вкладка со строками | `rows(...)` **или** `tabs(...)`, но не вместе: иначе `LogicException` |
| `VerticalTab::create($id, $label)` | Вертикальная подвкладка внутри `Tab` | `rows(...)`. Id уникален среди подвкладок одной вкладки |
| `LinkTab::create($id, $label, Action|string $link)` | Вкладка-ссылка на другую страницу | Только GET-действие или безопасный URL. Скрытое действие скрывает вкладку. Используется подпись вкладки |
| `TemplateTab::create($id, $label, $template, $vars = [])` | Вкладка, чья панель рисуется вашим шаблоном | См. ниже |

`LinkTab` не переключается скриптом: это обычная ссылка с `role="tab"`. POST-действие или опасный URL (`javascript:`) дают
`InvalidArgumentException` при создании.

**TemplateTab.** Шаблон подключается без контекста вызывающего и получает:

- переменные страницы (`Page::with()`);
- переменные вкладки (`$vars`);
- `form`: корневой `FormView` с применённой темой бандла;
- `block`: `TabbedFormBlock`;
- `page` и `page_render`.

Имена `page`, `block`, `page_render`, `layout`, `app`, `_self`, `_context`, `_charset` и `form` зарезервированы: в `$vars` они дают `InvalidArgumentException`.

```twig
{# templates/admin/post/_preview.html.twig #}
<h3>{{ post.title }}</h3>
<p>{{ post.excerpt }}</p>
{{ form_row(form.notes) }}
```

Поля, которые шаблон вывел сам (`form_row(form.notes)`), в конце формы второй раз не выводятся, а их ошибки помечают эту вкладку.
Не вкладывайте в такой шаблон свои `<form>`.

### Ошибки и вкладки { #errors-and-tabs }

После отправки невалидной формы сервер сам выбирает вкладку:

1. Первая вкладка с ошибками (в том числе вложенная вертикальная).
2. Иначе вкладка из `active()`.
3. Иначе первая.

Вкладка с ошибками помечается атрибутом `data-pr-tab-error`, красной точкой и скрытым текстом «Есть ошибки» для скринридера.
Хэш адреса (`#tab=…`) не мешает: на странице с ошибками открывается вкладка с ошибкой.

- Поле, которое **не размещено** ни в одной вкладке, выводится после вкладок. Его ошибка не пометит вкладку, а общий блок ошибок над формой всё равно появится. Размещайте все поля.
- Вкладка с вертикальными подвкладками помечается, если ошибка есть в любой из них.
- Подпись списка вкладок для скринридера берётся из заголовка блока (`title()`), иначе это «Вкладки».
- Выбранная вкладка хранится в `#tab=main`; вложенные группы в `#tab=внешняя/внутренняя`. Если на странице несколько групп вкладок
  (форма с вкладками и `TabsBlock`, две формы), каждая пишет свою запись через запятую: `#tab=main,orders`. Id вкладок в таких группах должны различаться.
  Поведение хэша: [Вкладки и Turbo](tabs-and-turbo.md#hash).

## Фильтры { #filter }

`FormBlock::filter()` рисует компактную форму над таблицей: поля в одной сетке, кнопки «Применить» и «Сбросить».
Карточка сворачивается (`<details>`) и открыта, если есть заполненные фильтры или ошибки. В заголовке выводится счётчик активных фильтров.

```php
$filter = $this->createForm(UserFilterType::class);
$filter->handleRequest($request);
$status = $filter->isSubmitted() && $filter->isValid() ? $filter->get('status')->getData() : null;

$result = $paginator->paginate(
    $users->createListQueryBuilder($status),
    Pagination::fromRequest($request),
    Sort::fromRequest($request, ['email' => 'u.email'], default: 'email'),
);

return Page::create('Пользователи')->add(
    FormBlock::filter($filter)->title('Фильтр'),
    TableBlock::fromResult($result)->id('users')->column('Email', 'email')->sortable(),
);
```

### Требования к форме-фильтру { #filter-requirements }

```php
final class UserFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('status', EnumType::class, [
            'class' => UserStatus::class,
            'label' => 'Статус',
            'required' => false,
            'placeholder' => 'Все',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['method' => 'GET', 'csrf_protection' => false]);
    }

    public function getBlockPrefix(): string
    {
        return 'filter';
    }
}
```

Требования:

1. **Метод GET** и `csrf_protection => false`. Фильтр не меняет данные, а адрес с фильтром должен открываться по ссылке.
2. **У формы есть имя** (`getBlockPrefix()` возвращает `'filter'`, или `createNamed('filter', …)`). Параметры приходят как `filter[status]=…`.
3. Если имя пустое (`''`, адреса вида `?q=лампа`), нужна опция `'allow_extra_fields' => true`. GET-форма без имени отправляет **всю** строку запроса, включая `page`, `sort`, `direction`.
   Без опции форма станет невалидной («Эта форма не должна содержать дополнительных полей», код 422) на каждой странице и при каждой сортировке.
   `FormBlock::filter()` проверяет `FormInterface` и бросает `InvalidArgumentException`; для `FormView` проверить нельзя, ответственность на вас.
4. Поля обычно необязательные: `'required' => false`.
5. Данные фильтра читаются только у отправленной и валидной формы: `isSubmitted() && isValid()`.

### Поведение фильтра { #filter-behaviour }

| Что | Как работает |
|---|---|
| «Применить» | Отправляет GET. Остальные параметры адреса (сортировка и др.) сохраняются скрытыми полями. Параметр страницы не сохраняется: после смены фильтра выводится первая страница |
| «Сбросить» | Ссылка на текущий URL без параметров формы и без параметров страницы. Остальные параметры остаются. Настраивается через `reset()` |
| Параметр страницы | По умолчанию `page`. Если у таблицы другой параметр: `FormBlock::filter($form, 'users_page')`. Несколько таблиц: `FormBlock::filter($form, ['users_page', 'logs_page'])` |
| Счётчик | Число верхнеуровневых полей с непустым значением. Диапазоны и составные поля считаются, если непусто хотя бы одно вложенное. Скрытые поля и кнопки не считаются |
| Развёрнутость | Открыт, если есть активные фильтры, ошибки или форма невалидна |
| Заголовок | «Фильтр» по умолчанию; меняется `title()` |

Фильтр работает и внутри Turbo-фрейма: форма и ссылка сброса получают `data-turbo-frame` и перезагружают только фрейм.

## Встроенные виджеты { #widgets }

Виджет включается методом `Field::widget()`. Бандл проверяет, подходит ли виджет полю, и при несовпадении бросает
`InvalidArgumentException` с объяснением.

| Виджет | Подходящее поле | Что делает |
|---|---|---|
| `switch` | `CheckboxType` | Доступный переключатель (`<input type="checkbox" role="switch">`). Подпись идёт после него |
| `code` | поле с одним значением, например `TextareaType` | Моноширинное поле без проверки орфографии и автоисправления. Высота: `Field::attr(['rows' => 20])`, по умолчанию 12 |
| `choice_buttons` | `ChoiceType` или `EnumType` с `'expanded' => true` | Группа кнопок-переключателей вместо списка радио или флажков |
| `collection` | `CollectionType` | Список элементов с кнопками «Добавить» и «Удалить» |

```php
FormBlock::create($form)->rows(
    Field::create('active')->widget('switch')->help('Показывать на сайте'),
    Field::create('template')->widget('code')->attr(['rows' => 16]),
    Field::create('status')->widget('choice_buttons'),
    Field::create('tags')->widget('collection'),
);
```

Форм-типы для этих виджетов:

```php
$builder
    ->add('active', CheckboxType::class, ['required' => false])
    ->add('template', TextareaType::class, ['required' => false])
    ->add('status', EnumType::class, ['class' => Status::class, 'expanded' => true])
    ->add('tags', CollectionType::class, ['entry_type' => TextType::class, 'allow_add' => true, 'allow_delete' => true]);
```

Подробности:

- **`choice_buttons`.** Каждый вариант остаётся настоящим `<input>` (скрыт визуально, но доступен с клавиатуры). Для множественного выбора из 5 и более вариантов появляются кнопки «Выбрать все» и «Снять все».
  Они есть и у обычных списков флажков из 5 и более вариантов. В своём шаблоне их можно отключить: `form_row(field, {pr_check_all: false})`.
- **`collection`.** Элементы добавляются по prototype. Кнопка «Добавить» появляется у коллекции с `allow_add`, кнопка «Удалить» у элементов при `allow_delete`.
  Виджет `collection` нужен, чтобы применить ту же разметку к коллекции только для чтения. Для вложенных коллекций задайте разные `prototype_name`, например `__item__`.
- **Нужен `page-render.js`.** Добавление и удаление элементов, переключение вкладок и кнопки «Выбрать все» работают через него.

### Свои виджеты { #custom-widgets }

Свой виджет регистрируется в конфиге и подключается тем же методом:

```yaml
# config/packages/page_render.yaml
page_render:
    form:
        widgets:
            editorjs:
                template: 'admin/widgets/editorjs.html.twig'
                scripts: ['js/editorjs.js']
```

```php
Field::create('body')->widget('editorjs');
```

Скрипты и стили виджета подключаются только на страницы, где виджет используется. Для одного поля без регистрации есть
`Field::template('admin/form/_x.html.twig')`. Какие переменные получает шаблон виджета и как его написать, описано на странице [Свои блоки, форматтеры, виджеты](extending.md).

## Поведение темы форм { #form-theme }

Формы блоков рисуются темой `page_render.form_theme` (по умолчанию `@PageRender/form/theme.html.twig`). Она подключается поверх
глобальных тем из `twig.form_themes`, поэтому ваши собственные блоки для `FormType` продолжают работать. Что она делает:

- **Классы дописываются.** Классы темы добавляются к `attr.class` из `FormType`, а не заменяют их. Ваш `js-hook` останется на месте.
- **Подписи.** Обязательные поля получают маркер. У составных полей (вложенные формы, раскрытые списки, даты селектами) вместо подписи `<fieldset>` и `<legend>`.
- **Подсказки и ошибки.** У них есть `id`, а поле связано с ними через `aria-describedby` и `aria-invalid`.
- **Флажки и радио.** Сначала элемент, затем подпись, подпись выводится один раз.
- **Раскрытые списки** (`expanded`). Список радио или флажков. При 5 и более флажках появляются кнопки «Выбрать все» и «Снять все».
- **Коллекции** с `allow_add` и `allow_delete` получают разметку с кнопками, которую обрабатывает `page-render.js`.
- **Деньги и проценты.** Валюта и знак `%` выводятся рядом с полем ввода.
- **Даты и время** в виде нескольких полей выводятся в одну строку.
- **Кнопки `FormType`.** `SubmitType` стилизуется как главная кнопка, остальные как вторичные.
- **Остальное.** Любой блок, которого тема не определяет, работает как в `form_div_layout.html.twig`.

Чтобы изменить вёрстку отдельных блоков формы, переопределите шаблон `form/theme.html.twig` в приложении:
[Свои шаблоны и оформление](customization.md). Общая настройка тем: [Темы](themes.md).

## Типичные ошибки { #pitfalls }

- **`Unknown form field "x"`.** Имя в `rows()` не совпадает с полем `FormType`. Сообщение содержит список доступных полей. Поля, добавленные условно, могут отсутствовать.
- **`Form field is placed twice`.** Поле указано в двух строках или в строке и в родительском составном поле.
- **Фильтр без имени сломан.** Дайте форме имя или `allow_extra_fields: true`, см. [Требования](#filter-requirements).
- **После ошибки нет подсветки вкладки.** Поле не размещено в вкладках. Разместите его.
- **Две кнопки отправки.** Если в `FormType` уже есть `SubmitType`, вызовите `noSubmit()`.
- **Вложенные формы.** Не вставляйте `<form>` в `TemplateTab` и не оборачивайте блок формы в свою форму. POST-действия подвала уже выводятся отдельными формами.
- **`Widget "switch" … needs a CheckboxType field`.** Виджет не подходит полю. Проверьте тип поля и опцию `expanded` у `choice_buttons`.
- **Подпись с HTML.** Подписи и подсказки выводятся как текст, HTML в них экранируется.

# Установка и первая страница

## Требования

- PHP 8.4 или новее.
- Symfony 7.4 или 8.x.
- Twig 3.21 или новее.
- Включённые `framework.assets` и `framework.translator`. В Symfony они включены по умолчанию.
  Если что-то из этого выключено, контейнер не соберётся, а ошибка подскажет, что включить.

## Установка

```bash
composer require ivan08/page-render-bundle
```

!!! note "Пакета нет на Packagist"
    Если пакет ещё не опубликован на Packagist и `composer require` его не находит, подключите репозиторий GitHub напрямую:

    ```json
    {
        "repositories": [{ "type": "vcs", "url": "https://github.com/Ivan08/page-render-bundle" }],
        "require": { "ivan08/page-render-bundle": "^1.0" }
    }
    ```

Бандл регистрируется в `config/bundles.php`. Symfony Flex без рецепта этого не делает, поэтому добавьте строку вручную:

```php
// config/bundles.php
return [
    // ...
    PageRender\PageRenderBundle::class => ['all' => true],
];
```

Опубликуйте ассеты бандла:

```bash
php bin/console assets:install
```

Команда создаёт `public/bundles/pagerender/` с готовым CSS тем, шрифтами, `page-render.js` и `theme-head.js`.
В стандартном проекте Symfony она уже входит в `auto-scripts` в `composer.json` и выполняется после `composer install` и `composer update`.

!!! warning "Страница открылась без оформления"
    Чаще всего не выполнен `assets:install`: файлы `public/bundles/pagerender/themes/*.css` не найдены, и браузер отвечает 404.

### Необязательные пакеты

Часть возможностей работает только с дополнительными пакетами. Если пакета нет, а возможность используется,
бандл бросает `LogicException` с подсказкой, что установить.

| Пакет | Что даёт |
|---|---|
| `symfony/form` | `FormBlock`, `TabbedFormBlock`, виджеты |
| `symfony/security-csrf` (+ `framework.csrf_protection`) | CSRF-токены POST-действий (удаление и т.п.) |
| `symfony/security-bundle` | `grantedIf()` у действий, колонок, полей и вкладок; `page_render_is_granted()`; атрибут `#[IsCsrfTokenValid]` |
| `doctrine/orm` | `PageRender\Bridge\Doctrine\DoctrinePaginator` |

Для проверки полей формы понадобится ещё `symfony/validator`: он нужен самому Symfony, а не бандлу.

## Конфигурация

Бандл работает без настройки: тема Rose UI, стиль «Лепесток», автоматическая светлая или тёмная схема.
Чтобы поменять тему или другие параметры, создайте файл конфигурации:

```yaml
# config/packages/page_render.yaml
page_render:
    theme: rose        # rose | tailadmin | tailwind
```

Все опции описаны на странице [Конфигурация](configuration.md), выбор темы на странице [Темы](themes.md).

## Первая страница: таблица

Контроллер собирает страницу и возвращает объект `Page`. Листенер `kernel.view` превращает его в `Response`,
отдельный Twig-шаблон не нужен.

```php
<?php
// src/Controller/Admin/UserListController.php

declare(strict_types=1);

namespace App\Controller\Admin;

use PageRender\Action\Variant;
use PageRender\Block\TableBlock;
use PageRender\Formatter\Format;
use PageRender\Page\Page;
use Symfony\Component\Routing\Attribute\Route;

final class UserListController
{
    #[Route('/admin/users', name: 'app_user_index')]
    public function __invoke(): Page
    {
        $users = [
            ['id' => 1, 'name' => 'Анна Смирнова', 'email' => 'anna@example.com', 'status' => 'active', 'createdAt' => new \DateTimeImmutable('2026-01-15')],
            ['id' => 2, 'name' => 'Борис Иванов', 'email' => 'boris@example.com', 'status' => 'blocked', 'createdAt' => new \DateTimeImmutable('2026-02-03')],
        ];

        return Page::create('Пользователи')
            ->breadcrumb('Пользователи')
            ->add(
                TableBlock::create($users)
                    ->column('Имя', 'name')
                    ->column('Email', 'email', Format::email())
                    ->column('Статус', 'status', Format::badge(
                        ['active' => Variant::Success, 'blocked' => Variant::Danger],
                        ['active' => 'Активен', 'blocked' => 'Заблокирован'],
                    ))
                    ->column('Создан', 'createdAt', Format::date('d.m.Y')),
            );
    }
}
```

Откройте `/admin/users`. Вы увидите хлебные крошки, заголовок страницы и таблицу в карточке.

Что здесь происходит:

- `Page::create('Пользователи')` задаёт заголовок страницы. Метки принимают строку или `TranslatableInterface`.
- `breadcrumb('Пользователи')` без роута добавляет текущую крошку. Корневую крошку можно задать в [конфигурации](configuration.md#breadcrumbs).
- `TableBlock::create($users)` принимает любой `iterable`: массивы, объекты, сущности Doctrine.
- `column(метка, путь, ...форматтеры)`. Путь `'name'` читает ключ массива или свойство объекта (геттер, `isX()`, публичное свойство).
  Вместо пути можно передать `Closure(row)`.
- Форматтеры превращают значение в текст или безопасный HTML. Всё, что они вернули, экранируется.

### Данные из Doctrine

Для настоящих данных замените массив результатом `DoctrinePaginator`. Он считает строки, поджимает страницу к последней
и выбирает данные. Нужен `doctrine/orm`.

```php
use PageRender\Action\Action;
use PageRender\Block\TableBlock;
use PageRender\Bridge\Doctrine\DoctrinePaginator;
use PageRender\Formatter\Format;
use PageRender\Page\Page;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;
use PageRender\Value\Row;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/users', name: 'app_user_index')]
public function __invoke(Request $request, UserRepository $users, DoctrinePaginator $paginator): Page
{
    $result = $paginator->paginate(
        $users->createQueryBuilder('u'),
        Pagination::fromRequest($request, perPage: 20),
        Sort::fromRequest($request, ['name' => 'u.name', 'createdAt' => 'u.createdAt'], default: 'createdAt', direction: Sort::DESC),
    );

    return Page::create('Пользователи')
        ->breadcrumb('Пользователи')
        ->actions(Action::create('app_user_new'))
        ->add(
            TableBlock::fromResult($result)
                ->showTotal()
                ->column('Имя', 'name')->sortable()
                ->column('Создан', 'createdAt', Format::date('d.m.Y'))->sortable()
                ->rowActions(Action::edit('app_user_edit', ['id' => Row::path('id')])),
        );
}
```

Сортировать можно только по полям из allow-list, переданного в `Sort`. Подробности в разделе [Таблицы](tables.md).

## Вторая страница: форма

`FormBlock` рендерит обычную форму Symfony. Сначала сама форма:

```php
<?php
// src/Form/UserType.php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;

final class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Имя', 'constraints' => [new NotBlank()]])
            ->add('email', EmailType::class, ['label' => 'Email', 'help' => 'На этот адрес придёт приглашение.', 'constraints' => [new NotBlank(), new Email()]])
            ->add('active', CheckboxType::class, ['label' => 'Активен', 'required' => false]);
    }
}
```

Затем контроллер. Он ничем не отличается от обычного контроллера с формой, кроме возвращаемого значения:

```php
<?php
// src/Controller/Admin/UserCreateController.php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Form\UserType;
use PageRender\Action\Action;
use PageRender\Block\FormBlock;
use PageRender\Page\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class UserCreateController extends AbstractController
{
    #[Route('/admin/users/new', name: 'app_user_new', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Page|RedirectResponse
    {
        $form = $this->createForm(UserType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // сохраните $form->getData()
            $this->addFlash('success', 'Пользователь создан.');

            return $this->redirectToRoute('app_user_index', status: Response::HTTP_SEE_OTHER);
        }

        // Невалидная отправленная форма автоматически получает ответ 422.
        return Page::create('Новый пользователь')
            ->breadcrumb('Пользователи', 'app_user_index')
            ->breadcrumb('Новый')
            ->actions(Action::back('app_user_index'))
            ->add(
                FormBlock::create($form)
                    ->submit('Создать')
                    ->cancel(Action::cancel('app_user_index')),
            );
    }
}
```

Что важно:

- Без `rows()` поля выводятся друг под другом в порядке формы. Раскладка по строкам и вкладкам описана в разделе [Формы](forms.md).
- `Action::back('route')` и `Action::cancel('route')` берут метку из переводов бандла («Назад», «Отмена»).
- Flash-сообщения (`addFlash`) выводятся над содержимым страницы.
- Ответ 422 нужен Turbo и браузерам, чтобы показать ошибки. Статус выбирается автоматически: сначала `Page::status()`,
  затем 422, если на странице есть отправленная невалидная форма, иначе 200.

Полный CRUD (список с фильтром, просмотр, создание, редактирование, удаление) лежит в
[`examples/Admin`](https://github.com/Ivan08/page-render-bundle/tree/main/examples/Admin) и разобран на странице [Пример CRUD](example-crud.md).

## Layout

Страницы бандла выводятся внутри layout. Шаблон страницы `@PageRender/page.html.twig` наследует layout из опции
`page_render.layout` и заполняет в нём четыре блока: `title`, `stylesheets`, `body` и `javascripts`.

### Layout по умолчанию

Шаблон `@PageRender/layout.html.twig` — минимальный HTML5-документ. В нём:

- ресурсы темы (CSS, шрифты, `theme-head.js`) и атрибуты `<html>`;
- skip-link «Перейти к содержимому»;
- `<main id="main">` и flash-сообщения.

Его хватает для простых админок и для знакомства с бандлом. Меню и шапку приложения он не содержит.

### Свой layout

Укажите свой шаблон в конфиге:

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

Правила для своего layout:

- Layout обязан объявить блоки `title`, `stylesheets`, `body` и `javascripts`. В `stylesheets` и `javascripts` шаблон страницы вызывает
  `parent()`, а скрипт бандла подключается с `defer`.
- `{{ include('@PageRender/components/theme_head.html.twig') }}` ставится в начало `<head>`, до остальных стилей.
  Он выводит то, что включено в `page_render.theme`: `theme-head.js`, шрифты и CSS темы.
- Атрибуты `<html>` берутся из `page_render_config.theme.html_attributes`. Это `data-style` (только Rose UI)
  и `data-theme`, если цветовая схема зафиксирована. Без них стиль `rail` и фиксированная `color_scheme` не действуют.
- Layout получает переменные `page` (объект `Page`, например `page.activeMenu`) и `page_render` (view-модель страницы).
- Если блока с нужным именем в layout нет, `PageRenderer` бросает исключение со списком недостающих блоков.
  Twig в такой ситуации ничего не сообщает, и страница вышла бы пустой.

!!! tip "Каркас приложения для Rose UI"
    Для темы `rose` каркас `.app`/`.sidebar`/`.topbar` описан в [документации Rose UI](https://ivan08.github.io/rose-ui/docs/layout.html).
    Его классы уже есть в готовом CSS темы.

### Блоки layout названы по-другому

Если в вашем layout блоки называются иначе (`content`, `scripts` и т.п.), укажите свой шаблон страницы.
Он наследует ваш layout и подключает содержимое страницы через `@PageRender/_page_content.html.twig`:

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

Свой шаблон можно задать и для одной страницы: `Page::template('admin/special.html.twig')`.
Переменные шаблона страницы: `page`, `page_render` и всё, что добавлено через `Page::with()`.

!!! note "Стили и скрипты страницы"
    `page_render.stylesheets` и `page_render.scripts` содержат ассеты страницы, блоков и виджетов без дублей.
    Скрипт бандла `page-render.js` стоит последним. Пути проходят через `asset()`.

## Что дальше

- [Конфигурация](configuration.md): все опции.
- [Темы](themes.md): другая тема, тёмная схема, свой цвет.
- [Страница и блоки](pages-and-blocks.md): весь набор блоков.
- [Свои шаблоны и оформление](customization.md): переопределение шаблонов бандла.

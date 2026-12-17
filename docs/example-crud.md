# Пример: CRUD администраторов

В каталоге [`examples/Admin`](https://github.com/Ivan08/page-render-bundle/tree/main/examples/Admin) лежит готовый раздел админки:
список с фильтром, сортировкой и пагинацией, просмотр, создание, редактирование и удаление.
Это весь код, который нужен приложению: 5 контроллеров, 2 формы, репозиторий, сущность и enum.

Пример не отдельная демонстрация, а проверяемый код: его целиком запускает тест
`tests/Functional/ExampleAdminCrudTest.php` на реальном ядре Symfony (Doctrine, SecurityBundle, формы, валидатор).
Поэтому код ниже работает ровно так, как написано.

!!! note "Что нужно знать заранее"
    Страница опирается на остальные руководства. Если встретите незнакомую часть, переходите по ссылкам:
    [Страницы и блоки](pages-and-blocks.md), [Таблицы](tables.md), [Формы](forms.md), [Действия](actions.md),
    [Форматтеры](formatters.md).

## Что в примере { #overview }

| Файл | Что делает |
|---|---|
| `Controller/AdminListController.php` | список: фильтр, таблица, сортировка, пагинация |
| `Controller/AdminShowController.php` | просмотр одной записи |
| `Controller/AdminCreateController.php` | создание |
| `Controller/AdminUpdateController.php` | редактирование (и кнопка удаления) |
| `Controller/AdminDeleteController.php` | удаление по POST с проверкой CSRF-токена |
| `Form/AdminType.php` | форма создания и редактирования |
| `Form/AdminFilterType.php` | GET-форма фильтра списка |
| `Repository/AdminRepository.php` | запрос списка |
| `Entity/Admin.php`, `Entity/AdminStatus.php` | сущность и статус |

Роуты:

| Метод | Адрес | Имя | Контроллер |
|---|---|---|---|
| GET | `/admin/admin` | `app_admin_index` | `AdminListController` |
| GET | `/admin/admin/{id}` | `app_admin_show` | `AdminShowController` |
| GET, POST | `/admin/admin/new` | `app_admin_new` | `AdminCreateController` |
| GET, POST | `/admin/admin/{id}/edit` | `app_admin_edit` | `AdminUpdateController` |
| POST | `/admin/admin/{id}/delete` | `app_admin_delete` | `AdminDeleteController` |

Каждый контроллер это класс с одним методом `__invoke()`. Адрес и имя собираются из атрибута класса
`#[Route('/admin/admin', name: 'app_admin_')]` и атрибута метода. У `{id}` стоит `requirements: ['id' => '\d+']`, поэтому
`/admin/admin/new` не путается с просмотром записи.

## Как подключить к своему приложению { #connect }

Пример рассчитан на копирование: скопируйте `examples/Admin` в `src/Admin` вашего приложения (пространство имён `App\Admin`).

**1. Пакеты.** Бандл `ivan08/page-render-bundle` ([Установка](getting-started.md)), а для примера ещё формы, валидатор,
SecurityBundle (пароли и CSRF) и Doctrine ORM:

```bash
composer require symfony/form symfony/validator symfony/security-bundle symfony/security-csrf doctrine/orm doctrine/doctrine-bundle
```

**2. Роуты.** Подключите каталог с контроллерами:

```yaml
# config/routes.yaml
admin:
    resource: ../src/Admin/Controller/
    type: attribute
```

**3. Сервисы.** В стандартном `config/services.yaml` каталог `src/` уже подключён целиком (`App\:`). Исключите сущности:

```yaml
# config/services.yaml
services:
    App\:
        resource: '../src/'
        exclude:
            - '../src/Admin/Entity/'
            - '../src/Kernel.php'
```

**4. Doctrine.** Сущность лежит в `src/Admin/Entity`, а не в `src/Entity`, поэтому её нужно указать в маппинге:

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        mappings:
            Admin:
                type: attribute
                is_bundle: false
                dir: '%kernel.project_dir%/src/Admin/Entity'
                prefix: 'App\Admin\Entity'
```

Затем создайте таблицу миграцией (`doctrine:migrations:diff` и `doctrine:migrations:migrate`).

**5. Безопасность.** `Admin` реализует `UserInterface`, поэтому им можно логиниться. Хеширование паролей и защита раздела:

```yaml
# config/packages/security.yaml
security:
    password_hashers:
        App\Admin\Entity\Admin: auto
    providers:
        admins:
            entity:
                class: App\Admin\Entity\Admin
                property: email
    firewalls:
        main:
            lazy: true
            provider: admins
            # form_login, logout и т. д. настройте под своё приложение
    access_control:
        - { path: ^/admin, roles: ROLE_ADMIN }
```

!!! warning "Пример не проверяет права"
    В самом примере нет ни `#[IsGranted]`, ни `access_control`: это отдельная забота приложения. Без `access_control`
    любой посетитель сможет создавать и удалять администраторов. Подробнее: [Безопасность](security.md#access-control).

**6. Layout.** Бандл рисует страницу в layout из конфигурации. Для начала достаточно встроенного (см. [Установка](getting-started.md)),
а в своём layout подключите меню и используйте `page.activeMenu`.

## Сущность и статус { #entity }

`Admin` обычная Doctrine-сущность без знания о бандле. Начало класса:

```php
<?php

declare(strict_types=1);

namespace App\Admin\Entity;

use App\Admin\Repository\AdminRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Simplified entity of the example: only what the pages show.
 */
#[ORM\Entity(repositoryClass: AdminRepository::class)]
class Admin implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private ?string $email = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(enumType: AdminStatus::class)]
    private AdminStatus $status = AdminStatus::Active;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    // ... геттеры и сеттеры, getUserIdentifier(), getRoles() ...
}
```

`AdminStatus` enum: он знает свою подпись и цвет бейджа, поэтому форма, список и карточка берут их из одного места.

```php
<?php

declare(strict_types=1);

namespace App\Admin\Entity;

use PageRender\Action\Variant;

enum AdminStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';

    /** Used by Format::badge() / Format::enumLabel() and by the form choices. */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Активный',
            self::Disabled => 'Неактивный',
        };
    }

    public function variant(): Variant
    {
        return match ($this) {
            self::Active => Variant::Success,
            self::Disabled => Variant::Danger,
        };
    }
}
```

!!! tip "Почему `variant()` в enum"
    Цвет статуса принадлежит самому статусу. Во всех таблицах и карточках используется один `->variant()`, и новый статус не потребует правок в десяти местах.
    См. [Форматтеры: бейджи](formatters.md#badge).

## Репозиторий { #repository }

```php
<?php

declare(strict_types=1);

namespace App\Admin\Repository;

use App\Admin\Entity\Admin;
use App\Admin\Entity\AdminStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Admin>
 */
final class AdminRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Admin::class);
    }

    /**
     * The list query: filtering only. Sorting and pagination are added by DoctrinePaginator.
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

Репозиторий отдаёт `QueryBuilder` **только с фильтрацией**. Сортировку, подсчёт и `LIMIT`/`OFFSET` добавляет `DoctrinePaginator`.
Если у `Sort` выбрано поле, `DoctrinePaginator` подставляет его вместо `ORDER BY a.id DESC`. В примере поле выбрано всегда (по умолчанию `createdAt`), так что `ORDER BY` репозитория служит лишь запасом. Подробнее: [Таблицы: DoctrinePaginator](tables.md#doctrine-paginator).

## Список { #list }

```php
<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Entity\AdminStatus;
use App\Admin\Form\AdminFilterType;
use App\Admin\Repository\AdminRepository;
use PageRender\Action\Action;
use PageRender\Action\Variant;
use PageRender\Block\FormBlock;
use PageRender\Block\TableBlock;
use PageRender\Bridge\Doctrine\DoctrinePaginator;
use PageRender\Formatter\Format;
use PageRender\Page\Page;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;
use PageRender\Value\Row;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/admin', name: 'app_admin_')]
final class AdminListController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function __invoke(Request $request, AdminRepository $admins, DoctrinePaginator $paginator): Page
    {
        $filter = $this->createForm(AdminFilterType::class);
        $filter->handleRequest($request);
        $status = $filter->isSubmitted() && $filter->isValid() ? $filter->get('status')->getData() : null;

        // Count, clamp the page to the last one, fetch the page; the sort field is checked against the allow-list.
        $result = $paginator->paginate(
            $admins->createListQueryBuilder($status instanceof AdminStatus ? $status : null),
            Pagination::fromRequest($request, perPage: 20),
            Sort::fromRequest($request, ['email' => 'a.email', 'name' => 'a.name', 'createdAt' => 'a.createdAt'], default: 'createdAt', direction: Sort::DESC),
        );

        return Page::create('Администраторы')
            ->activeMenu('admin')
            ->breadcrumb('Администраторы')
            ->actions(Action::create('app_admin_new'))
            ->add(
                FormBlock::filter($filter),
                TableBlock::fromResult($result)
                    ->id('admins')
                    ->showTotal()
                    ->column('Email', 'email')->sortable()
                    ->column('Имя', 'name')->sortable()
                    ->column('Статус', 'status', Format::badge(static fn (mixed $status): ?Variant => $status instanceof AdminStatus ? $status->variant() : null))
                    ->column('Создан', 'createdAt', Format::date('d.m.Y'))->sortable()
                    ->rowLink(Action::show('app_admin_show', ['id' => Row::path('id')]))
                    ->rowActions(
                        Action::show('app_admin_show', ['id' => Row::path('id')])->variant(Variant::Info),
                        Action::edit('app_admin_edit', ['id' => Row::path('id')])->variant(Variant::Success),
                    ),
            );
    }
}
```

Что здесь происходит.

1. **Фильтр.** `AdminFilterType` это форма на `GET` (см. [ниже](#filter-form)). `handleRequest()` читает `?filter[status]=active`.
   Если форма отправлена и валидна, берётся статус, иначе фильтра нет (`Все`).
2. **Пагинатор.** `DoctrinePaginator::paginate()` получает запрос, `Pagination` и `Sort`. Он считает записи, ограничивает номер страницы последней
   и достаёт нужный кусок.
    - `Pagination::fromRequest($request, perPage: 20)` читает `?page=`. Значение валидируется: мусор превращается в первую страницу.
    - `Sort::fromRequest()` читает `?sort=` и `?direction=`. Поле берётся **только из списка** `['email' => 'a.email', …]`:
      пользователь выбирает ключ, а выражение для запроса приходит из вашего списка. По умолчанию сортировка по `createdAt` по убыванию.
3. **Страница.** `Page::create('Администраторы')` с хлебной крошкой, кнопкой «Создать» в шапке и двумя блоками: формой фильтра и таблицей.
4. **Таблица.** `TableBlock::fromResult($result)` берёт строки и пагинацию из результата.
    - `showTotal()` показывает «Всего: N».
    - Колонки email, имя и дата создания сортируются (`->sortable()`: заголовок становится ссылкой).
    - Колонка «Статус» выводится бейджем: замыкание превращает enum в `Variant`.
    - `rowLink()` делает всю строку ссылкой на просмотр. `rowActions()` добавляет кнопки справа. Параметры `Row::path('id')` читаются из строки.
5. **Фильтр с сортировкой.** Форма фильтра сохраняет `sort` и `direction` скрытыми полями, поэтому применение фильтра не сбрасывает сортировку.
   Ссылки сортировки и пагинации, наоборот, сохраняют фильтр. После смены фильтра выводится первая страница.

## Просмотр { #show }

```php
<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Entity\Admin;
use App\Admin\Entity\AdminStatus;
use PageRender\Action\Action;
use PageRender\Action\Variant;
use PageRender\Block\DetailsBlock;
use PageRender\Formatter\Format;
use PageRender\Page\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/admin', name: 'app_admin_')]
final class AdminShowController extends AbstractController
{
    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function __invoke(Admin $admin): Page
    {
        $dateTime = Format::date('d.m.Y H:i:s');

        return Page::create('Просмотр администратора')
            ->activeMenu('admin')
            ->breadcrumb('Администраторы', 'app_admin_index')
            ->breadcrumb((string) $admin->getName())
            ->actions(
                Action::back('app_admin_index'),
                Action::edit('app_admin_edit', ['id' => $admin->getId()]),
            )
            ->add(
                DetailsBlock::create($admin)
                    ->title('Основная информация')
                    ->field('ID', 'id')
                    ->field('Email', 'email', Format::email())
                    ->field('Имя', 'name')
                    ->field('Статус', 'status', Format::badge(static fn (mixed $status): ?Variant => $status instanceof AdminStatus ? $status->variant() : null))
                    ->field('Дата создания', 'createdAt', $dateTime)
                    ->field('Дата обновления', 'updatedAt', $dateTime)
                    ->field('Последний вход', 'lastLoginAt', $dateTime),
            );
    }
}
```

- `Admin $admin` подставляет Symfony по `{id}` (EntityValueResolver). Не найдено: 404.
- Хлебные крошки: «Администраторы» (ссылка на список) и имя записи (текст, это последняя крошка без ссылки).
- Действия в шапке: `Action::back()` и `Action::edit()`. Параметры известны заранее, так что используется `$admin->getId()`, а не `Row::path()`.
  В шапке страницы строки нет, поэтому `Row::path()` там недопустим (см. [Действия](actions.md#row-context)).
- `DetailsBlock::create($admin)` с полями. Email выводится ссылкой `mailto:` (`Format::email()`), статус бейджем, даты форматом `d.m.Y H:i:s`.
  Пустые даты (`updatedAt`, `lastLoginAt`) показываются как «—».

## Создание { #create }

```php
<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Entity\Admin;
use App\Admin\Form\AdminType;
use Doctrine\ORM\EntityManagerInterface;
use PageRender\Action\Action;
use PageRender\Block\FormBlock;
use PageRender\Page\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/admin', name: 'app_admin_')]
final class AdminCreateController extends AbstractController
{
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher): Page|RedirectResponse
    {
        $admin = new Admin();
        $form = $this->createForm(AdminType::class, $admin);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $password = $form->get('password')->getData();
            $admin->setPassword($passwordHasher->hashPassword($admin, \is_string($password) ? $password : ''));
            $entityManager->persist($admin);
            $entityManager->flush();
            $this->addFlash('success', 'Администратор создан.');

            return $this->redirectToRoute('app_admin_show', ['id' => $admin->getId()], Response::HTTP_SEE_OTHER);
        }

        // An invalid submitted form is answered with 422 automatically (Turbo and browsers show the errors).
        return Page::create('Создание администратора')
            ->activeMenu('admin')
            ->breadcrumb('Администраторы', 'app_admin_index')
            ->breadcrumb('Новый')
            ->actions(Action::back('app_admin_index'))
            ->add(
                FormBlock::create($form)
                    ->submit('Создать')
                    ->cancel(Action::cancel('app_admin_index')),
            );
    }
}
```

Классический цикл Symfony Form:

1. `createForm()` и `handleRequest()`.
2. Если форма отправлена и валидна: хешируем пароль, `persist()`, `flush()`, flash-сообщение и **перенаправление `303 See Other`**
   на страницу записи. Шаблон Post/Redirect/Get: повторная отправка страницы не создаст второго администратора.
3. Иначе возвращается `Page` с `FormBlock::create($form)`. Если форма **была отправлена и невалидна**, бандл сам ответит кодом `422`:
   Turbo и браузеры покажут ошибки. Вручную `Response::setStatusCode()` вызывать не нужно (см. [Страницы и блоки: статус](pages-and-blocks.md#status)).

Контроллер возвращает `Page|RedirectResponse`: слушатель `kernel.view` превращает `Page` в ответ, а `RedirectResponse` проходит как есть.
Поля формы, подписи и ошибки рисует `FormBlock`. `->submit('Создать')` меняет подпись кнопки, `->cancel(Action::cancel(...))` добавляет «Отмена».
Flash-сообщение `success` выводится на странице записи автоматически: layout бандла включает `flashes.html.twig`.

## Редактирование { #update }

```php
<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Entity\Admin;
use App\Admin\Form\AdminType;
use Doctrine\ORM\EntityManagerInterface;
use PageRender\Action\Action;
use PageRender\Block\FormBlock;
use PageRender\Form\Field;
use PageRender\Form\Row;
use PageRender\Form\Width;
use PageRender\Page\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/admin', name: 'app_admin_')]
final class AdminUpdateController extends AbstractController
{
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function __invoke(Request $request, Admin $admin, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher): Page|RedirectResponse
    {
        $form = $this->createForm(AdminType::class, $admin, ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $password = $form->get('password')->getData();
            if (\is_string($password) && '' !== $password) {
                $admin->setPassword($passwordHasher->hashPassword($admin, $password));
            }
            $admin->touch();
            $entityManager->flush();
            $this->addFlash('success', 'Изменения сохранены.');

            return $this->redirectToRoute('app_admin_show', ['id' => $admin->getId()], Response::HTTP_SEE_OTHER);
        }

        return Page::create('Редактирование администратора')
            ->activeMenu('admin')
            ->breadcrumb('Администраторы', 'app_admin_index')
            ->breadcrumb((string) $admin->getName(), 'app_admin_show', ['id' => $admin->getId()])
            ->breadcrumb('Редактирование')
            ->actions(Action::back('app_admin_show', ['id' => $admin->getId()]))
            ->add(
                FormBlock::create($form)
                    ->rows(
                        Row::create(Field::create('email')->width(Width::Half), Field::create('name')->width(Width::Half)),
                        'status',
                        'password',
                    )
                    ->submit('Сохранить')
                    ->cancel(Action::cancel('app_admin_show', ['id' => $admin->getId()]))
                    // Rendered as a separate form next to the edit form (never nested), with a CSRF token and a confirmation.
                    ->secondary(Action::delete('app_admin_delete', ['id' => $admin->getId()])),
            );
    }
}
```

Отличия от создания:

- Форма та же (`AdminType`), но с опцией `is_edit: true`: пароль необязателен, пустое поле значит «не менять».
- Пароль хешируется только если его ввели.
- `->rows(...)` собирает свой порядок полей: email и имя в одной строке (`Width::Half`), ниже статус и пароль. Поля формы, которых нет в `rows()`,
  выводятся следом, так что поле не потеряется (см. [Формы: раскладка](forms.md#layout)).
- `->secondary(Action::delete(...))` добавляет кнопку «Удалить» в подвал формы. Она рисуется **отдельной формой**
  со своим CSRF-токеном и подтверждением, а в подвале стоит кнопка с атрибутом `form="…"`. Вложенных `<form>` нет. См. [Действия: POST](actions.md#post-and-csrf).

## Удаление { #delete }

```php
<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Entity\Admin;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

#[Route('/admin/admin', name: 'app_admin_')]
final class AdminDeleteController extends AbstractController
{
    /**
     * Action::delete() posts the bundle-wide token "page_render_action" in the "_token" field.
     * #[IsCsrfTokenValid] is handled by SecurityBundle; without it use CsrfTokenProvider::isTokenValid($request).
     */
    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('page_render_action')]
    public function __invoke(Admin $admin, EntityManagerInterface $entityManager): RedirectResponse
    {
        $entityManager->remove($admin);
        $entityManager->flush();
        $this->addFlash('success', 'Администратор удалён.');

        return $this->redirectToRoute('app_admin_index', [], Response::HTTP_SEE_OTHER);
    }
}
```

- Принимает только `POST` (`methods: ['POST']`). GET по этому адресу даёт 405.
- `#[IsCsrfTokenValid('page_render_action')]` проверяет токен, который `Action::delete()` положил в поле `_token`. Неверный токен: отказ, ничего не удалено.
- После удаления перенаправление `303` на список и flash-сообщение.

!!! warning "Без SecurityBundle"
    Атрибут `#[IsCsrfTokenValid]` обрабатывает SecurityBundle. Если его нет, атрибут молча игнорируется: используйте
    `CsrfTokenProvider::isTokenValid($request)`. См. [Безопасность](security.md#csrf).

## Формы { #forms }

### AdminType: создание и редактирование { #admin-type }

```php
<?php

declare(strict_types=1);

namespace App\Admin\Form;

use App\Admin\Entity\Admin;
use App\Admin\Entity\AdminStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * One form for creating and editing.
 *
 * Password: required when creating; when editing an empty field keeps the current password, and a new one gets the same
 * length rules.
 *
 * @extends AbstractType<Admin>
 */
final class AdminType extends AbstractType
{
    public const int PASSWORD_MIN_LENGTH = 12;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Add new NotCompromisedPassword() here if the application may call the haveibeenpwned.com API.
        $passwordRules = [
            new Length(min: self::PASSWORD_MIN_LENGTH, max: 4096, minMessage: 'Пароль должен содержать минимум {{ limit }} символов.'),
        ];
        if (!$options['is_edit']) {
            array_unshift($passwordRules, new NotBlank(message: 'Введите пароль.'));
        }

        $builder
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'constraints' => [new NotBlank(), new Email()],
            ])
            ->add('name', TextType::class, [
                'label' => 'Имя',
                'constraints' => [new NotBlank(), new Length(max: 255)],
            ])
            ->add('status', EnumType::class, [
                'class' => AdminStatus::class,
                'label' => 'Статус',
                'choice_label' => static fn (AdminStatus $status): string => $status->label(),
            ])
            ->add('password', PasswordType::class, [
                'label' => $options['is_edit'] ? 'Новый пароль' : 'Пароль',
                'help' => $options['is_edit'] ? 'Оставьте пустым, чтобы не менять пароль.' : null,
                'required' => !$options['is_edit'],
                'mapped' => false,
                'constraints' => $passwordRules,
                'attr' => ['autocomplete' => 'new-password'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Admin::class,
            'is_edit' => false,
        ]);
        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
```

Это обычная форма Symfony. Бандл не требует специальных типов: подпись, `help`, ошибки валидации и `required` рисует `FormBlock`.

- Один класс на создание и редактирование: опция `is_edit` меняет подпись, подсказку и обязательность пароля.
- `password` это `mapped: false`: пароль не пишется в сущность напрямую, контроллер хеширует его сам.
- Подписи статуса берутся из `AdminStatus::label()`.

### AdminFilterType: фильтр списка { #filter-form }

```php
<?php

declare(strict_types=1);

namespace App\Admin\Form;

use App\Admin\Entity\AdminStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * GET filter of the list: ?filter[status]=active. Named ("filter"), so the bundle's own query parameters
 * (page, sort, direction) never reach the form; a nameless filter form needs 'allow_extra_fields' => true.
 *
 * @extends AbstractType<array{status?: AdminStatus|null}>
 */
final class AdminFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('status', EnumType::class, [
            'class' => AdminStatus::class,
            'label' => 'Статус',
            'required' => false,
            'placeholder' => 'Все',
            'choice_label' => static fn (AdminStatus $status): string => $status->label(),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'filter';
    }
}
```

Требования к форме для `FormBlock::filter()`:

- метод `GET` и `csrf_protection: false`: фильтр ничего не меняет и открывается по ссылке;
- у формы есть имя (`getBlockPrefix()` вернул `filter`): параметры бандла `page`, `sort`, `direction` не попадут в форму.
  Безымянной форме нужно `'allow_extra_fields' => true`.

См. [Формы: фильтр](forms.md#filter).

## Что проверяют тесты { #tests }

`tests/Functional/ExampleAdminCrudTest.php` проходит пример так, как это делает пользователь:

- пустой список, кнопка «Создать»;
- создание: слабый пароль даёт `422` с ошибкой, корректный приводит к `303` и странице записи с flash-сообщением и `mailto:`-ссылкой;
- редактирование: короткий пароль отклоняется, пустой оставляет прежний;
- список: сортировка по имени, фильтр по статусу, фильтр сохраняет сортировку;
- удаление: отдельная форма (не вложенная), поддельный токен ничего не удаляет, настоящий приводит к `303`.

## Что взять в свой проект { #next }

- Структуру: по контроллеру на действие, формы и репозиторий отдельно, сущность без знания о бандле.
- Приём `AdminStatus::variant()`: цвет и подпись рядом со статусом.
- Цикл «форма, 303, flash»: `422` на ошибки, редирект при успехе.
- POST-удаление с `#[IsCsrfTokenValid]`.

Дальше:

- [Страницы и блоки](pages-and-blocks.md): остальные блоки (секции, сетка, вкладки, панели действий).
- [Таблицы](tables.md): колонки, действия, несколько таблиц на странице.
- [Формы](forms.md): вкладки в форме, свои виджеты, `TabbedFormBlock`.
- [Вкладки и Turbo](tabs-and-turbo.md): ленивые вкладки и обновление части страницы.
- [Безопасность](security.md): проверка прав и CSP.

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

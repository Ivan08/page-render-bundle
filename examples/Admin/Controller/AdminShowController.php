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

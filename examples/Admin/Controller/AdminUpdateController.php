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

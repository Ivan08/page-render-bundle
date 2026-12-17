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

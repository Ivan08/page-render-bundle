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

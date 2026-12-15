<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Routes used by the form tests (URL generation for actions and link tabs).
 */
final class FormController
{
    #[Route('/test-form', name: 'test_form_index')]
    public function index(): Response
    {
        return new Response('index');
    }

    #[Route('/test-form/{id}/history', name: 'test_form_history', requirements: ['id' => '\d+'])]
    public function history(int $id): Response
    {
        return new Response('history '.$id);
    }

    #[Route('/test-form/{id}/delete', name: 'test_form_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id): Response
    {
        return new Response('delete '.$id);
    }
}

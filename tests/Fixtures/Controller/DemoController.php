<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Routes used by tests to generate URLs (each area adds its own controllers in this directory).
 */
final class DemoController
{
    #[Route('/', name: 'app_home')]
    public function home(): Response
    {
        return new Response('home');
    }

    #[Route('/items', name: 'app_item_index')]
    public function index(): Response
    {
        return new Response('index');
    }

    #[Route('/items/new', name: 'app_item_new')]
    public function new(): Response
    {
        return new Response('new');
    }

    #[Route('/items/{id}', name: 'app_item_show', requirements: ['id' => '\d+'])]
    public function show(int $id): Response
    {
        return new Response('show '.$id);
    }

    #[Route('/items/{id}/edit', name: 'app_item_edit', requirements: ['id' => '\d+'])]
    public function edit(int $id): Response
    {
        return new Response('edit '.$id);
    }

    #[Route('/items/{id}/delete', name: 'app_item_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id): Response
    {
        return new Response('delete '.$id);
    }
}

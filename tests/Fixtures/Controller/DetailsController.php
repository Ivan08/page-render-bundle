<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Routes used by the Details area tests (URL generation for actions and lazy tabs).
 */
final class DetailsController
{
    #[Route('/details/items/{id}', name: 'test_details_item_show', requirements: ['id' => '\d+'])]
    public function show(int $id): Response
    {
        return new Response('show '.$id);
    }

    #[Route('/details/items/{id}/edit', name: 'test_details_item_edit', requirements: ['id' => '\d+'])]
    public function edit(int $id): Response
    {
        return new Response('edit '.$id);
    }

    #[Route('/details/items/{id}/delete', name: 'test_details_item_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id): Response
    {
        return new Response('delete '.$id);
    }

    #[Route('/details/items', name: 'test_details_item_index')]
    public function index(): Response
    {
        return new Response('index');
    }

    #[Route('/details/lazy/{tab}', name: 'test_details_lazy', requirements: ['tab' => '[A-Za-z][A-Za-z0-9_-]*'])]
    public function lazy(string $tab): Response
    {
        return new Response(\sprintf('<turbo-frame id="%s">lazy</turbo-frame>', htmlspecialchars($tab, \ENT_QUOTES)));
    }
}

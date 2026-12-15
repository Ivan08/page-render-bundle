<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Routes used by the Formatter area tests (LinkFormatter::route()).
 */
final class FormatterController
{
    #[Route('/formatter/items/{id}', name: 'test_formatter_item', requirements: ['id' => '\d+'])]
    public function item(int $id): Response
    {
        return new Response('item '.$id);
    }

    #[Route('/formatter/statuses/{status}', name: 'test_formatter_status')]
    public function status(string $status): Response
    {
        return new Response('status '.$status);
    }
}

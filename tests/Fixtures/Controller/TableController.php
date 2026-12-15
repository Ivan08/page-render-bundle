<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Controller;

use PageRender\Action\Action;
use PageRender\Block\TableBlock;
use PageRender\Pagination\Pagination;
use PageRender\Table\Sort;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Value\Row;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Routes used by the table area tests (pagination / sort URLs, route parameter precedence, a full request cycle).
 */
final class TableController
{
    #[Route('/table/items', name: 'test_table_items')]
    public function items(): Response
    {
        return new Response('items');
    }

    #[Route('/table/posts/{postId}/comments', name: 'test_table_post_comments', requirements: ['postId' => '\d+'])]
    public function comments(int $postId): Response
    {
        return new Response('comments '.$postId);
    }

    #[Route('/table/archive/{page}', name: 'test_table_archive', requirements: ['page' => '\d+'], defaults: ['page' => 1])]
    public function archive(int $page): Response
    {
        return new Response('archive '.$page);
    }

    /**
     * A paginated, sortable table over 35 in-memory items, rendered with the bundle template.
     */
    #[Route('/table/catalog/{category}', name: 'test_table_catalog', requirements: ['category' => '[a-z]+'])]
    public function catalog(Request $request, Environment $twig, string $category): Response
    {
        $items = [];
        for ($i = 1; $i <= 35; ++$i) {
            $items[] = new Item($i, \sprintf('%s %02d', $category, $i));
        }
        $sort = Sort::fromRequest($request, ['id' => 'id', 'name' => 'name'], 'id');
        if ($sort->isDescending()) {
            $items = array_reverse($items);
        }
        $pagination = Pagination::fromRequest($request, 10)->withTotal(\count($items));

        $block = TableBlock::create(\array_slice($items, $pagination->getOffset(), $pagination->perPage))
            ->id('catalog')
            ->sort($sort)
            ->pagination($pagination)
            ->showTotal()
            ->column('#', 'id')->sortable()
            ->column('Name', 'name')->sortable()
            ->rowLink(Action::show('app_item_show', ['id' => Row::path('id')]));

        return new Response($twig->render($block->getTemplate(), ['block' => $block, 'page' => null, 'page_render' => null]));
    }
}

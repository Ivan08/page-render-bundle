<?php

declare(strict_types=1);

namespace PageRender\Table\Twig;

use PageRender\Pagination\Pagination;
use PageRender\Pagination\QueryUrlGenerator;
use PageRender\Table\Sort;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * page_render_pagination_url() and page_render_sort_url(): links to the current page with another page or sort.
 * Stateless: nothing is kept between calls, tables and requests.
 */
final readonly class PaginationRuntime implements RuntimeExtensionInterface
{
    public function __construct(private QueryUrlGenerator $urlGenerator)
    {
    }

    public function paginationUrl(Pagination $pagination, int $page): string
    {
        return $this->urlGenerator->pageUrl($pagination, $page);
    }

    /**
     * @param Pagination|string|null $pagination the table pagination (its page parameter is reset), or a page parameter name
     */
    public function sortUrl(?Sort $sort, string $field, Pagination|string|null $pagination = null): string
    {
        return $this->urlGenerator->sortUrl($sort, $field, $pagination);
    }
}

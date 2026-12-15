<?php

declare(strict_types=1);

namespace PageRender\Table\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig API of tables, pagination and sorting (lazy runtimes, see TableRuntime and PaginationRuntime).
 */
final class TableExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            // Escaped Markup of a cell: page_render_cell(column, row)
            new TwigFunction('page_render_cell', [TableRuntime::class, 'cell'], ['needs_environment' => true]),
            // Columns the current user may see (Column::grantedIf() applied): page_render_table_columns(block)
            new TwigFunction('page_render_table_columns', [TableRuntime::class, 'columns']),
            // ResolvedAction of the row link, or null (no rowLink, or hidden for this row): page_render_table_row_link(block, row)
            new TwigFunction('page_render_table_row_link', [TableRuntime::class, 'rowLink']),
            // URL of a page: page_render_pagination_url(pagination, page)
            new TwigFunction('page_render_pagination_url', [PaginationRuntime::class, 'paginationUrl']),
            // URL of a sort link (toggles the direction, resets the page): page_render_sort_url(sort|null, field, pagination|page parameter|null)
            new TwigFunction('page_render_sort_url', [PaginationRuntime::class, 'sortUrl']),
        ];
    }
}

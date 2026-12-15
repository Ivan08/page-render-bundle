<?php

declare(strict_types=1);

namespace PageRender\Value;

/**
 * Factory for row references used in route parameters:
 *
 *     Action::edit('app_user_edit', ['id' => Row::path('id')])
 */
final class Row
{
    private function __construct()
    {
    }

    public static function path(string $path): RowPath
    {
        return new RowPath($path);
    }
}

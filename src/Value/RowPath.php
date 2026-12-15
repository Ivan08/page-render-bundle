<?php

declare(strict_types=1);

namespace PageRender\Value;

use PageRender\Exception\InvalidArgumentException;

/**
 * A reference to a value of the current row (table row, details subject), resolved at render time.
 *
 * @see Row::path()
 */
final readonly class RowPath
{
    public function __construct(public string $path)
    {
        if ('' === trim($path)) {
            throw new InvalidArgumentException('A row path cannot be empty.');
        }
    }
}

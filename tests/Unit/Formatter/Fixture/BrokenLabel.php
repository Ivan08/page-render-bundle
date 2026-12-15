<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter\Fixture;

/**
 * label() returns something that is not a label: the formatter must report it clearly.
 */
enum BrokenLabel
{
    case One;

    public function label(): int
    {
        return 1;
    }
}

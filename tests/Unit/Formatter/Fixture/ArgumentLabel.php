<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter\Fixture;

/**
 * label() requires an argument: it is not used as a label method.
 */
enum ArgumentLabel: string
{
    case Alpha = 'alpha';

    public function label(string $locale): string
    {
        return 'label in '.$locale;
    }
}

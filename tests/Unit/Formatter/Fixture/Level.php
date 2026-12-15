<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter\Fixture;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Int-backed enum whose getLabel() returns a TranslatableMessage.
 */
enum Level: int
{
    case Low = 1;
    case High = 2;

    public function getLabel(): TranslatableMessage
    {
        return new TranslatableMessage('level.'.strtolower($this->name));
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter\Fixture;

/**
 * Backed enum with a label() method.
 */
enum LabeledStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Активен',
            self::Blocked => 'Заблокирован <b>',
        };
    }
}

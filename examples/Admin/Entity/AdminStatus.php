<?php

declare(strict_types=1);

namespace App\Admin\Entity;

use PageRender\Action\Variant;

enum AdminStatus: string
{
    case Active = 'active';
    case Disabled = 'disabled';

    /** Used by Format::badge() / Format::enumLabel() and by the form choices. */
    public function label(): string
    {
        return match ($this) {
            self::Active => 'Активный',
            self::Disabled => 'Неактивный',
        };
    }

    public function variant(): Variant
    {
        return match ($this) {
            self::Active => Variant::Success,
            self::Disabled => Variant::Danger,
        };
    }
}

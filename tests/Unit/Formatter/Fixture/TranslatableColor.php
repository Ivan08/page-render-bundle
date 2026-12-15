<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Formatter\Fixture;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Pure enum translated through the translator ("color.<name>" in the "messages" domain).
 */
enum TranslatableColor implements TranslatableInterface
{
    case Red;
    case Green;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('color.'.strtolower($this->name), [], 'messages', $locale);
    }

    public function label(): string
    {
        return 'must not be used: TranslatableInterface wins';
    }
}

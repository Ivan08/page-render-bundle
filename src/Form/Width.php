<?php

declare(strict_types=1);

namespace PageRender\Form;

/**
 * Width of a field inside a form row (a 12-column grid on medium screens and up; fields are full width on small screens).
 *
 * A field without an explicit width shares the space left in its row: Row::create('a', 'b') gives two halves,
 * Row::create(Field::create('a')->width(Width::TwoThirds), 'b') gives two thirds + one third.
 * CSS classes live in the "form_col" macro of templates/components/_theme.html.twig.
 */
enum Width: string
{
    case Full = 'full';
    case Half = 'half';
    case Third = 'third';
    case TwoThirds = 'two_thirds';
    case Quarter = 'quarter';
    case ThreeQuarters = 'three_quarters';

    /**
     * Number of grid columns (out of 12) the width takes.
     */
    public function span(): int
    {
        return match ($this) {
            self::Full => 12,
            self::ThreeQuarters => 9,
            self::TwoThirds => 8,
            self::Half => 6,
            self::Third => 4,
            self::Quarter => 3,
        };
    }

    /**
     * The widest width that fits into $columns grid columns, or null when even a quarter does not fit.
     */
    public static function fit(int $columns): ?self
    {
        foreach ([self::Full, self::ThreeQuarters, self::TwoThirds, self::Half, self::Third, self::Quarter] as $width) {
            if ($width->span() <= $columns) {
                return $width;
            }
        }

        return null;
    }
}

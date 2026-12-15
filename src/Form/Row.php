<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\Html;

/**
 * One line of a form layout: fields side by side (stacked on small screens).
 *
 *     Row::create('firstName', 'lastName')                                  // two halves
 *     Row::create(Field::create('city')->width(Width::TwoThirds), 'zip')     // 2/3 + 1/3
 *
 * Wherever a layout accepts rows (FormBlock::rows(), TabbedFormBlock::header(), Tab::rows(), VerticalTab::rows()),
 * a field name or a Field is a shortcut for a row with that single field.
 */
final class Row
{
    /** @var array<string, string|int|float|bool|null> attributes of the row element ("class" is appended) */
    public private(set) array $attr = [];

    /**
     * @param non-empty-list<Field> $fields
     */
    private function __construct(
        public private(set) array $fields,
    ) {
    }

    /**
     * A row of fields sharing the 12-column grid (strings are field names).
     *
     * @throws InvalidArgumentException when no field is given
     */
    public static function create(Field|string ...$fields): self
    {
        $list = [];
        foreach ($fields as $field) {
            $list[] = \is_string($field) ? Field::create($field) : $field;
        }
        if ([] === $list) {
            throw new InvalidArgumentException('A form row needs at least one field: Row::create(\'name\', Field::create(\'email\')).');
        }

        return new self($list);
    }

    /**
     * Normalizes a layout item: a Row is returned as is, a field name or a Field becomes a single-field row.
     */
    public static function of(self|Field|string $row): self
    {
        return $row instanceof self ? $row : self::create($row);
    }

    /**
     * Attributes of the row element, e.g. ['data-controller' => 'price-calculator'].
     *
     * @param array<string, string|int|float|bool|null> $attr
     */
    public function attr(array $attr): static
    {
        Html::attributes($attr);
        $this->attr = array_replace($this->attr, $attr);

        return $this;
    }
}

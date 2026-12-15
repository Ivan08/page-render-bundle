<?php

declare(strict_types=1);

namespace PageRender\Form\Layout;

/**
 * A resolved form row (see PageRender\Form\Row).
 */
final readonly class RowLayout
{
    /**
     * @param list<FieldLayout>                                $fields
     * @param array<string, string|int|float|bool|null>        $attr   row attributes without "class"
     */
    public function __construct(
        public array $fields,
        public ?string $cssClass = null,
        public array $attr = [],
    ) {
    }

    /**
     * Whether a field of the row has errors.
     */
    public function hasErrors(): bool
    {
        foreach ($this->fields as $field) {
            if ($field->hasErrors()) {
                return true;
            }
        }

        return false;
    }
}

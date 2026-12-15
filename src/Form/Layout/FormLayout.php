<?php

declare(strict_types=1);

namespace PageRender\Form\Layout;

use Symfony\Component\Form\FormView;

/**
 * The layout of a form block resolved against its FormView (see FormLayoutResolver).
 */
final readonly class FormLayout
{
    /**
     * @param list<RowLayout>   $rows rows of a FormBlock, header rows of a TabbedFormBlock
     * @param list<RowLayout>   $rest configured fields that are not placed in a row, one per row (rendered before form_rest())
     */
    public function __construct(
        public FormView $form,
        public array $rows,
        public ?TabGroupLayout $tabs = null,
        public array $rest = [],
    ) {
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Form\Layout;

use PageRender\Form\Field;
use PageRender\Form\Width;
use Symfony\Component\Form\FormView;

/**
 * A field resolved against the FormView: rendered by templates/form/_field.html.twig.
 */
final readonly class FieldLayout
{
    /**
     * @param array<string, mixed> $vars variables for form_row(view, vars) that apply the Field configuration
     */
    public function __construct(
        public FormView $view,
        public Field $config,
        public Width $width,
        /** Hidden fields are rendered without a grid cell. */
        public bool $hidden,
        /** Template of the widget or of Field::template(); null: form_row(). */
        public ?string $template,
        /** Translated label of the Field (false: hidden, null: FormType label). */
        public string|false|null $label,
        /** Translated help of the Field (null: FormType help). */
        public ?string $help,
        public array $vars,
    ) {
    }

    /**
     * Whether the field or one of its children has validation errors.
     */
    public function hasErrors(): bool
    {
        return false === ($this->view->vars['valid'] ?? true);
    }
}

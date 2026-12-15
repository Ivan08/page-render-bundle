<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Value\Html;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * How one form field is rendered by a form block: widget, label, help, width and extra attributes.
 *
 *     Field::create('body')->widget('code')->help('Markdown is supported')->width(Width::TwoThirds)
 *     Field::create('address.city')   // a child of a compound field ("address")
 *
 * Every option is optional: a field without configuration is rendered with form_row() through the bundle form theme.
 * Labels and help: a string is printed as is, a TranslatableInterface is translated; null keeps the FormType value.
 */
final class Field
{
    /** A form child name (letters, digits, "_", "-", ":"), dot-separated for children of compound fields. */
    public const string NAME_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_\-:]*(?:\.[A-Za-z0-9_][A-Za-z0-9_\-:]*)*$/';

    /** Widget names: lowercase letters, digits and "_" (see WidgetRegistry). */
    public const string WIDGET_PATTERN = '/^[a-z][a-z0-9_]*$/';

    /** Widget name (see WidgetRegistry); null renders the field with form_row(). */
    public private(set) ?string $widget = null;
    /** null: label of the FormType; false: no label; string/TranslatableInterface: this label. */
    public private(set) string|TranslatableInterface|false|null $label = null;
    /** null: help of the FormType ("help" option). */
    public private(set) string|TranslatableInterface|null $help = null;
    /** null: share the space left in the row (see Width). */
    public private(set) ?Width $width = null;
    /** Custom template for this field (same variables as a widget template); wins over widget(). */
    public private(set) ?string $template = null;
    /** @var array<string, string|int|float|bool|null> widget attributes ("class" is appended to the FormType classes) */
    public private(set) array $attr = [];
    /** @var array<string, string|int|float|bool|null> row attributes ("class" is appended) */
    public private(set) array $rowAttr = [];

    private function __construct(
        /** Child name of the form, or a dot path for children of compound fields ("address.city"). */
        public private(set) string $name,
    ) {
    }

    /**
     * A form field by name; "address.city" addresses a child of a compound field.
     *
     * @throws InvalidArgumentException when the name is not a valid form field name or path
     */
    public static function create(string $name): self
    {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw new InvalidArgumentException(\sprintf('Invalid form field name "%s": use the child name from the FormType (letters, digits, "_", "-", ":"), or a dot path such as "address.city" for children of compound fields.', $name));
        }

        return new self($name);
    }

    /**
     * Renders the field with a widget: "switch", "code", "choice_buttons", "collection" or an application widget
     * registered under "page_render.form.widgets". "auto" or null: form_row() through the form theme.
     */
    public function widget(?string $widget): static
    {
        if (null !== $widget && 1 !== preg_match(self::WIDGET_PATTERN, $widget)) {
            throw new InvalidArgumentException(\sprintf('Invalid widget name "%s": use lowercase letters, digits and "_" (e.g. "switch", "choice_buttons").', $widget));
        }
        $this->widget = WidgetRegistry::AUTO === $widget ? null : $widget;

        return $this;
    }

    /**
     * @param string|TranslatableInterface|false|null $label false hides the label, null keeps the FormType label
     */
    public function label(string|TranslatableInterface|false|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Help text under the field (replaces the FormType "help"); null keeps the FormType help.
     */
    public function help(string|TranslatableInterface|null $help): static
    {
        $this->help = $help;

        return $this;
    }

    /**
     * Width of the field in its row (null: an equal share of the space left by fields with a width).
     */
    public function width(?Width $width): static
    {
        $this->width = $width;

        return $this;
    }

    /**
     * Renders the field with a custom template. It receives the variables of widget templates:
     * field (FormView), config (this Field), block (the form block), label (string|false|null), help (string|null)
     * and vars (variables for form_row(field, vars) that apply this configuration).
     */
    public function template(?string $template): static
    {
        if ('' === $template) {
            throw new InvalidArgumentException(\sprintf('The template of form field "%s" cannot be empty.', $this->name));
        }
        $this->template = $template;

        return $this;
    }

    /**
     * Widget attributes merged into the FormType "attr": "class" is appended to the FormType classes (never replaces them),
     * other keys override; null or false removes an attribute.
     *
     * @param array<string, string|int|float|bool|null> $attr
     */
    public function attr(array $attr): static
    {
        Html::attributes($attr); // validates attribute names early
        $this->attr = array_replace($this->attr, $attr);

        return $this;
    }

    /**
     * Attributes of the field row (the element around label, widget, help and errors); "class" is appended.
     *
     * @param array<string, string|int|float|bool|null> $attr
     */
    public function rowAttr(array $attr): static
    {
        Html::attributes($attr);
        $this->rowAttr = array_replace($this->rowAttr, $attr);

        return $this;
    }

    /**
     * Whether any option is set (a Field created from a plain field name has none).
     */
    public function isConfigured(): bool
    {
        return null !== $this->widget || null !== $this->label || null !== $this->help || null !== $this->width
            || null !== $this->template || [] !== $this->attr || [] !== $this->rowAttr;
    }

    /**
     * @return non-empty-list<string> child names from the root form to the field
     */
    public function getPath(): array
    {
        return explode('.', $this->name);
    }
}

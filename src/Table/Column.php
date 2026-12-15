<?php

declare(strict_types=1);

namespace PageRender\Table;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Formatter\FormatterInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * One table column: header label, how to read the cell value from a row, and the formatters applied to it.
 *
 * The value is read with ValueAccessor (dot path over objects/arrays, or Closure(row)) and printed through
 * ValueRenderer, the escaping boundary of the bundle. A column without a path ("null") has no value of its own:
 * its formatters receive null and the row through FormatContext (e.g. a TemplateFormatter rendering several fields),
 * and without formatters the cell stays empty.
 *
 *     Column::create('Name', 'name')->sortable()
 *     Column::create('Author', 'author.email', new LinkFormatter(...))->grantedIf('ROLE_ADMIN')
 *     Column::create('Total', fn (Order $o) => $o->getTotal())->align(Align::Right)->nowrap()
 */
final class Column
{
    public private(set) string|TranslatableInterface $label;
    /** @var string|(\Closure(mixed): mixed)|null */
    public private(set) string|\Closure|null $path;
    /** @var list<FormatterInterface> */
    public private(set) array $formatters = [];
    /** Sort field (a key of the table Sort allow-list), null when the column is not sortable. */
    public private(set) ?string $sortField = null;
    public private(set) Align $align = Align::Left;
    public private(set) bool $nowrap = false;
    /** Extra CSS classes for the header and the cells of the column. */
    public private(set) ?string $cssClass = null;
    /** The column is shown only when isGranted($grantedAttribute) is true (no subject). */
    public private(set) ?string $grantedAttribute = null;

    /**
     * @param string|(\Closure(mixed): mixed)|null $path
     */
    private function __construct(string|TranslatableInterface $label, string|\Closure|null $path)
    {
        if (\is_string($path) && '' === trim($path)) {
            throw new InvalidArgumentException(\sprintf('The path of table column "%s" cannot be empty: use a property path ("author.name"), a Closure(row) or null.', self::labelText($label)));
        }
        $this->label = $label;
        $this->path = $path;
    }

    /**
     * @param string|(\Closure(mixed): mixed)|null $path property path ("author.name"), Closure(row): mixed, or null (no value)
     */
    public static function create(string|TranslatableInterface $label, string|\Closure|null $path = null, FormatterInterface ...$formatters): self
    {
        return new self($label, $path)->format(...$formatters);
    }

    public function label(string|TranslatableInterface $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Appends formatters to the chain (applied in order; HTML formatters go last).
     */
    public function format(FormatterInterface ...$formatters): static
    {
        foreach ($formatters as $formatter) {
            $this->formatters[] = $formatter;
        }

        return $this;
    }

    /**
     * Makes the header a sort link. $field is a key of the Sort allow-list; it defaults to the column path.
     *
     * @throws InvalidArgumentException when no field is given and the path is not a string
     */
    public function sortable(?string $field = null): static
    {
        $field ??= \is_string($this->path) ? $this->path : null;
        if (null === $field || '' === trim($field)) {
            throw new InvalidArgumentException(\sprintf('Table column "%s" has no property path to sort by: pass the sort field explicitly, e.g. ->sortable("name").', self::labelText($this->label)));
        }
        $this->sortField = $field;

        return $this;
    }

    public function notSortable(): static
    {
        $this->sortField = null;

        return $this;
    }

    /**
     * @param Align|'left'|'center'|'right'|string $align
     */
    public function align(Align|string $align): static
    {
        if (\is_string($align)) {
            $align = Align::tryFrom($align) ?? throw new InvalidArgumentException(\sprintf('Invalid alignment "%s" for table column "%s": use "left", "center" or "right".', $align, self::labelText($this->label)));
        }
        $this->align = $align;

        return $this;
    }

    /**
     * Keeps the header and cell content on one line.
     */
    public function nowrap(bool $nowrap = true): static
    {
        $this->nowrap = $nowrap;

        return $this;
    }

    /**
     * Extra CSS classes added to the header cell and every body cell of this column.
     */
    public function cssClass(?string $cssClass): static
    {
        $this->cssClass = null === $cssClass || '' === trim($cssClass) ? null : trim($cssClass);

        return $this;
    }

    /**
     * Shows the column only when the current user is granted $attribute (no subject). The whole column (header
     * and cells) is hidden otherwise. Requires symfony/security-bundle (the "security.authorization_checker" service). This is a UI rule only: still check access
     * in the controller.
     */
    public function grantedIf(?string $attribute): static
    {
        if ('' === $attribute) {
            throw new InvalidArgumentException('The attribute of Column::grantedIf() cannot be empty; pass null to remove the condition.');
        }
        $this->grantedAttribute = $attribute;

        return $this;
    }

    /**
     * Label as plain text for error messages (translation keys are shown untranslated).
     */
    public function describe(): string
    {
        return self::labelText($this->label);
    }

    private static function labelText(string|TranslatableInterface $label): string
    {
        return match (true) {
            \is_string($label) => $label,
            $label instanceof TranslatableMessage => $label->getMessage(),
            default => get_debug_type($label),
        };
    }
}

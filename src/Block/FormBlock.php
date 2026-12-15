<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\AbstractFormBlock;
use PageRender\Form\Field;
use PageRender\Form\Row;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A form in a card: fields one under another (or in rows), root errors on top, a footer with buttons.
 *
 *     FormBlock::create($form)
 *         ->title('Edit item')
 *         ->field('body', Field::create('body')->widget('code'))
 *         ->cancel(Action::cancel('app_item_index'))
 *         ->secondary(Action::delete('app_item_delete', ['id' => $item->getId()]));
 *
 *     FormBlock::create($form)->rows(Row::create('firstName', 'lastName'), 'email');
 *
 *     FormBlock::filter($filterForm);   // compact GET filter above a table: Apply + Reset link, collapsible card
 *
 * Without rows() every visible field is rendered in FormType order. With rows() the rows come first and the fields
 * that are not placed follow (configured ones with their Field, the rest with form_rest(): hidden fields, CSRF token).
 * Unknown or repeated field names throw an InvalidArgumentException when the block is rendered.
 */
final class FormBlock extends AbstractFormBlock
{
    public const string TEMPLATE = '@PageRender/blocks/form.html.twig';
    public const string FILTER_TEMPLATE = '@PageRender/blocks/form_filter.html.twig';

    /** Whether the block is a filter (see filter()). */
    public private(set) bool $isFilter = false;
    /** @var list<string> query parameters dropped by the filter reset link and by "Apply" (pagination) */
    public private(set) array $pageParameters = [];
    /** @var list<Row> explicit layout (empty: every field in FormType order) */
    public private(set) array $rows = [];
    /** @var array<string, Field> field configuration by field name (see field()) */
    public private(set) array $fields = [];

    /**
     * A form in a card: every field of the form in FormType order, unless rows() or field() say otherwise.
     *
     * @param FormInterface<mixed>|FormView $form the root form (preferred: the view is created once) or its root view
     */
    public static function create(FormInterface|FormView $form): self
    {
        return new self($form, new TranslatableMessage('action.save', [], 'PageRenderBundle'));
    }

    /**
     * A filter form (usually method GET, csrf_protection false) shown above a table: fields in a compact grid,
     * an "Apply" button and a "Reset" link to the current URL without the form parameters and without the
     * pagination parameter(s). The card is collapsible (<details>), open when the form has submitted values.
     * Other query parameters (e.g. sorting) are kept by "Apply" and by "Reset".
     *
     * @param FormInterface<mixed>|FormView $form          the root form or its root view
     * @param string|list<string>           $pageParameter pagination query parameter(s) to drop when the filter changes
     */
    public static function filter(FormInterface|FormView $form, string|array $pageParameter = 'page'): self
    {
        $block = new self($form, new TranslatableMessage('action.apply', [], 'PageRenderBundle'));
        $block->isFilter = true;
        $block->pageParameters = array_values(array_filter((array) $pageParameter, static fn (string $name): bool => '' !== $name));
        $block->reset = true;

        return $block;
    }

    /**
     * blocks/form.html.twig, or blocks/form_filter.html.twig for filter().
     */
    public function getTemplate(): string
    {
        return $this->isFilter ? self::FILTER_TEMPLATE : self::TEMPLATE;
    }

    /**
     * Configures how a field is rendered without changing the layout:
     *
     *     ->field('body', Field::create('body')->widget('code'))
     *     ->field(Field::create('body')->widget('code'))       // same
     *
     * With rows(), the configuration applies to the rows that name the field with a string, and to the field when it is
     * not placed (it is then rendered after the rows).
     */
    public function field(Field|string $field, ?Field $config = null): static
    {
        $name = $field instanceof Field ? $field->name : $field;
        $config ??= $field instanceof Field ? $field : Field::create($field);
        if ($config->name !== $name) {
            throw new InvalidArgumentException(\sprintf('FormBlock::field("%s") got the configuration of field "%s": the names must match.', $name, $config->name));
        }
        if (isset($this->fields[$name]) && $this->fields[$name] !== $config) {
            throw new InvalidArgumentException(\sprintf('Form field "%s" is already configured with field(): configure it once (Field methods are fluent).', $name));
        }
        $this->fields[$name] = $config;

        return $this;
    }

    /**
     * Explicit layout: rows of fields; a field name or a Field is a single-field row. Can be called several times.
     */
    public function rows(Row|Field|string ...$rows): static
    {
        foreach ($rows as $row) {
            $this->rows[] = Row::of($row);
        }

        return $this;
    }

    /**
     * Fields placed in rows() and configured with field().
     *
     * @return iterable<Field>
     */
    public function getConfiguredFields(): iterable
    {
        foreach ($this->rows as $row) {
            yield from $row->fields;
        }
        yield from array_values($this->fields);
    }

    protected function defaultSubmitLabel(): TranslatableInterface
    {
        return new TranslatableMessage($this->isFilter ? 'action.apply' : 'action.save', [], 'PageRenderBundle');
    }
}

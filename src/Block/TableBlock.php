<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use PageRender\Formatter\FormatterInterface;
use PageRender\Pagination\PaginatedResult;
use PageRender\Pagination\Pagination;
use PageRender\Table\Align;
use PageRender\Table\Column;
use PageRender\Table\Sort;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A data table: an ordered list of columns (duplicates allowed: header and cells always come from the same list),
 * row actions, an optional clickable row link, header actions, sorting and pagination.
 *
 *     TableBlock::fromResult($paginator->paginate($qb, Pagination::fromRequest($request), Sort::fromRequest($request, ['name' => 'u.name'])))
 *         ->title('Users')
 *         ->column('Name', 'name')->sortable()
 *         ->column('Created', 'createdAt')->align(Align::Right)->nowrap()
 *         ->column('Salary', 'salary')->grantedIf('ROLE_HR')
 *         ->rowLink(Action::show('app_user_show', ['id' => Row::path('id')]))
 *         ->rowActions(Action::edit('app_user_edit', ['id' => Row::path('id')]), Action::delete('app_user_delete', ['id' => Row::path('id')]))
 *         ->actions(Action::create('app_user_new'));
 *
 * sortable(), align(), nowrap(), columnClass() and grantedIf() apply to the column added last.
 * Template: @PageRender/blocks/table.html.twig.
 */
final class TableBlock extends AbstractBlock
{
    /** @var iterable<mixed> */
    public private(set) iterable $rows;
    /** @var list<Column> */
    public private(set) array $columns = [];
    public private(set) string|TranslatableInterface|null $title = null;
    public private(set) string|TranslatableInterface|null $description = null;
    /** @var list<Action|Dropdown> actions rendered in every row (last column) */
    public private(set) array $rowActions = [];
    /** GET action opened by a click on the row (tr[data-pr-href]); a real link is rendered in the first cell too. */
    public private(set) ?Action $rowLink = null;
    /** @var list<Action|Dropdown> actions in the table header */
    public private(set) array $actions = [];
    public private(set) ?Pagination $pagination = null;
    public private(set) ?Sort $sort = null;
    /** Text of the empty state; null: the translated "table.empty". */
    public private(set) string|TranslatableInterface|null $emptyMessage = null;
    /** Prints the translated total ("Total: N") in the header. */
    public private(set) bool $showTotal = false;
    /** Wraps the table in a card (border, background); disable when the table is nested in another card. */
    public private(set) bool $card = true;

    /**
     * @param iterable<mixed> $rows
     */
    private function __construct(iterable $rows)
    {
        $this->rows = $rows;
    }

    /**
     * A table over any iterable of rows (objects or arrays). Generators are iterated once.
     *
     * @param iterable<mixed> $rows
     */
    public static function create(iterable $rows = []): self
    {
        return new self($rows);
    }

    /**
     * A table over one page of a paginated result: rows, pagination (with total) and sort are taken from it.
     *
     * @param PaginatedResult<mixed> $result
     */
    public static function fromResult(PaginatedResult $result): self
    {
        return new self($result->items)->pagination($result->pagination)->sort($result->sort);
    }

    public function getTemplate(): string
    {
        return '@PageRender/blocks/table.html.twig';
    }

    /**
     * @param iterable<mixed> $rows
     */
    public function rows(iterable $rows): static
    {
        $this->rows = $rows;

        return $this;
    }

    public function title(string|TranslatableInterface|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function description(string|TranslatableInterface|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Appends a column. The value is read from each row with $path (property path such as "author.name",
     * Closure(row): mixed, or null for a column without value of its own) and passed through $formatters.
     *
     * @param string|(\Closure(mixed): mixed)|null $path
     */
    public function column(string|TranslatableInterface $label, string|\Closure|null $path = null, FormatterInterface ...$formatters): static
    {
        $this->columns[] = Column::create($label, $path, ...$formatters);

        return $this;
    }

    /**
     * Appends prebuilt columns.
     */
    public function addColumn(Column ...$columns): static
    {
        foreach ($columns as $column) {
            $this->columns[] = $column;
        }

        return $this;
    }

    /**
     * Makes the last added column sortable by $field (a key of the Sort allow-list; defaults to the column path).
     */
    public function sortable(?string $field = null): static
    {
        $this->lastColumn(__FUNCTION__)->sortable($field);

        return $this;
    }

    /**
     * Aligns the last added column.
     *
     * @param Align|'left'|'center'|'right'|string $align
     */
    public function align(Align|string $align): static
    {
        $this->lastColumn(__FUNCTION__)->align($align);

        return $this;
    }

    /**
     * Keeps the last added column on one line.
     */
    public function nowrap(bool $nowrap = true): static
    {
        $this->lastColumn(__FUNCTION__)->nowrap($nowrap);

        return $this;
    }

    /**
     * Extra CSS classes for the header and cells of the last added column.
     */
    public function columnClass(?string $cssClass): static
    {
        $this->lastColumn(__FUNCTION__)->cssClass($cssClass);

        return $this;
    }

    /**
     * Shows the last added column only when the user is granted $attribute (see Column::grantedIf()).
     */
    public function grantedIf(?string $attribute): static
    {
        $this->lastColumn(__FUNCTION__)->grantedIf($attribute);

        return $this;
    }

    /**
     * Appends actions rendered in every row (compact icons in the last column; POST actions such as delete render
     * as standalone forms with the bundle CSRF token). Route parameters may reference the row: Row::path('id').
     */
    public function rowActions(Action|Dropdown ...$actions): static
    {
        foreach ($actions as $action) {
            $this->rowActions[] = $action;
        }

        return $this;
    }

    /**
     * Makes every row clickable (tr[data-pr-href]) and adds an accessible link in its first cell.
     * Rows where the action is hidden (visibleIf, grantedIf, a null route parameter) are not clickable.
     *
     * @throws InvalidArgumentException for POST actions (a row click is a plain GET navigation)
     */
    public function rowLink(?Action $action): static
    {
        if (null !== $action && $action->isPost()) {
            throw new InvalidArgumentException('rowLink() needs a GET action: a click on a row is a plain navigation. Use rowActions() for POST actions such as delete.');
        }
        $this->rowLink = $action;

        return $this;
    }

    /**
     * Appends actions shown in the table header (next to the title).
     */
    public function actions(Action|Dropdown ...$actions): static
    {
        foreach ($actions as $action) {
            $this->actions[] = $action;
        }

        return $this;
    }

    /**
     * Shows the pager below the table. The pager needs a total (Pagination::withTotal()).
     */
    public function pagination(?Pagination $pagination): static
    {
        $this->pagination = $pagination;

        return $this;
    }

    /**
     * Current sort: sortable headers link to the toggled direction and the sorted column gets aria-sort.
     */
    public function sort(?Sort $sort): static
    {
        $this->sort = $sort;

        return $this;
    }

    public function emptyMessage(string|TranslatableInterface|null $message): static
    {
        $this->emptyMessage = $message;

        return $this;
    }

    public function showTotal(bool $showTotal = true): static
    {
        $this->showTotal = $showTotal;

        return $this;
    }

    public function card(bool $card = true): static
    {
        $this->card = $card;

        return $this;
    }

    /**
     * Total number of rows: the pagination total, otherwise the number of rows when they are countable, else null.
     */
    public function getTotal(): ?int
    {
        if (null !== $this->pagination?->total) {
            return $this->pagination->total;
        }

        return is_countable($this->rows) ? \count($this->rows) : null;
    }

    /**
     * Whether the actions column is rendered (a static decision, so every row has the same number of cells).
     */
    public function hasRowActions(): bool
    {
        return [] !== $this->rowActions;
    }

    private function lastColumn(string $method): Column
    {
        $key = array_key_last($this->columns);
        if (null === $key) {
            throw new LogicException(\sprintf('TableBlock::%s() applies to the last added column: call column() or addColumn() first.', $method));
        }

        return $this->columns[$key];
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Table\Twig;

use PageRender\Action\ActionResolver;
use PageRender\Action\ResolvedAction;
use PageRender\Block\TableBlock;
use PageRender\Exception\LogicException;
use PageRender\Exception\UnreadablePathException;
use PageRender\Exception\UnrenderableValueException;
use PageRender\Security\AccessChecker;
use PageRender\Table\Column;
use PageRender\Value\Html;
use PageRender\Value\ValueRenderer;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;
use Twig\Markup;

/**
 * Table helpers for templates: cells (through the ValueRenderer escaping boundary), visible columns, row links.
 * Stateless: safe to share between tables and requests.
 */
final readonly class TableRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private ValueRenderer $renderer,
        private ActionResolver $actionResolver,
        private AccessChecker $accessChecker = new AccessChecker(),
    ) {
    }

    /**
     * Escaped Markup of one cell. A column without path renders its formatters with a null value (they get the row
     * from the context), or nothing when it has no formatters.
     */
    public function cell(Environment $env, Column $column, mixed $row): Markup
    {
        try {
            if (null === $column->path) {
                return [] === $column->formatters
                    ? Html::markup('')
                    : $this->renderer->render(null, $column->formatters, $row, true, null, $env);
            }

            return $this->renderer->renderPath($row, $column->path, $column->formatters, $env);
        } catch (UnreadablePathException $e) {
            throw new UnreadablePathException(\sprintf('Table column "%s": %s', $column->describe(), $e->getMessage()), 0, $e);
        } catch (UnrenderableValueException $e) {
            throw new UnrenderableValueException(\sprintf('Table column "%s": %s', $column->describe(), $e->getMessage()), 0, $e);
        }
    }

    /**
     * Columns the current user may see, in order (Column::grantedIf() checked without subject). Header and body
     * cells must both iterate this list. Also checks that every sortable column is allowed by the table sort.
     *
     * @return list<Column>
     *
     * @throws LogicException when a sortable column uses a field the table Sort does not allow
     */
    public function columns(TableBlock $block): array
    {
        $columns = [];
        foreach ($block->columns as $column) {
            if (null !== $column->grantedAttribute && !$this->accessChecker->isGranted($column->grantedAttribute)) {
                continue;
            }
            if (null !== $column->sortField && null !== $block->sort && !$block->sort->isAllowed($column->sortField)) {
                throw new LogicException(\sprintf(
                    'Table column "%s" is sortable by "%s", but the table Sort only allows "%s". Add the field to the allowed fields of Sort::fromRequest() or pass an allowed field to sortable().',
                    $column->describe(),
                    $column->sortField,
                    implode('", "', array_keys($block->sort->allowed)),
                ));
            }
            $columns[] = $column;
        }

        return $columns;
    }

    /**
     * The resolved row link of $row, or null when the table has no row link or the action is hidden for this row
     * (visibleIf, grantedIf with the row as subject, a route parameter resolving to null).
     *
     * @throws LogicException when the row link action was switched to POST after rowLink()
     */
    public function rowLink(TableBlock $block, mixed $row): ?ResolvedAction
    {
        $action = $block->rowLink;
        if (null === $action) {
            return null;
        }
        if ($action->isPost()) {
            throw new LogicException('The row link of a table must be a GET action: a click on a row is a plain navigation. Use rowActions() for POST actions.');
        }
        $resolved = $this->actionResolver->resolve($action, $row, true);

        return $resolved instanceof ResolvedAction ? $resolved : null;
    }
}

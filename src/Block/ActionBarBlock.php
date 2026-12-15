<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;

/**
 * A bar of buttons: a start group (left) and an end group (right).
 *
 *     ActionBarBlock::create()
 *         ->start(Action::back('app_user_index'))
 *         ->end(Action::edit('app_user_edit', ['id' => $user->getId()]), Action::delete('app_user_delete', ['id' => $user->getId()]));
 *
 * Hidden actions (visibleIf, grantedIf, ...) are removed; the whole bar is not rendered when nothing is left.
 * Actions are resolved without a row: pass concrete route parameters (Row::path() is for tables and details).
 */
final class ActionBarBlock extends AbstractBlock
{
    /** @var list<Action|Dropdown> */
    public private(set) array $startActions = [];
    /** @var list<Action|Dropdown> */
    public private(set) array $endActions = [];

    private function __construct()
    {
    }

    public static function create(): self
    {
        return new self();
    }

    public function getTemplate(): string
    {
        return '@PageRender/blocks/action_bar.html.twig';
    }

    /**
     * Appends actions to the start (left) group.
     */
    public function start(Action|Dropdown ...$actions): static
    {
        foreach ($actions as $action) {
            $this->startActions[] = $action;
        }

        return $this;
    }

    /**
     * Appends actions to the end (right) group.
     */
    public function end(Action|Dropdown ...$actions): static
    {
        foreach ($actions as $action) {
            $this->endActions[] = $action;
        }

        return $this;
    }
}

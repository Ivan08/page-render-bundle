<?php

declare(strict_types=1);

namespace PageRender\Twig;

use PageRender\Action\Action;
use PageRender\Action\ActionResolver;
use PageRender\Action\Dropdown;
use PageRender\Action\ResolvedAction;
use PageRender\Action\ResolvedDropdown;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class ActionRuntime implements RuntimeExtensionInterface
{
    public function __construct(private ActionResolver $resolver)
    {
    }

    public function action(Action|Dropdown|null $action): ResolvedAction|ResolvedDropdown|null
    {
        return null === $action ? null : $this->resolver->resolve($action);
    }

    /**
     * @param iterable<Action|Dropdown> $actions
     *
     * @return list<ResolvedAction|ResolvedDropdown>
     */
    public function actions(iterable $actions): array
    {
        return $this->resolver->resolveAll($actions);
    }

    public function rowAction(Action|Dropdown|null $action, mixed $row): ResolvedAction|ResolvedDropdown|null
    {
        return null === $action ? null : $this->resolver->resolve($action, $row, true);
    }

    /**
     * @param iterable<Action|Dropdown> $actions
     *
     * @return list<ResolvedAction|ResolvedDropdown>
     */
    public function rowActions(iterable $actions, mixed $row): array
    {
        return $this->resolver->resolveAll($actions, $row, true);
    }

    public function isGranted(?string $attribute, mixed $subject = null): bool
    {
        return $this->resolver->isGranted($attribute, $subject);
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Action;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A button that opens a menu of actions. Hidden when none of its actions is visible.
 */
final class Dropdown
{
    /** @var list<Action> */
    public private(set) array $items = [];
    public private(set) bool $iconOnly = false;
    /** @var (\Closure(mixed): bool)|null */
    public private(set) ?\Closure $visibleIf = null;

    private function __construct(
        public private(set) string|TranslatableInterface $label,
        public private(set) Icon|string|null $icon = Icon::ChevronDown,
        public private(set) Variant $variant = Variant::Secondary,
    ) {
    }

    public static function create(string|TranslatableInterface $label, Icon|string|null $icon = Icon::ChevronDown, Variant $variant = Variant::Secondary): self
    {
        return new self($label, $icon, $variant);
    }

    /**
     * Icon-only "more actions" menu (three dots) with the translated label "Actions"; typical for table rows.
     */
    public static function more(Action ...$actions): self
    {
        return new self(new TranslatableMessage('action.more', [], 'PageRenderBundle'), Icon::Dots)->iconOnly()->add(...$actions);
    }

    public function add(Action ...$actions): static
    {
        foreach ($actions as $action) {
            $this->items[] = $action;
        }

        return $this;
    }

    public function iconOnly(bool $iconOnly = true): static
    {
        $this->iconOnly = $iconOnly;

        return $this;
    }

    /**
     * @param (\Closure(mixed): bool)|null $condition
     */
    public function visibleIf(?\Closure $condition): static
    {
        $this->visibleIf = $condition;

        return $this;
    }
}

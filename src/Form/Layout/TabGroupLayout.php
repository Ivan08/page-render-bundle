<?php

declare(strict_types=1);

namespace PageRender\Form\Layout;

/**
 * A resolved group of tabs ([data-pr-tabs]): the top-level tabs of a tabbed form, or the vertical sub-tabs of a tab.
 */
final readonly class TabGroupLayout
{
    public const string HORIZONTAL = 'horizontal';
    public const string VERTICAL = 'vertical';

    /**
     * @param list<TabLayout> $tabs
     */
    public function __construct(
        /** DOM id of the [data-pr-tabs] element ("tabsId"). */
        public string $id,
        public string $orientation,
        /** Whether the group syncs the selected tab with the location hash (data-pr-tabs-hash). */
        public bool $hash,
        /** Accessible name of the tablist. */
        public string $label,
        public array $tabs,
        private ?string $activeId = null,
    ) {
    }

    /**
     * The tab shown first: the first tab with errors, otherwise the active tab, otherwise the first tab with a panel.
     * Call it after the panels are rendered (template tabs are marked while rendering).
     */
    public function selected(): ?TabLayout
    {
        $panels = $this->panels();
        foreach ($panels as $tab) {
            if ($tab->hasErrors) {
                return $tab;
            }
        }
        foreach ($panels as $tab) {
            if ($tab->id === $this->activeId) {
                return $tab;
            }
        }

        return $panels[0] ?? null;
    }

    /**
     * Tabs that have a panel (every tab except links).
     *
     * @return list<TabLayout>
     */
    public function panels(): array
    {
        return array_values(array_filter($this->tabs, static fn (TabLayout $tab): bool => !$tab->isLink()));
    }

    /**
     * Whether a tab of the group has errors.
     */
    public function hasErrors(): bool
    {
        foreach ($this->tabs as $tab) {
            if ($tab->hasErrors) {
                return true;
            }
        }

        return false;
    }
}

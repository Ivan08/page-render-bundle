<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Exception\InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Tabs with child blocks (WAI-ARIA tabs pattern, server-rendered, switched by page-render.js without Alpine).
 *
 *     TabsBlock::create()->id('land')
 *         ->tab(
 *             TabPanel::create('info', 'Info')->add(DetailsBlock::create($land)->field('Name', 'name')),
 *             TabPanel::create('lands', 'Lands')->count(\count($lands))->add(TableBlock::create($lands)->column('Name', 'name')),
 *         )
 *         ->active('lands');
 *
 * The tab selected by the server is: the first visible tab containing an invalid submitted form, otherwise the active
 * one (if visible), otherwise the first visible tab. DOM ids: "{blockId}-tab-{tabId}" and "{blockId}-panel-{tabId}";
 * set a stable block id with id(). With syncHash (on by default) the selected tab is kept in the location hash
 * ("#tab={tabId}", "#tab={outerTabId}/{tabId}" for nested hash-synced groups), so reloads and pagination links inside
 * a panel stay on the same tab at every level. Independent hash-synced groups of one page keep one comma-separated
 * entry each ("#tab=orders,seo/meta"); the tab ids of such groups must differ, as an entry finds its group by tab id.
 */
final class TabsBlock extends AbstractBlock implements ContainerBlockInterface
{
    /** @var list<TabPanel> */
    public private(set) array $panels = [];
    /** Id of the tab selected by default (null: the first one); checked when the block is rendered. */
    public private(set) ?string $activeTab = null;
    /** Whether the selected tab is synchronized with location.hash (data-pr-tabs-hash). */
    public private(set) bool $syncHash = true;
    /** Accessible name of the tab list (aria-label); null: the translated default "tabs.label". */
    public private(set) string|TranslatableInterface|null $label = null;

    private function __construct()
    {
    }

    public static function create(): self
    {
        return new self();
    }

    public function getTemplate(): string
    {
        return '@PageRender/blocks/tabs.html.twig';
    }

    /**
     * Appends tabs. Tab ids must be unique within the block.
     */
    public function tab(TabPanel ...$panels): static
    {
        foreach ($panels as $panel) {
            if (null !== $this->getPanel($panel->id)) {
                throw new InvalidArgumentException(\sprintf('Duplicate tab id "%s" in tabs "%s": every TabPanel needs a unique id.', $panel->id, $this->getId()));
            }
            $this->panels[] = $panel;
        }

        return $this;
    }

    /**
     * Selects a tab by default; may be called before or after tab(). The id must exist when the block is rendered.
     */
    public function active(?string $id): static
    {
        if (null !== $id) {
            self::assertValidId($id);
        }
        $this->activeTab = $id;

        return $this;
    }

    /**
     * Keeps the selected tab in location.hash ("#tab={tabId}", a path for nested groups, one comma-separated entry per
     * independent top-level group: "#tab=orders,seo/meta"). On by default.
     */
    public function syncHash(bool $sync = true): static
    {
        $this->syncHash = $sync;

        return $this;
    }

    /**
     * Accessible name of the tab list (aria-label). Set it when a page has several tab groups.
     */
    public function label(string|TranslatableInterface|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getPanel(string $id): ?TabPanel
    {
        foreach ($this->panels as $panel) {
            if ($panel->id === $id) {
                return $panel;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function getPanelIds(): array
    {
        return array_map(static fn (TabPanel $panel): string => $panel->id, $this->panels);
    }

    /**
     * Id of the tab selected on the server: the first tab with an invalid submitted form, otherwise the active tab,
     * otherwise the first tab. Only tabs listed in $visibleIds are considered (all tabs when null).
     *
     * @param iterable<string>|null $visibleIds ids of the tabs that are rendered (e.g. after grantedIf checks)
     *
     * @throws InvalidArgumentException when active() names a tab that was never added
     */
    public function selectedId(?iterable $visibleIds = null): ?string
    {
        if (null !== $this->activeTab && null === $this->getPanel($this->activeTab)) {
            throw new InvalidArgumentException(\sprintf('TabsBlock::active("%s") in tabs "%s": there is no such tab. Known tabs: %s.', $this->activeTab, $this->getId(), [] === $this->panels ? 'none' : '"'.implode('", "', $this->getPanelIds()).'"'));
        }
        $visible = [];
        foreach ($this->panels as $panel) {
            $visible[$panel->id] = $panel;
        }
        if (null !== $visibleIds) {
            $allowed = [];
            foreach ($visibleIds as $id) {
                $allowed[$id] = true;
            }
            $visible = array_intersect_key($visible, $allowed);
        }
        if ([] === $visible) {
            return null;
        }
        foreach ($visible as $id => $panel) {
            if ($panel->hasErrors()) {
                return (string) $id;
            }
        }
        if (null !== $this->activeTab && isset($visible[$this->activeTab])) {
            return $this->activeTab;
        }

        return (string) array_key_first($visible);
    }

    /**
     * All child blocks of all panels, panel by panel, in order (lazy panels have none).
     *
     * @return \Generator<int, BlockInterface>
     */
    public function getChildren(): iterable
    {
        foreach ($this->panels as $panel) {
            foreach ($panel->blocks as $block) {
                yield $block;
            }
        }
    }
}

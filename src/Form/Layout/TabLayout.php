<?php

declare(strict_types=1);

namespace PageRender\Form\Layout;

use PageRender\Action\Icon;

/**
 * A resolved tab of a tabbed form (rows, vertical sub-tabs, a link or a template).
 */
final class TabLayout
{
    public const string KIND_ROWS = 'rows';
    public const string KIND_TABS = 'tabs';
    public const string KIND_LINK = 'link';
    public const string KIND_TEMPLATE = 'template';

    /** Whether a field in this tab has errors (template tabs are marked while they are rendered). */
    public private(set) bool $hasErrors;

    /**
     * @param list<RowLayout>      $rows
     * @param array<string, mixed> $vars template variables (KIND_TEMPLATE)
     */
    public function __construct(
        public readonly string $id,
        /** Translated label. */
        public readonly string $label,
        public readonly Icon|string|null $icon,
        public readonly string $kind,
        /** DOM id of the tab element: "{tabsId}-tab-{id}". */
        public readonly string $tabDomId,
        /** DOM id of the panel: "{tabsId}-panel-{id}". */
        public readonly string $panelDomId,
        public readonly array $rows = [],
        public readonly ?TabGroupLayout $group = null,
        public readonly ?string $url = null,
        public readonly ?string $template = null,
        public readonly array $vars = [],
        bool $hasErrors = false,
    ) {
        $this->hasErrors = $hasErrors;
    }

    /**
     * Whether the tab is a link (LinkTab) without a panel.
     */
    public function isLink(): bool
    {
        return self::KIND_LINK === $this->kind;
    }

    /**
     * Marks the tab as containing errors (used for template tabs after their content is rendered).
     */
    public function markErrors(bool $hasErrors = true): void
    {
        $this->hasErrors = $this->hasErrors || $hasErrors;
    }
}

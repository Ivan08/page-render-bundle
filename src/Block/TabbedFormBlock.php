<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Form\AbstractFormBlock;
use PageRender\Form\Field;
use PageRender\Form\LinkTab;
use PageRender\Form\Row;
use PageRender\Form\Tab;
use PageRender\Form\TemplateTab;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * A form split into tabs (WAI-ARIA tabs, switched by page-render.js), with optional header rows above the tabs.
 *
 *     TabbedFormBlock::create($form)
 *         ->header(Row::create('title', 'status'))
 *         ->tab(
 *             Tab::create('main', 'Main')->rows('body', Row::create('publishedAt', 'author')),
 *             Tab::create('i18n', 'Translations')->tabs(VerticalTab::create('ru', 'RU')->rows('titleRu')),
 *             TemplateTab::create('preview', 'Preview', 'admin/item/_preview.html.twig'),
 *             LinkTab::create('history', 'History', Action::link('History', 'app_item_history', ['id' => $id])),
 *         )
 *         ->cancel(Action::cancel('app_item_index'))
 *         ->secondary(Action::delete('app_item_delete', ['id' => $id]));
 *
 * The tab shown first is the first one containing a field with errors, otherwise active(), otherwise the first tab.
 * Tabs with errors are marked (data-pr-tab-error and a red dot). The selected tab is kept in the location hash
 * ("#tab=main", "#tab={outer}/{inner}" inside another hash-synced tab group) unless syncHash(false); with several
 * independent hash-synced groups on a page each keeps its own comma-separated entry ("#tab=main,orders"). Fields that
 * are not placed are rendered after the tabs (form_rest()).
 */
final class TabbedFormBlock extends AbstractFormBlock
{
    public const string TEMPLATE = '@PageRender/blocks/tabbed_form.html.twig';

    /** @var list<Row> rows above the tabs */
    public private(set) array $header = [];
    /** @var list<Tab|LinkTab|TemplateTab> */
    public private(set) array $tabs = [];
    /** Tab selected when no tab has errors (null: the first tab). */
    public private(set) ?string $activeTab = null;
    /** Whether the selected tab is synchronized with the location hash (data-pr-tabs-hash). */
    public private(set) bool $syncHash = true;

    /**
     * A form split into tabs: header rows above the tabs, Tab / LinkTab / TemplateTab, fields that are not placed
     * after the tabs, the footer below.
     *
     * @param FormInterface<covariant mixed>|FormView $form the root form (preferred: the view is created once) or its root view
     */
    public static function create(FormInterface|FormView $form): self
    {
        return new self($form, new TranslatableMessage('action.save', [], 'PageRenderBundle'));
    }

    /**
     * blocks/tabbed_form.html.twig.
     */
    public function getTemplate(): string
    {
        return self::TEMPLATE;
    }

    /**
     * Rows above the tabs (always visible); a field name or a Field is a single-field row.
     */
    public function header(Row|Field|string ...$rows): static
    {
        foreach ($rows as $row) {
            $this->header[] = Row::of($row);
        }

        return $this;
    }

    /**
     * @throws InvalidArgumentException when a tab id is used twice
     */
    public function tab(Tab|LinkTab|TemplateTab ...$tabs): static
    {
        foreach ($tabs as $tab) {
            foreach ($this->tabs as $existing) {
                if ($existing->id === $tab->id) {
                    throw new InvalidArgumentException(\sprintf('The form already has a tab with id "%s": tab ids must be unique.', $tab->id));
                }
            }
            $this->tabs[] = $tab;
        }

        return $this;
    }

    /**
     * Tab shown first when no tab has errors. The id must exist when the block is rendered (LinkTabs cannot be active).
     */
    public function active(?string $tabId): static
    {
        if (null !== $tabId) {
            self::assertValidId($tabId);
        }
        $this->activeTab = $tabId;

        return $this;
    }

    /**
     * Keeps the selected tab in the location hash ("#tab={id}", a path through enclosing hash-synced groups, one
     * comma-separated entry per independent top-level group: "#tab=main,orders"), so a reload or a redirect back shows
     * the same tab.
     */
    public function syncHash(bool $sync = true): static
    {
        $this->syncHash = $sync;

        return $this;
    }

    /**
     * Fields of the header, of the tabs and of their vertical sub-tabs.
     *
     * @return iterable<Field>
     */
    public function getConfiguredFields(): iterable
    {
        foreach ($this->header as $row) {
            yield from $row->fields;
        }
        foreach ($this->tabs as $tab) {
            if (!$tab instanceof Tab) {
                continue;
            }
            foreach ($tab->rows as $row) {
                yield from $row->fields;
            }
            foreach ($tab->tabs as $verticalTab) {
                foreach ($verticalTab->rows as $row) {
                    yield from $row->fields;
                }
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Exception\InvalidArgumentException;
use PageRender\Exception\LogicException;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A tab of a TabbedFormBlock with form rows, or with vertical sub-tabs (not both).
 *
 *     Tab::create('main', 'Main')->icon(Icon::Edit)->rows(Row::create('title', 'slug'), 'body')
 *     Tab::create('i18n', 'Translations')->tabs(VerticalTab::create('ru', 'RU')->rows('titleRu'), ...)
 */
final class Tab extends AbstractTab
{
    /** @var list<Row> */
    public private(set) array $rows = [];
    /** @var list<VerticalTab> */
    public private(set) array $tabs = [];

    /**
     * A tab with rows of fields, or with vertical sub-tabs.
     *
     * @throws InvalidArgumentException when the id does not match AbstractBlock::ID_PATTERN
     */
    public static function create(string $id, string|TranslatableInterface $label): self
    {
        return new self($id, $label);
    }

    /**
     * Adds rows; a field name or a Field is a single-field row.
     *
     * @throws LogicException when the tab already has vertical sub-tabs
     */
    public function rows(Row|Field|string ...$rows): static
    {
        if ([] !== $this->tabs && [] !== $rows) {
            throw new LogicException(\sprintf('Tab "%s" already has vertical sub-tabs: put the rows into a VerticalTab (a tab holds either rows or sub-tabs).', $this->id));
        }
        foreach ($rows as $row) {
            $this->rows[] = Row::of($row);
        }

        return $this;
    }

    /**
     * Adds vertical sub-tabs.
     *
     * @throws LogicException            when the tab already has rows
     * @throws InvalidArgumentException when a sub-tab id is used twice in this tab
     */
    public function tabs(VerticalTab ...$tabs): static
    {
        if ([] !== $this->rows && [] !== $tabs) {
            throw new LogicException(\sprintf('Tab "%s" already has rows: move them into a VerticalTab (a tab holds either rows or sub-tabs).', $this->id));
        }
        foreach ($tabs as $tab) {
            foreach ($this->tabs as $existing) {
                if ($existing->id === $tab->id) {
                    throw new InvalidArgumentException(\sprintf('Tab "%s" already has a sub-tab with id "%s": sub-tab ids must be unique within a tab.', $this->id, $tab->id));
                }
            }
            $this->tabs[] = $tab;
        }

        return $this;
    }
}

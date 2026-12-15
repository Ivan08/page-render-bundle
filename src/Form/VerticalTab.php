<?php

declare(strict_types=1);

namespace PageRender\Form;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A sub-tab inside a Tab, shown as a vertical list next to its panel.
 *
 *     Tab::create('content', 'Content')->tabs(
 *         VerticalTab::create('ru', 'Russian')->rows('titleRu', 'bodyRu'),
 *         VerticalTab::create('en', 'English')->rows('titleEn', 'bodyEn'),
 *     )
 *
 * Ids must be unique among the sub-tabs of one Tab (DOM ids are prefixed with the parent tab id).
 */
final class VerticalTab extends AbstractTab
{
    /** @var list<Row> */
    public private(set) array $rows = [];

    /**
     * A vertical sub-tab of a Tab.
     *
     * @throws \PageRender\Exception\InvalidArgumentException when the id does not match AbstractBlock::ID_PATTERN
     */
    public static function create(string $id, string|TranslatableInterface $label): self
    {
        return new self($id, $label);
    }

    /**
     * Adds rows; a field name or a Field is a single-field row.
     */
    public function rows(Row|Field|string ...$rows): static
    {
        foreach ($rows as $row) {
            $this->rows[] = Row::of($row);
        }

        return $this;
    }
}

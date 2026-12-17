<?php

declare(strict_types=1);

namespace PageRender\Form;

use PageRender\Action\Icon;
use PageRender\Block\AbstractBlock;
use PageRender\Exception\InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Common part of the tabs of a TabbedFormBlock: id, label and icon.
 *
 * The id must match AbstractBlock::ID_PATTERN (letter first, then letters, digits, "_", "-"). It is used in DOM ids
 * ("{tabsId}-tab-{id}", "{tabsId}-panel-{id}") and in the location hash ("#tab={id}", or a path "#tab={outer}/{id}" for nested groups;
 * one comma-separated entry per independent hash-synced group of the page, so the ids differ between such groups).
 */
abstract class AbstractTab
{
    public private(set) string $id;
    public private(set) string|TranslatableInterface $label;
    public private(set) Icon|string|null $icon = null;

    protected function __construct(string $id, string|TranslatableInterface $label)
    {
        AbstractBlock::assertValidId($id);
        $this->id = $id;
        $this->label = $label;
    }

    /**
     * Icon shown before the label: an Icon case or the name of an application icon (see components/icons.html.twig).
     */
    public function icon(Icon|string|null $icon): static
    {
        if (\is_string($icon) && 1 !== preg_match(Icon::NAME_PATTERN, $icon)) {
            throw new InvalidArgumentException(\sprintf('Invalid icon name "%s" for tab "%s": use lowercase letters, digits and dashes.', $icon, $this->id));
        }
        $this->icon = $icon;

        return $this;
    }
}

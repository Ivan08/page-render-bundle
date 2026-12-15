<?php

declare(strict_types=1);

namespace PageRender\Block;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A card with a header (title, description, actions) around child blocks.
 *
 *     SectionBlock::create('Billing')
 *         ->description('Invoices of the last 12 months')
 *         ->actions(Action::link('Export', 'app_invoice_export'))
 *         ->add(TableBlock::create($invoices)->column('Number', 'number'));
 *
 * Children are rendered in order with page_render_block() (isolated context). Header actions are resolved without
 * a row.
 */
final class SectionBlock extends AbstractBlock implements ContainerBlockInterface
{
    public private(set) string|TranslatableInterface|null $title;
    public private(set) string|TranslatableInterface|null $description = null;
    /** @var list<Action|Dropdown> */
    public private(set) array $actions = [];
    /** @var list<BlockInterface> */
    public private(set) array $blocks = [];

    private function __construct(string|TranslatableInterface|null $title)
    {
        $this->title = $title;
    }

    /**
     * @param string|TranslatableInterface|null $title card title (null: a card without title)
     */
    public static function create(string|TranslatableInterface|null $title = null): self
    {
        return new self($title);
    }

    public function getTemplate(): string
    {
        return '@PageRender/blocks/section.html.twig';
    }

    public function title(string|TranslatableInterface|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function description(string|TranslatableInterface|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function actions(Action|Dropdown ...$actions): static
    {
        foreach ($actions as $action) {
            $this->actions[] = $action;
        }

        return $this;
    }

    public function add(BlockInterface ...$blocks): static
    {
        foreach ($blocks as $block) {
            $this->blocks[] = $block;
        }

        return $this;
    }

    /**
     * @return list<BlockInterface>
     */
    public function getChildren(): iterable
    {
        return $this->blocks;
    }
}

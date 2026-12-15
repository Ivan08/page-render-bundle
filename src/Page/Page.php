<?php

declare(strict_types=1);

namespace PageRender\Page;

use PageRender\Action\Action;
use PageRender\Action\Dropdown;
use PageRender\Block\AbstractBlock;
use PageRender\Block\BlockInterface;
use PageRender\Block\ContainerBlockInterface;
use PageRender\Exception\InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A page built from blocks. Return it from a controller (the kernel.view listener renders it)
 * or render it explicitly with PageRenderer.
 *
 *     return Page::create('Users')
 *         ->breadcrumb('Users')
 *         ->actions(Action::create('app_user_new'))
 *         ->add(TableBlock::create($users)->column('Name', 'name'));
 */
final class Page
{
    /** Template variable names that Page::with() cannot override. */
    public const array RESERVED_VARIABLES = ['page', 'block', 'page_render', 'layout', 'app', '_self', '_context', '_charset'];

    public private(set) string|TranslatableInterface $title;
    public private(set) ?string $activeMenu = null;
    public private(set) Breadcrumbs $breadcrumbs;
    /** Whether the configured root breadcrumb ("page_render.breadcrumbs.root") is prepended. */
    public private(set) bool $rootBreadcrumb = true;
    /** @var list<Action|Dropdown> header actions */
    public private(set) array $actions = [];
    /** @var list<BlockInterface> */
    public private(set) array $blocks = [];
    /** @var list<string> */
    public private(set) array $stylesheets = [];
    /** @var list<string> */
    public private(set) array $scripts = [];
    public private(set) ?string $turboFrame = null;
    /** @var array<string, mixed> */
    public private(set) array $vars = [];
    /** Overrides the configured page template ("page_render.template") for this page. */
    public private(set) ?string $template = null;
    /** Explicit HTTP status (otherwise 200, or 422 for an invalid submitted form). */
    public private(set) ?int $status = null;

    private function __construct(string|TranslatableInterface $title)
    {
        $this->title = $title;
        $this->breadcrumbs = new Breadcrumbs();
    }

    public static function create(string|TranslatableInterface $title): self
    {
        return new self($title);
    }

    public function title(string|TranslatableInterface $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Key of the active menu item; exposed to the layout as page.activeMenu.
     */
    public function activeMenu(?string $key): static
    {
        $this->activeMenu = $key;

        return $this;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function breadcrumb(string|TranslatableInterface $label, ?string $route = null, array $params = [], ?string $url = null): static
    {
        $this->breadcrumbs->add($label, $route, $params, $url);

        return $this;
    }

    public function withoutRootBreadcrumb(): static
    {
        $this->rootBreadcrumb = false;

        return $this;
    }

    /**
     * Buttons in the page header (next to the title).
     */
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

    public function stylesheet(string ...$paths): static
    {
        foreach ($paths as $path) {
            if (!\in_array($path, $this->stylesheets, true)) {
                $this->stylesheets[] = $path;
            }
        }

        return $this;
    }

    public function script(string ...$paths): static
    {
        foreach ($paths as $path) {
            if (!\in_array($path, $this->scripts, true)) {
                $this->scripts[] = $path;
            }
        }

        return $this;
    }

    /**
     * Wraps the page content in <turbo-frame id="..." target="_top">. A request with a matching "Turbo-Frame" header gets
     * only the frame. Pagination, sort links and filter forms navigate inside the frame (data-turbo-frame); every other
     * link opens the whole page. Add data-turbo-frame="{id}" to keep another link in the frame.
     */
    public function turboFrame(?string $id): static
    {
        if (null !== $id) {
            AbstractBlock::assertValidId($id);
        }
        $this->turboFrame = $id;

        return $this;
    }

    /**
     * Extra template variable for the layout and block templates.
     */
    public function with(string $name, mixed $value): static
    {
        if (\in_array($name, self::RESERVED_VARIABLES, true) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException(\sprintf('"%s" cannot be used as a page variable name (reserved or invalid).', $name));
        }
        $this->vars[$name] = $value;

        return $this;
    }

    public function template(?string $template): static
    {
        $this->template = $template;

        return $this;
    }

    public function status(?int $status): static
    {
        if (null !== $status && ($status < 100 || $status > 599)) {
            throw new InvalidArgumentException(\sprintf('Invalid HTTP status %d.', $status));
        }
        $this->status = $status;

        return $this;
    }

    /**
     * Depth-first walk over all blocks, including children of container blocks.
     *
     * @return \Generator<int, BlockInterface>
     */
    public function walkBlocks(): \Generator
    {
        $stack = array_reverse($this->blocks);
        while ([] !== $stack) {
            $block = array_pop($stack);
            yield $block;
            if ($block instanceof ContainerBlockInterface) {
                $children = [];
                foreach ($block->getChildren() as $child) {
                    $children[] = $child;
                }
                foreach (array_reverse($children) as $child) {
                    $stack[] = $child;
                }
            }
        }
    }

    public function findBlock(string $id): ?BlockInterface
    {
        foreach ($this->walkBlocks() as $block) {
            if ($block->getId() === $id) {
                return $block;
            }
        }

        return null;
    }
}

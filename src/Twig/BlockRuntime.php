<?php

declare(strict_types=1);

namespace PageRender\Twig;

use PageRender\Block\BlockInterface;
use PageRender\Page\Page;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;
use Twig\Markup;

/**
 * page_render_block(block): renders a block template in an isolated context.
 *
 * The block template receives exactly: "block", "page" (Page|null), "page_render" (the page view model or null)
 * and the page variables added with Page::with(). Nothing else leaks from the calling template.
 */
final class BlockRuntime implements RuntimeExtensionInterface
{
    /**
     * @param array<string, mixed> $context
     * @param array<string, mixed> $variables extra variables for this block only (cannot override block/page/page_render)
     */
    public function renderBlock(Environment $env, array $context, ?BlockInterface $block, array $variables = []): Markup
    {
        if (null === $block) {
            return new Markup('', $env->getCharset());
        }

        $page = ($context['page'] ?? null) instanceof Page ? $context['page'] : null;

        return new Markup($env->render($block->getTemplate(), self::variables($block, $page, $context['page_render'] ?? null, $variables)), $env->getCharset());
    }

    /**
     * @param array<string, mixed> $variables
     *
     * @return array<string, mixed>
     */
    public static function variables(BlockInterface $block, ?Page $page, mixed $pageView = null, array $variables = []): array
    {
        return array_replace(null !== $page ? $page->vars : [], $variables, [
            'block' => $block,
            'page' => $page,
            'page_render' => $pageView,
        ]);
    }
}

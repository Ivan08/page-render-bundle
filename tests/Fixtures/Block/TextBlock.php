<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Block;

use PageRender\Block\AbstractBlock;

/**
 * Simplest block for tests: prints its text (escaped) in a <p>. Another template may be given (e.g. one printing page variables).
 */
final class TextBlock extends AbstractBlock
{
    public function __construct(
        public private(set) string $text = '',
        private readonly string $template = 'rendering/text_block.html.twig',
    ) {
    }

    public static function create(string $text, string $template = 'rendering/text_block.html.twig'): self
    {
        return new self($text, $template);
    }

    public function getTemplate(): string
    {
        return $this->template;
    }
}

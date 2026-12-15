<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Block;

use PageRender\Block\AbstractBlock;
use PageRender\Block\FormAwareBlockInterface;
use Symfony\Component\Form\FormView;

/**
 * Minimal form block: renders a FormView with the default Symfony form theme.
 */
final class FormViewBlock extends AbstractBlock implements FormAwareBlockInterface
{
    public function __construct(private readonly FormView $formView)
    {
    }

    public function getFormView(): FormView
    {
        return $this->formView;
    }

    public function getTemplate(): string
    {
        return 'rendering/form_block.html.twig';
    }
}

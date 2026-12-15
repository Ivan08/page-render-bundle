<?php

declare(strict_types=1);

namespace PageRender\Tests\Unit\Details\Fixture;

use PageRender\Block\AbstractBlock;
use PageRender\Block\FormAwareBlockInterface;
use Symfony\Component\Form\FormView;

/**
 * A form-aware block (stands in for FormBlock) used to test tab error detection.
 */
final class FormViewBlock extends AbstractBlock implements FormAwareBlockInterface
{
    public function __construct(private readonly FormView $view)
    {
    }

    public static function withValidity(bool $valid): self
    {
        $view = new FormView();
        $view->vars['valid'] = $valid;
        $view->vars['submitted'] = true;

        return new self($view);
    }

    public function getFormView(): FormView
    {
        return $this->view;
    }

    public function getTemplate(): string
    {
        return 'details/form_view_block.html.twig';
    }
}

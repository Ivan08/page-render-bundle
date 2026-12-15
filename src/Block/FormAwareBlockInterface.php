<?php

declare(strict_types=1);

namespace PageRender\Block;

use Symfony\Component\Form\FormView;

/**
 * A block that renders a Symfony form. A submitted invalid form turns the page response into HTTP 422.
 */
interface FormAwareBlockInterface extends BlockInterface
{
    public function getFormView(): FormView;
}

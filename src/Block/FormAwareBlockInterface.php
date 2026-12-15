<?php

declare(strict_types=1);

namespace PageRender\Block;

use Symfony\Component\Form\FormView;

/**
 * A block that renders a Symfony form. A submitted invalid form turns the page response into HTTP 422.
 *
 * getFormView() must always return the same FormView instance (create it once from a FormInterface and cache it):
 * the renderer reads it to compute the status and the template renders it; Symfony renders a view only once.
 */
interface FormAwareBlockInterface extends BlockInterface
{
    public function getFormView(): FormView;
}

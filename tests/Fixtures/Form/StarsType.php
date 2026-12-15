<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;

/**
 * Custom FormType whose widget block ("fixture_stars_widget") lives in an application form theme
 * (tests/Fixtures/templates/form/app_theme.html.twig).
 *
 * @extends AbstractType<int>
 */
final class StarsType extends AbstractType
{
    public function getParent(): string
    {
        return IntegerType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'fixture_stars';
    }
}

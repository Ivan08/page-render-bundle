<?php

declare(strict_types=1);

namespace PageRender\Action;

/**
 * Visual variant of buttons and badges. Classes live in templates/components/_theme.html.twig.
 */
enum Variant: string
{
    case Primary = 'primary';
    case Secondary = 'secondary';
    case Success = 'success';
    case Danger = 'danger';
    case Warning = 'warning';
    case Info = 'info';
}

<?php

declare(strict_types=1);

namespace PageRender\Table;

/**
 * Horizontal alignment of a table column (header and cells).
 */
enum Align: string
{
    case Left = 'left';
    case Center = 'center';
    case Right = 'right';
}

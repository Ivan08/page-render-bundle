<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Model;

enum Status: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}

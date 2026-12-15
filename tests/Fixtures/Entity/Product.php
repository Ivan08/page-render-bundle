<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Doctrine entity used by DoctrinePaginator tests (sqlite in memory).
 */
#[ORM\Entity]
#[ORM\Table(name: 'product')]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(type: 'string', length: 100)]
        public string $name,
        #[ORM\Column(type: 'integer')]
        public int $price,
        #[ORM\Column(type: 'string', length: 20)]
        public string $category = 'default',
    ) {
    }
}

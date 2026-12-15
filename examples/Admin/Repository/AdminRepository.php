<?php

declare(strict_types=1);

namespace App\Admin\Repository;

use App\Admin\Entity\Admin;
use App\Admin\Entity\AdminStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Admin>
 */
final class AdminRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Admin::class);
    }

    /**
     * The list query: filtering only. Sorting and pagination are added by DoctrinePaginator.
     */
    public function createListQueryBuilder(?AdminStatus $status): QueryBuilder
    {
        $qb = $this->createQueryBuilder('a')->orderBy('a.id', 'DESC');
        if (null !== $status) {
            $qb->andWhere('a.status = :status')->setParameter('status', $status);
        }

        return $qb;
    }
}

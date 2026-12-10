<?php

declare(strict_types=1);

namespace App\Sync\Repository;

use App\Sync\Entity\IntegrityRule;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<IntegrityRule> */
class IntegrityRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IntegrityRule::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Anomaly\Repository;

use App\Anomaly\Entity\AnomalyType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AnomalyType> */
class AnomalyTypeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AnomalyType::class);
    }
}

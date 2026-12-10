<?php

declare(strict_types=1);

namespace App\Sync\Repository;

use App\Sync\Entity\DataQualityFlag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<DataQualityFlag> */
class DataQualityFlagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DataQualityFlag::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Analytics\Repository;

use App\Analytics\Entity\ModelEstimate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ModelEstimate> */
class ModelEstimateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModelEstimate::class);
    }
}

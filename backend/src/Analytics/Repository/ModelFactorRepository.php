<?php

declare(strict_types=1);

namespace App\Analytics\Repository;

use App\Analytics\Entity\ModelFactor;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ModelFactor> */
class ModelFactorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModelFactor::class);
    }
}

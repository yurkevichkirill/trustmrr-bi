<?php

declare(strict_types=1);

namespace App\Analytics\Repository;

use App\Analytics\Entity\ModelCoefficient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ModelCoefficient> */
class ModelCoefficientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModelCoefficient::class);
    }
}

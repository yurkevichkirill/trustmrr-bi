<?php

declare(strict_types=1);

namespace App\Analytics\Repository;

use App\Analytics\Entity\AnalyticModel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AnalyticModel> */
class AnalyticModelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AnalyticModel::class);
    }
}

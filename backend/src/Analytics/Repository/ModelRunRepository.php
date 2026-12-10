<?php

declare(strict_types=1);

namespace App\Analytics\Repository;

use App\Analytics\Entity\ModelRun;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ModelRun> */
class ModelRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModelRun::class);
    }
}

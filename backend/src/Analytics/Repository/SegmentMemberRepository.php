<?php

declare(strict_types=1);

namespace App\Analytics\Repository;

use App\Analytics\Entity\SegmentMember;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SegmentMember> */
class SegmentMemberRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SegmentMember::class);
    }
}

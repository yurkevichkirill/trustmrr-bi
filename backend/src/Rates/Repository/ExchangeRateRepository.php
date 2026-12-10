<?php

declare(strict_types=1);

namespace App\Rates\Repository;

use App\Rates\Entity\ExchangeRate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ExchangeRate> */
class ExchangeRateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExchangeRate::class);
    }

    /** Последний известный курс на дату или раньше. */
    public function latestOnOrBefore(string $currency, \DateTimeImmutable $date): ?ExchangeRate
    {
        return $this->createQueryBuilder('r')
            ->where('r.currencyCode = :c')->andWhere('r.rateDate <= :d')
            ->setParameter('c', $currency)->setParameter('d', $date->setTime(0, 0), 'date_immutable')
            ->orderBy('r.rateDate', 'DESC')->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }
}

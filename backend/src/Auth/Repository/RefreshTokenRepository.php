<?php

declare(strict_types=1);

namespace App\Auth\Repository;

use App\Auth\Entity\RefreshToken;
use App\Auth\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<RefreshToken> */
class RefreshTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RefreshToken::class);
    }

    /** Отзыв всех действующих токенов пользователя одним запросом (выход везде, блокировка, кража). */
    public function revokeAllForUser(User $user): int
    {
        return $this->createQueryBuilder('t')
            ->update()
            ->set('t.revokedAt', ':now')
            ->where('t.user = :user')->andWhere('t.revokedAt IS NULL')
            ->setParameter('now', new \DateTimeImmutable(), 'datetimetz_immutable')
            ->setParameter('user', $user)
            ->getQuery()->execute();
    }
}

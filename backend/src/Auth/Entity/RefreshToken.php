<?php

declare(strict_types=1);

namespace App\Auth\Entity;

use App\Auth\Repository\RefreshTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Refresh-токен с ротацией (раздел 5.1 модели). В БД хранится только SHA-256 хеш токена.
 * Состояние вычисляется по полям: ACTIVE, USED, REVOKED, EXPIRED.
 */
#[ORM\Entity(repositoryClass: RefreshTokenRepository::class)]
#[ORM\Table(name: 'refresh_tokens')]
#[ORM\Index(name: 'idx_refresh_tokens_user', columns: ['user_id'])]
class RefreshToken
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $issuedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $usedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $revokedAt = null;

    #[ORM\OneToOne, ORM\JoinColumn(name: 'replaced_by_id', nullable: true, onDelete: 'SET NULL')]
    public private(set) ?RefreshToken $replacedBy = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,
        #[ORM\Column(type: Types::STRING, length: 64, unique: true, options: ['fixed' => true])]
        public private(set) string $tokenHash,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $expiresAt,
    ) {
        $this->issuedAt = new \DateTimeImmutable();
    }

    public function isActive(\DateTimeImmutable $now): bool
    {
        return null === $this->usedAt && null === $this->revokedAt && $this->expiresAt > $now;
    }

    public function isUsed(): bool
    {
        return null !== $this->usedAt;
    }

    public function markUsed(RefreshToken $replacement): void
    {
        $this->usedAt = new \DateTimeImmutable();
        $this->replacedBy = $replacement;
    }

    public function revoke(): void
    {
        $this->revokedAt ??= new \DateTimeImmutable();
    }
}

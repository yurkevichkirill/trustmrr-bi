<?php

declare(strict_types=1);

namespace App\Catalog\Entity;

use App\Auth\Entity\User;
use App\Catalog\Repository\WatchlistItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Элемент избранного аналитика (UC-13): связь M:N пользователей и стартапов с заметкой. */
#[ORM\Entity(repositoryClass: WatchlistItemRepository::class)]
#[ORM\Table(name: 'watchlist_items')]
class WatchlistItem
{
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $addedAt;

    public function __construct(
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Startup $startup,
        #[ORM\Column(length: 1000, nullable: true)]
        public ?string $note = null,
    ) {
        $this->addedAt = new \DateTimeImmutable();
    }
}

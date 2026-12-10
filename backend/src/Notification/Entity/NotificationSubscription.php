<?php

declare(strict_types=1);

namespace App\Notification\Entity;

use App\Anomaly\Entity\AnomalyType;
use App\Auth\Entity\User;
use App\Catalog\Entity\Category;
use App\Notification\Enum\NotificationChannel;
use App\Notification\Repository\NotificationSubscriptionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Подписка аналитика на уведомления о новых аномалиях (UC-14). category = null — все категории. */
#[ORM\Entity(repositoryClass: NotificationSubscriptionRepository::class)]
#[ORM\Table(name: 'notification_subscriptions')]
#[ORM\Index(name: 'idx_subscriptions_type_active', columns: ['anomaly_type_id', 'is_active'])]
class NotificationSubscription
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public AnomalyType $anomalyType,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        public ?Category $category = null,
        #[ORM\Column(options: ['default' => false])]
        public bool $watchlistOnly = false,
        #[ORM\Column(length: 8, enumType: NotificationChannel::class, options: ['default' => 'IN_APP'])]
        public NotificationChannel $channel = NotificationChannel::InApp,
        #[ORM\Column(options: ['default' => true])]
        public bool $isActive = true,
    ) {
    }
}

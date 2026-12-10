<?php

declare(strict_types=1);

namespace App\Notification\Entity;

use App\Anomaly\Entity\Anomaly;
use App\Auth\Entity\User;
use App\Notification\Enum\NotificationKind;
use App\Notification\Enum\NotificationStatus;
use App\Notification\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Уведомление пользователя. UNIQUE(user_id, anomaly_id) защищает от дублей при повторной доставке Kafka. */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'notifications')]
#[ORM\UniqueConstraint(name: 'uq_notifications_user_anomaly', columns: ['user_id', 'anomaly_id'])]
#[ORM\Index(name: 'idx_notifications_user_read', columns: ['user_id', 'read_at'])]
class Notification
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\Column(length: 16, enumType: NotificationStatus::class)]
    public private(set) NotificationStatus $status = NotificationStatus::Created;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $readAt = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,
        #[ORM\Column(length: 16, enumType: NotificationKind::class)]
        public private(set) NotificationKind $kind,
        #[ORM\Column(length: 255)]
        public private(set) string $title,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        public private(set) ?Anomaly $anomaly = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function markSent(): void
    {
        $this->status = NotificationStatus::Sent;
        $this->sentAt = new \DateTimeImmutable();
    }

    public function markRead(): void
    {
        $this->status = NotificationStatus::Read;
        $this->readAt ??= new \DateTimeImmutable();
    }
}

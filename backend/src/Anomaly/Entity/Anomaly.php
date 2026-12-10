<?php

declare(strict_types=1);

namespace App\Anomaly\Entity;

use App\Analytics\Entity\ModelRun;
use App\Anomaly\Enum\AnomalyStatus;
use App\Anomaly\Repository\AnomalyRepository;
use App\Auth\Entity\User;
use App\Catalog\Entity\Startup;
use App\Sync\Entity\IntegrityRule;
use App\Sync\Entity\SyncRun;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Аномалия стартапа. Модельная (OVERPRICED/UNDERPRICED) ссылается на версию модели,
 * аномалия по правилу целостности — на правило (CHECK в миграции: хотя бы одна ссылка).
 * Создаётся аналитическим сервисом; аналитик рассматривает её (UC-11).
 */
#[ORM\Entity(repositoryClass: AnomalyRepository::class)]
#[ORM\Table(name: 'anomalies')]
#[ORM\Index(name: 'idx_anomalies_status_type', columns: ['status', 'anomaly_type_id'])]
#[ORM\Index(name: 'idx_anomalies_startup', columns: ['startup_id'])]
// Одна открытая (NEW, CONFIRMED) модельная аномалия на стартап и тип и одна — на стартап, тип и правило
#[ORM\UniqueConstraint(name: 'uq_anomalies_open_model', columns: ['startup_id', 'anomaly_type_id'], options: ['where' => "((rule_id IS NULL) AND (((status)::text = 'NEW'::text) OR ((status)::text = 'CONFIRMED'::text)))"])]
#[ORM\UniqueConstraint(name: 'uq_anomalies_open_rule', columns: ['startup_id', 'anomaly_type_id', 'rule_id'], options: ['where' => "((rule_id IS NOT NULL) AND (((status)::text = 'NEW'::text) OR ((status)::text = 'CONFIRMED'::text)))"])]
class Anomaly
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Startup $startup;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
    public private(set) AnomalyType $anomalyType;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
    public private(set) SyncRun $syncRun;

    // Источник аномалии удаляется вместе с ней (CASCADE): SET NULL нарушил бы CHECK chk_anomalies_source
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    public private(set) ?ModelRun $modelRun = null;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    public private(set) ?IntegrityRule $rule = null;

    /** Стандартизованный остаток e/s (для модельных аномалий). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 4, nullable: true)]
    public private(set) ?string $score = null;

    #[ORM\Column(length: 16, enumType: AnomalyStatus::class)]
    public private(set) AnomalyStatus $status = AnomalyStatus::New;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $firstDetectedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $lastDetectedAt;

    #[ORM\ManyToOne, ORM\JoinColumn(name: 'reviewed_by', nullable: true, onDelete: 'SET NULL')]
    public private(set) ?User $reviewedBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(length: 1000, nullable: true)]
    public private(set) ?string $reviewComment = null;

    /** UC-11: подтвердить или отклонить можно только новую аномалию. */
    public function review(bool $confirm, User $reviewer, ?string $comment): void
    {
        if (AnomalyStatus::New !== $this->status) {
            throw new \DomainException('Рассмотреть можно только аномалию в статусе NEW');
        }
        $this->status = $confirm ? AnomalyStatus::Confirmed : AnomalyStatus::Rejected;
        $this->reviewedBy = $reviewer;
        $this->reviewedAt = new \DateTimeImmutable();
        $this->reviewComment = $comment;
    }
}

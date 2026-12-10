<?php

declare(strict_types=1);

namespace App\Sync\Entity;

use App\Auth\Entity\User;
use App\Sync\Enum\SyncScope;
use App\Sync\Enum\SyncStatus;
use App\Sync\Enum\SyncTrigger;
use App\Sync\Repository\SyncRunRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Запуск синхронизации с TrustMRR API (UC-17); last_page — контрольная точка для продолжения. */
#[ORM\Entity(repositoryClass: SyncRunRepository::class)]
#[ORM\Table(name: 'sync_runs')]
#[ORM\Index(name: 'idx_sync_runs_status', columns: ['status'])]
class SyncRun
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\Column(length: 16, enumType: SyncStatus::class)]
    public private(set) SyncStatus $status = SyncStatus::Requested;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $requestedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(options: ['default' => 0])]
    public private(set) int $lastPage = 0;

    #[ORM\Column(options: ['default' => 0])]
    public private(set) int $requestsMade = 0;

    #[ORM\Column(options: ['default' => 0])]
    public private(set) int $recordsReceived = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $errorMessage = null;

    public function __construct(
        #[ORM\Column(length: 16, enumType: SyncTrigger::class)]
        public private(set) SyncTrigger $trigger,
        #[ORM\Column(length: 16, enumType: SyncScope::class)]
        public private(set) SyncScope $scope,
        #[ORM\ManyToOne, ORM\JoinColumn(name: 'requested_by', nullable: true, onDelete: 'SET NULL')]
        public private(set) ?User $requestedBy = null,
    ) {
        $this->requestedAt = new \DateTimeImmutable();
    }

    public function start(): void
    {
        if (SyncStatus::Requested !== $this->status && SyncStatus::Running !== $this->status) {
            throw new \LogicException(sprintf('Синхронизация %s уже завершена (%s)', $this->id, $this->status->value));
        }
        $this->status = SyncStatus::Running;
        $this->startedAt ??= new \DateTimeImmutable();
    }

    public function pageDone(int $page, int $records, int $requests): void
    {
        $this->lastPage = $page;
        $this->recordsReceived += $records;
        $this->requestsMade += $requests;
    }

    public function finish(SyncStatus $status, ?string $error = null): void
    {
        if (!$status->isFinished()) {
            throw new \InvalidArgumentException('Ожидался конечный статус синхронизации');
        }
        $this->status = $status;
        $this->errorMessage = $error;
        $this->finishedAt = new \DateTimeImmutable();
    }
}

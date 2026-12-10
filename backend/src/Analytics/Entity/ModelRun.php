<?php

declare(strict_types=1);

namespace App\Analytics\Entity;

use App\Analytics\Enum\ModelRunStatus;
use App\Analytics\Repository\ModelRunRepository;
use App\Sync\Entity\SyncRun;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Версия модели, рассчитанная аналитическим сервисом на данных синхронизации.
 * Записывается Python-сервисом; backend только читает (UC-05, UC-16).
 */
#[ORM\Entity(repositoryClass: ModelRunRepository::class, readOnly: true)]
#[ORM\Table(name: 'model_runs')]
#[ORM\Index(name: 'idx_model_runs_model_status', columns: ['model_id', 'status'])]
// Не больше одной активной версии каждой модели
#[ORM\UniqueConstraint(name: 'uq_model_runs_active', columns: ['model_id'], options: ['where' => "((status)::text = 'ACTIVE'::text)"])]
class ModelRun
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
    public private(set) AnalyticModel $model;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
    public private(set) SyncRun $syncRun;

    #[ORM\Column(length: 16, enumType: ModelRunStatus::class)]
    public private(set) ModelRunStatus $status;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $nObs = null;

    #[ORM\Column(name: 'r2', type: Types::DECIMAL, precision: 6, scale: 4, nullable: true)]
    public private(set) ?string $r2 = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 3, nullable: true)]
    public private(set) ?string $fStat = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 4, nullable: true)]
    public private(set) ?string $fCrit = null;

    /** Средняя ошибка аппроксимации A, %. */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    public private(set) ?string $approxErrorPct = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 4, nullable: true)]
    public private(set) ?string $gqF = null;

    #[ORM\Column(name: 'gq_f_crit', type: Types::DECIMAL, precision: 8, scale: 4, nullable: true)]
    public private(set) ?string $gqFCrit = null;

    /** p-значение теста Бройша–Пагана (основание для робастных ошибок HC3). */
    #[ORM\Column(name: 'bp_p_value', type: Types::DECIMAL, precision: 8, scale: 6, nullable: true)]
    public private(set) ?string $bpPValue = null;

    /** Стандартная ошибка регрессии s (в логарифмах). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 6, nullable: true)]
    public private(set) ?string $residualStd = null;

    /** Средний силуэт (для модели SEGMENTS). */
    #[ORM\Column(type: Types::DECIMAL, precision: 6, scale: 4, nullable: true)]
    public private(set) ?string $silhouette = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $errorMessage = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $startedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $activatedAt = null;
}

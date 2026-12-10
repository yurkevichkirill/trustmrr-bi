<?php

declare(strict_types=1);

namespace App\Analytics\Entity;

use App\Analytics\Enum\ModelCode;
use App\Analytics\Enum\ModelMethod;
use App\Analytics\Repository\AnalyticModelRepository;
use App\Auth\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Аналитическая модель и её настраиваемые параметры (UC-18). */
#[ORM\Entity(repositoryClass: AnalyticModelRepository::class)]
#[ORM\Table(name: 'analytic_models')]
class AnalyticModel
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::SMALLINT)]
    public private(set) ?int $id = null;

    /** Минимальная выручка за 30 дней для попадания в выборку модели цены, долл. */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, options: ['default' => 100])]
    public string $minRevenueUsd = '100.00';

    /** Порог аномалии: |e| > k·s. */
    #[ORM\Column(name: 'anomaly_k_sigma', type: Types::DECIMAL, precision: 4, scale: 2, options: ['default' => 2])]
    public string $anomalyKSigma = '2.00';

    /** Минимальный R² версии; ниже — версия DEGRADED, активной остаётся прежняя. */
    #[ORM\Column(name: 'min_r2', type: Types::DECIMAL, precision: 4, scale: 3, options: ['default' => 0.6])]
    public string $minR2 = '0.600';

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    public int $growthClipLowPct = 1;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 99])]
    public int $growthClipHighPct = 99;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public ?int $clusterCount = null;

    #[ORM\ManyToOne, ORM\JoinColumn(name: 'updated_by', nullable: true, onDelete: 'SET NULL')]
    public private(set) ?User $updatedBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Column(length: 32, unique: true, enumType: ModelCode::class)]
        public private(set) ModelCode $code,
        #[ORM\Column(length: 128)]
        public private(set) string $name,
        #[ORM\Column(length: 16, enumType: ModelMethod::class)]
        public private(set) ModelMethod $method,
    ) {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function touch(?User $by): void
    {
        $this->updatedBy = $by;
        $this->updatedAt = new \DateTimeImmutable();
    }
}

<?php

declare(strict_types=1);

namespace App\Analytics\Entity;

use App\Analytics\Repository\ModelEstimateRepository;
use App\Catalog\Entity\Startup;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Оценка справедливой цены стартапа по версии модели: медианная оценка и 95 %-интервал прогноза, долл. */
#[ORM\Entity(repositoryClass: ModelEstimateRepository::class, readOnly: true)]
#[ORM\Table(name: 'model_estimates')]
#[ORM\Index(name: 'idx_model_estimates_startup', columns: ['startup_id'])]
class ModelEstimate
{
    #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) ModelRun $modelRun;

    #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Startup $startup;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    public private(set) string $predictedValue;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    public private(set) string $ciLow;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    public private(set) string $ciHigh;

    /** Остаток e = ln(цена) − ln(ŷ). */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 6)]
    public private(set) string $residual;
}

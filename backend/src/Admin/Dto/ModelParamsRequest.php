<?php

declare(strict_types=1);

namespace App\Admin\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Параметры модели (UC-18); применяются со следующего пересчёта. */
final readonly class ModelParamsRequest
{
    public function __construct(
        #[Assert\NotNull, Assert\Range(min: 0, max: 100000)] public ?float $minRevenueUsd = null,
        #[Assert\NotNull, Assert\Range(min: 1, max: 5)] public ?float $anomalyKSigma = null,
        #[Assert\NotNull, Assert\Range(min: 0, max: 1)] public ?float $minR2 = null,
        #[Assert\NotNull, Assert\Range(min: 0, max: 50)] public ?int $growthClipLowPct = null,
        #[Assert\NotNull, Assert\Range(min: 50, max: 100)] public ?int $growthClipHighPct = null,
        #[Assert\Range(min: 2, max: 10)] public ?int $clusterCount = null,
    ) {
    }
}

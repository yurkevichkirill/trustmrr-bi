<?php

declare(strict_types=1);

namespace App\Anomaly\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Решение аналитика по аномалии (UC-11). */
final readonly class ReviewRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Choice(choices: ['CONFIRM', 'REJECT'])] public string $decision = '',
        #[Assert\Length(max: 1000)] public ?string $comment = null,
    ) {
    }
}

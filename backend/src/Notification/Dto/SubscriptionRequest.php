<?php

declare(strict_types=1);

namespace App\Notification\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Подписка на уведомления (UC-14). */
final readonly class SubscriptionRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Choice(choices: ['OVERPRICED', 'UNDERPRICED', 'DATA_INCONSISTENCY', 'EXTREME_GROWTH', 'OUTLIER'])]
        public string $anomalyType = '',
        #[Assert\Length(max: 64)] public ?string $category = null,
        public bool $watchlistOnly = false,
        public bool $isActive = true,
    ) {
    }
}

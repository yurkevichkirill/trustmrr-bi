<?php

declare(strict_types=1);

namespace App\Rates\Service;

use App\Rates\Message\RefreshRates;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RefreshRatesHandler
{
    public function __construct(private RatesService $rates)
    {
    }

    public function __invoke(RefreshRates $message): void
    {
        $this->rates->ensureRate(new \DateTimeImmutable());
    }
}

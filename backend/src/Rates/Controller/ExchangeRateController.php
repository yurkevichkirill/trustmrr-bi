<?php

declare(strict_types=1);

namespace App\Rates\Controller;

use App\Rates\Service\RatesService;
use OpenApi\Attributes as OA;
use App\Shared\Http\ApiController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Курсы валют')]
final class ExchangeRateController extends ApiController
{
    public function __construct(private readonly RatesService $rates)
    {
    }

    /** Последний курс USD НБ РБ (для пересчёта сумм в BYN на клиенте). */
    #[Route('/api/exchange-rates/latest', methods: ['GET'])]
    public function latest(): JsonResponse
    {
        $r = $this->rates->latest() ?? $this->rates->ensureRate(new \DateTimeImmutable())
            ?? throw new NotFoundHttpException('Курс ещё не получен');

        return $this->json(['currency' => $r->currencyCode, 'date' => $r->rateDate->format('Y-m-d'),
            'rateByn' => (float) $r->rateByn, 'scale' => $r->scale, 'bynPerUnit' => (float) $r->rateByn / $r->scale]);
    }
}

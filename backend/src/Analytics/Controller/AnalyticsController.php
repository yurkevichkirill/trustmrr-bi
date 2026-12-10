<?php

declare(strict_types=1);

namespace App\Analytics\Controller;

use App\Analytics\Query\CompareQuery;
use App\Analytics\Query\MarketQuery;
use App\Analytics\Query\ModelQuery;
use App\Shared\Http\ApiController;
use App\Shared\Http\Page;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api')]
#[IsGranted('ROLE_ANALYST')]
#[OA\Tag(name: 'Аналитика')]
final class AnalyticsController extends ApiController
{
    public function __construct(private readonly MarketQuery $market, private readonly CompareQuery $compare, private readonly ModelQuery $models)
    {
    }

    /** UC-06: дашборд рынка. */
    #[Route('/analytics/market', methods: ['GET'])]
    public function market(): JsonResponse
    {
        return $this->json($this->market->market());
    }

    /** UC-07: тенденции по сегментам. */
    #[Route('/analytics/trends', methods: ['GET'])]
    public function trends(): JsonResponse
    {
        return $this->json($this->market->trends());
    }

    /** UC-08: интерес покупателей. */
    #[Route('/analytics/buyer-interest', methods: ['GET'])]
    public function buyerInterest(): JsonResponse
    {
        return $this->json($this->market->buyerInterest());
    }

    /** UC-09: сравнение групп. */
    #[Route('/analytics/compare', methods: ['GET'])]
    public function compare(#[MapQueryParameter] string $groupBy = 'audience', #[MapQueryParameter] string $metric = 'multiple'): JsonResponse
    {
        return $this->json($this->compare->compare($groupBy, $metric));
    }

    /** UC-12: сегменты. */
    #[Route('/segments', methods: ['GET'])]
    public function segments(): JsonResponse
    {
        return $this->json($this->models->segments());
    }

    #[Route('/segments/{number}/startups', methods: ['GET'], requirements: ['number' => '\d+'])]
    public function segmentStartups(int $number, #[MapQueryParameter] ?int $page = null, #[MapQueryParameter] ?int $size = null): JsonResponse
    {
        [$page, $size] = Page::params($page, $size);

        return $this->json($this->models->segmentStartups($number, $page, $size));
    }

    /** UC-16: качество моделей. */
    #[Route('/models', methods: ['GET'])]
    public function models(): JsonResponse
    {
        return $this->json($this->models->models());
    }

    #[Route('/models/{code}/runs', methods: ['GET'], requirements: ['code' => 'FAIR_PRICE|SEGMENTS'])]
    public function runs(string $code, #[MapQueryParameter] ?int $page = null, #[MapQueryParameter] ?int $size = null): JsonResponse
    {
        [$page, $size] = Page::params($page, $size);

        return $this->json($this->models->runs($code, $page, $size));
    }

    #[Route('/model-runs/{id}', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function run(int $id): JsonResponse
    {
        return $this->json($this->models->run($id) ?? throw new NotFoundHttpException('Версия модели не найдена'));
    }
}

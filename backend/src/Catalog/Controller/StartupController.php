<?php

declare(strict_types=1);

namespace App\Catalog\Controller;

use App\Catalog\Query\StartupFilter;
use App\Catalog\Query\StartupQuery;
use OpenApi\Attributes as OA;
use App\Shared\Http\ApiController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
#[OA\Tag(name: 'Каталог')]
final class StartupController extends ApiController
{
    public function __construct(private readonly StartupQuery $startups)
    {
    }

    /** UC-03: каталог с фильтрами, сортировкой и пагинацией. Гость видит каталог без аналитических полей. */
    #[Route('/startups', methods: ['GET'])]
    public function list(#[MapQueryString(validationFailedStatusCode: 422)] ?StartupFilter $filter): JsonResponse
    {
        return $this->json($this->startups->list($filter ?? new StartupFilter(), $this->isGranted('ROLE_ANALYST')));
    }

    /** UC-04: карточка стартапа. */
    #[Route('/startups/{slug}', methods: ['GET'], requirements: ['slug' => '[A-Za-z0-9._~-]+'])]
    public function card(string $slug): JsonResponse
    {
        return $this->json($this->startups->card($slug) ?? throw new NotFoundHttpException('Стартап не найден'));
    }

    /** UC-05: оценка справедливой цены. */
    #[Route('/startups/{slug}/fair-price', methods: ['GET'], requirements: ['slug' => '[A-Za-z0-9._~-]+'])]
    public function fairPrice(string $slug): JsonResponse
    {
        return $this->json($this->startups->fairPrice($slug) ?? throw new NotFoundHttpException('Стартап не найден'));
    }

    /** Справочник типов аномалий (подписки, фильтры реестра). */
    #[Route('/anomaly-types', methods: ['GET'])]
    public function anomalyTypes(\Doctrine\DBAL\Connection $db): JsonResponse
    {
        return $this->json($db->fetchAllAssociative('SELECT code, name FROM anomaly_types ORDER BY id'));
    }

    #[Route('/categories', methods: ['GET'])]
    public function categories(\Doctrine\DBAL\Connection $db): JsonResponse
    {
        return $this->json($db->fetchAllAssociative('SELECT code, name FROM categories ORDER BY name'));
    }
}

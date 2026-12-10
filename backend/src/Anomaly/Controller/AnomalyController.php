<?php

declare(strict_types=1);

namespace App\Anomaly\Controller;

use App\Anomaly\Dto\ReviewRequest;
use App\Anomaly\Query\AnomalyQuery;
use App\Anomaly\Service\AnomalyReviewService;
use App\Auth\Entity\User;
use App\Shared\Http\ApiController;
use App\Shared\Http\Page;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[Route('/api/anomalies')]
#[IsGranted('ROLE_ANALYST')]
#[OA\Tag(name: 'Аномалии')]
final class AnomalyController extends ApiController
{
    public function __construct(private readonly AnomalyQuery $query, private readonly AnomalyReviewService $review)
    {
    }

    /** UC-10: реестр аномалий. */
    #[Route('', methods: ['GET'])]
    public function list(
        #[MapQueryParameter] ?string $type = null,
        #[MapQueryParameter] ?string $status = null,
        #[MapQueryParameter] ?string $category = null,
        #[MapQueryParameter] string $sort = 'score',
        #[MapQueryParameter] string $order = 'desc',
        #[MapQueryParameter] ?int $page = null,
        #[MapQueryParameter] ?int $size = null,
    ): JsonResponse {
        [$page, $size] = Page::params($page, $size);

        return $this->json($this->query->list($type, $status, $category, $sort, $order, $page, $size));
    }

    #[Route('/{id}', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function get(int $id): JsonResponse
    {
        return $this->json($this->query->get($id) ?? throw new NotFoundHttpException('Аномалия не найдена'));
    }

    /** UC-11: подтвердить или отклонить аномалию (только в статусе NEW, иначе 409). */
    #[Route('/{id}', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function review(int $id, #[MapRequestPayload] ReviewRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $this->review->review($id, 'CONFIRM' === $request->decision, $user, $request->comment);

        return $this->json($this->query->get($id));
    }
}

<?php

declare(strict_types=1);

namespace App\Catalog\Controller;

use App\Auth\Entity\User;
use App\Catalog\Query\CurrentSnapshot;
use App\Catalog\Service\WatchlistService;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use App\Shared\Http\ApiController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/watchlist')]
#[IsGranted('ROLE_ANALYST')]
#[OA\Tag(name: 'Избранное')]
final class WatchlistController extends ApiController
{
    public function __construct(private readonly WatchlistService $watchlist)
    {
    }

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, Connection $db, CurrentSnapshot $current): JsonResponse
    {
        $rows = $db->fetchAllAssociative('SELECT s.slug, s.name, w.note, w.added_at, sn.revenue_last_30d, sn.asking_price, sn.on_sale,
                e.predicted_value AS fair_price
            FROM watchlist_items w JOIN startups s ON s.id = w.startup_id
            LEFT JOIN startup_snapshots sn ON sn.startup_id = s.id AND sn.sync_run_id = :run
            LEFT JOIN model_estimates e ON e.startup_id = s.id AND e.model_run_id = :fair
            WHERE w.user_id = :user ORDER BY w.added_at DESC',
            ['run' => $current->syncRunId() ?? 0, 'fair' => $current->activeModelRun('FAIR_PRICE') ?? 0, 'user' => $user->id]);

        return $this->json(array_map(static fn ($r) => ['slug' => $r['slug'], 'name' => $r['name'], 'note' => $r['note'],
            'addedAt' => (new \DateTimeImmutable($r['added_at']))->format(\DATE_ATOM), 'revenueLast30d' => null === $r['revenue_last_30d'] ? null : (float) $r['revenue_last_30d'],
            'askingPrice' => null === $r['asking_price'] ? null : (float) $r['asking_price'], 'onSale' => (bool) $r['on_sale'],
            'fairPrice' => null === $r['fair_price'] ? null : (float) $r['fair_price']], $rows));
    }

    /** Добавить в избранное или изменить заметку. */
    #[Route('/{slug}', methods: ['PUT'])]
    public function save(string $slug, Request $request, #[CurrentUser] User $user, ValidatorInterface $validator): JsonResponse
    {
        $note = $request->getPayload()->get('note');
        $note = \is_string($note) && '' !== trim($note) ? trim($note) : null;
        $errors = $validator->validate($note, new Assert\Length(max: 1000));
        if (\count($errors) > 0) {
            throw new \InvalidArgumentException((string) $errors->get(0)->getMessage());
        }
        $item = $this->watchlist->save($user, $slug, $note);

        return $this->json(['slug' => $slug, 'note' => $item->note, 'addedAt' => $item->addedAt->format(\DATE_ATOM)]);
    }

    #[Route('/{slug}', methods: ['DELETE'])]
    public function remove(string $slug, #[CurrentUser] User $user): Response
    {
        $this->watchlist->remove($user, $slug);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}

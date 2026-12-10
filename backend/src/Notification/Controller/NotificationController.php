<?php

declare(strict_types=1);

namespace App\Notification\Controller;

use App\Auth\Entity\User;
use App\Notification\Dto\SubscriptionRequest;
use App\Notification\Entity\NotificationSubscription;
use App\Notification\Service\SubscriptionService;
use App\Shared\Http\ApiController;
use App\Shared\Http\Page;
use App\Shared\Http\Rows;
use Doctrine\DBAL\Connection;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Подписки и уведомления (UC-14). */
#[Route('/api')]
#[IsGranted('ROLE_ANALYST')]
#[OA\Tag(name: 'Уведомления')]
final class NotificationController extends ApiController
{
    public function __construct(private readonly SubscriptionService $subscriptions, private readonly Connection $db)
    {
    }

    #[Route('/subscriptions', methods: ['GET'])]
    public function subscriptions(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(array_map(Rows::view(...), $this->db->fetchAllAssociative('SELECT ns.id, t.code AS anomaly_type, t.name AS anomaly_type_name,
            c.code AS category, c.name AS category_name, ns.watchlist_only, ns.channel, ns.is_active FROM notification_subscriptions ns
            JOIN anomaly_types t ON t.id = ns.anomaly_type_id LEFT JOIN categories c ON c.id = ns.category_id WHERE ns.user_id = ? ORDER BY ns.id', [$user->id])));
    }

    #[Route('/subscriptions', methods: ['POST'])]
    public function create(#[MapRequestPayload] SubscriptionRequest $r, #[CurrentUser] User $user): JsonResponse
    {
        return $this->json(self::subscription($this->subscriptions->create($user, $r)), Response::HTTP_CREATED);
    }

    #[Route('/subscriptions/{id}', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(int $id, #[MapRequestPayload] SubscriptionRequest $r, #[CurrentUser] User $user): JsonResponse
    {
        return $this->json(self::subscription($this->subscriptions->update($user, $id, $r)));
    }

    #[Route('/subscriptions/{id}', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(int $id, #[CurrentUser] User $user): Response
    {
        $this->subscriptions->delete($user, $id);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/notifications', methods: ['GET'])]
    public function notifications(#[CurrentUser] User $user, #[MapQueryParameter] bool $unread = false,
        #[MapQueryParameter] ?int $page = null, #[MapQueryParameter] ?int $size = null): JsonResponse
    {
        [$page, $size, $offset] = Page::params($page, $size);
        $where = 'n.user_id = :u'.($unread ? ' AND n.read_at IS NULL' : '');
        $total = (int) $this->db->fetchOne("SELECT count(*) FROM notifications n WHERE $where", ['u' => $user->id]);
        $rows = $this->db->fetchAllAssociative("SELECT n.id, n.kind, n.title, n.status, n.created_at, n.read_at, n.anomaly_id, s.slug
            FROM notifications n LEFT JOIN anomalies a ON a.id = n.anomaly_id LEFT JOIN startups s ON s.id = a.startup_id
            WHERE $where ORDER BY n.id DESC LIMIT :l OFFSET :o", ['u' => $user->id, 'l' => $size, 'o' => $offset]);
        $unreadCount = (int) $this->db->fetchOne('SELECT count(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user->id]);

        return $this->json((new Page(array_map(Rows::view(...), $rows), $page, $size, $total))->jsonSerialize() + ['unread' => $unreadCount]);
    }

    #[Route('/notifications/{id}/read', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function read(int $id, #[CurrentUser] User $user): Response
    {
        $n = $this->db->executeStatement("UPDATE notifications SET read_at = coalesce(read_at, now()), status = 'READ' WHERE id = ? AND user_id = ?", [$id, $user->id]);
        if (0 === $n) {
            throw new NotFoundHttpException('Уведомление не найдено');
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/notifications/read-all', methods: ['POST'])]
    public function readAll(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(['updated' => $this->db->executeStatement("UPDATE notifications SET read_at = now(), status = 'READ'
            WHERE user_id = ? AND read_at IS NULL", [$user->id])]);
    }

    private static function subscription(NotificationSubscription $s): array
    {
        return ['id' => (int) $s->id, 'anomalyType' => $s->anomalyType->code, 'category' => $s->category?->code,
            'watchlistOnly' => $s->watchlistOnly, 'channel' => $s->channel->value, 'isActive' => $s->isActive];
    }

}

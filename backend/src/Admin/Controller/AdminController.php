<?php

declare(strict_types=1);

namespace App\Admin\Controller;

use App\Admin\Dto\ModelParamsRequest;
use App\Admin\Dto\UserUpdateRequest;
use App\Admin\Service\UserAdminService;
use App\Analytics\Entity\AnalyticModel;
use App\Analytics\Enum\ModelCode;
use App\Auth\Controller\AuthController;
use App\Auth\Entity\User;
use App\Shared\Http\ApiController;
use App\Shared\Http\Page;
use App\Shared\Http\Rows;
use App\Sync\Entity\IntegrityRule;
use App\Sync\Enum\SyncScope;
use App\Sync\Enum\SyncTrigger;
use App\Sync\Service\SyncRequestService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Администрирование: синхронизация (UC-17), параметры моделей и правила (UC-18), пользователи (UC-19). */
#[Route('/api/admin')]
#[IsGranted('ROLE_ADMIN')]
#[OA\Tag(name: 'Администрирование')]
final class AdminController extends ApiController
{
    public function __construct(
        private readonly Connection $db,
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'monolog.logger.business')] private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/sync-runs', methods: ['POST'])]
    public function startSync(Request $request, SyncRequestService $sync, #[CurrentUser] User $admin): JsonResponse
    {
        $scope = SyncScope::tryFrom((string) $request->getPayload()->get('scope', 'ON_SALE')) ?? throw new \InvalidArgumentException('scope: ON_SALE или FULL');
        $run = $sync->request(SyncTrigger::Manual, $scope, $admin);

        return $this->json(['id' => (int) $run->id, 'status' => $run->status->value, 'scope' => $scope->value], Response::HTTP_ACCEPTED);
    }

    #[Route('/sync-runs', methods: ['GET'])]
    public function syncRuns(#[MapQueryParameter] ?int $page = null, #[MapQueryParameter] ?int $size = null): JsonResponse
    {
        [$page, $size, $offset] = Page::params($page, $size);
        $rows = $this->db->fetchAllAssociative('SELECT r.id, r.trigger, r.scope, r.status, r.requested_at, r.started_at, r.finished_at,
            r.last_page, r.requests_made, r.records_received, r.error_message, u.full_name AS requested_by
            FROM sync_runs r LEFT JOIN users u ON u.id = r.requested_by ORDER BY r.id DESC LIMIT ? OFFSET ?', [$size, $offset]);

        return $this->json(new Page(Rows::viewAll($rows), $page, $size, (int) $this->db->fetchOne('SELECT count(*) FROM sync_runs')));
    }

    #[Route('/models/{code}', methods: ['PUT'], requirements: ['code' => 'FAIR_PRICE|SEGMENTS'])]
    public function updateModel(string $code, #[MapRequestPayload] ModelParamsRequest $r, #[CurrentUser] User $admin): JsonResponse
    {
        $m = $this->em->getRepository(AnalyticModel::class)->findOneBy(['code' => ModelCode::from($code)]);
        if ($r->growthClipLowPct >= $r->growthClipHighPct) {
            throw new \InvalidArgumentException('Нижний процентиль должен быть меньше верхнего');
        }
        $m->minRevenueUsd = (string) $r->minRevenueUsd;
        $m->anomalyKSigma = (string) $r->anomalyKSigma;
        $m->minR2 = (string) $r->minR2;
        $m->growthClipLowPct = $r->growthClipLowPct;
        $m->growthClipHighPct = $r->growthClipHighPct;
        $m->clusterCount = ModelCode::Segments === $m->code ? ($r->clusterCount ?? 2) : null;
        $m->touch($admin);
        $this->em->flush();
        $this->logger->info('Изменены параметры модели', ['model' => $code, 'by' => $admin->id, 'params' => (array) $r]);

        return $this->json(['code' => $code, 'updatedAt' => $m->updatedAt->format(\DATE_ATOM)]);
    }

    #[Route('/integrity-rules', methods: ['GET'])]
    public function rules(): JsonResponse
    {
        return $this->json(Rows::viewAll($this->db->fetchAllAssociative('SELECT r.code, r.description, r.action, r.is_enabled, t.code AS anomaly_type
            FROM integrity_rules r LEFT JOIN anomaly_types t ON t.id = r.anomaly_type_id ORDER BY r.code')));
    }

    #[Route('/integrity-rules/{code}', methods: ['PATCH'], requirements: ['code' => 'R\d{2}'])]
    public function toggleRule(string $code, Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $rule = $this->em->getRepository(IntegrityRule::class)->findOneBy(['code' => $code]) ?? throw new NotFoundHttpException('Правило не найдено');
        $enabled = $request->getPayload()->get('isEnabled');
        if (!\is_bool($enabled)) {
            throw new \InvalidArgumentException('isEnabled: true или false');
        }
        $rule->isEnabled = $enabled;
        $this->em->flush();
        $this->logger->info('Изменено правило целостности', ['rule' => $code, 'enabled' => $enabled, 'by' => $admin->id]);

        return $this->json(['code' => $code, 'isEnabled' => $enabled]);
    }

    #[Route('/users', methods: ['GET'])]
    public function users(#[MapQueryParameter] ?string $q = null, #[MapQueryParameter] ?string $role = null, #[MapQueryParameter] ?string $status = null,
        #[MapQueryParameter] ?int $page = null, #[MapQueryParameter] ?int $size = null): JsonResponse
    {
        [$page, $size, $offset] = Page::params($page, $size);
        $qb = $this->db->createQueryBuilder()->from('users', 'u')->innerJoin('u', 'roles', 'r', 'r.id = u.role_id');
        if (null !== $q && '' !== $q) {
            $qb->andWhere('(lower(u.email) LIKE :q OR lower(u.full_name) LIKE :q)')->setParameter('q', '%'.mb_strtolower(addcslashes($q, '%_')).'%');
        }
        if (null !== $role) {
            $qb->andWhere('r.code = :role')->setParameter('role', $role);
        }
        if (null !== $status) {
            $qb->andWhere('u.status = :status')->setParameter('status', $status);
        }
        $total = (int) (clone $qb)->select('count(*)')->executeQuery()->fetchOne();
        $rows = $qb->select('u.id, u.email, u.full_name, r.code AS role, u.status, u.created_at')->orderBy('u.id')
            ->setFirstResult($offset)->setMaxResults($size)->executeQuery()->fetchAllAssociative();

        return $this->json(new Page(Rows::viewAll($rows), $page, $size, $total));
    }

    #[Route('/users/{id}', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function updateUser(int $id, #[MapRequestPayload] UserUpdateRequest $r, UserAdminService $users, #[CurrentUser] User $admin): JsonResponse
    {
        return $this->json(AuthController::userView($users->update($id, $r, $admin)));
    }

    #[Route('/users/{id}', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function deleteUser(int $id, UserAdminService $users, #[CurrentUser] User $admin): Response
    {
        $users->delete($id, $admin);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}

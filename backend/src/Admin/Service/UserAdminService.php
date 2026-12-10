<?php

declare(strict_types=1);

namespace App\Admin\Service;

use App\Admin\Dto\UserUpdateRequest;
use App\Auth\Entity\User;
use App\Auth\Repository\RoleRepository;
use App\Auth\Repository\UserRepository;
use App\Auth\Service\RefreshTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Управление пользователями и ролями (UC-19). Нельзя заблокировать, понизить или удалить самого себя. */
final readonly class UserAdminService
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private RoleRepository $roles,
        private RefreshTokenService $tokens,
        #[Autowire(service: 'monolog.logger.business')] private LoggerInterface $logger,
    ) {
    }

    public function update(int $id, UserUpdateRequest $r, User $admin): User
    {
        $user = $this->users->find($id) ?? throw new NotFoundHttpException('Пользователь не найден');
        if ($user->id === $admin->id && (('ROLE_ADMIN' !== ($r->role ?? 'ROLE_ADMIN')) || 'BLOCKED' === $r->status)) {
            throw new \DomainException('Нельзя понизить или заблокировать самого себя');
        }
        if (null !== $r->role && $r->role !== $user->role->code) {
            $user->changeRole($this->roles->findOneBy(['code' => $r->role]));
            $this->logger->info('Изменена роль пользователя', ['user_id' => $id, 'role' => $r->role, 'by' => $admin->id]);
        }
        if ('BLOCKED' === $r->status && $user->isActive()) {
            $user->block();
            $this->tokens->revokeAll($user); // блокировка завершает все сессии
            $this->logger->info('Пользователь заблокирован', ['user_id' => $id, 'by' => $admin->id]);
        } elseif ('ACTIVE' === $r->status && !$user->isActive()) {
            $user->unblock();
            $this->logger->info('Пользователь разблокирован', ['user_id' => $id, 'by' => $admin->id]);
        }
        $this->em->flush();

        return $user;
    }

    public function delete(int $id, User $admin): void
    {
        $user = $this->users->find($id) ?? throw new NotFoundHttpException('Пользователь не найден');
        if ($user->id === $admin->id) {
            throw new \DomainException('Нельзя удалить самого себя');
        }
        $this->em->remove($user);
        $this->em->flush();
        $this->logger->info('Пользователь удалён', ['user_id' => $id, 'by' => $admin->id]);
    }
}

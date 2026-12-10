<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\Auth\Dto\LoginRequest;
use App\Auth\Dto\RegisterRequest;
use App\Auth\Dto\TokenPair;
use App\Auth\Entity\Role;
use App\Auth\Entity\User;
use App\Auth\Repository\RoleRepository;
use App\Auth\Repository\UserRepository;
use App\Shared\Metrics\Metrics;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/** Регистрация, вход, обновление и выход (UC-01, UC-02). */
final readonly class AuthService
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private RoleRepository $roles,
        private UserPasswordHasherInterface $hasher,
        private JWTTokenManagerInterface $jwt,
        private RefreshTokenService $refreshTokens,
        private Metrics $metrics,
        #[Autowire(service: 'monolog.logger.business')] private LoggerInterface $logger,
        #[Autowire(param: 'lexik_jwt_authentication.token_ttl')] private int $accessTtl,
    ) {
    }

    public function register(RegisterRequest $r): User
    {
        if (null !== $this->users->findOneBy(['email' => mb_strtolower($r->email)])) {
            throw new \DomainException('Пользователь с таким email уже зарегистрирован');
        }
        $role = $this->roles->findOneBy(['code' => Role::ANALYST]) ?? throw new \LogicException('Нет роли ROLE_ANALYST');
        $user = new User($r->email, $r->fullName, $role);
        $user->changePassword($this->hasher->hashPassword($user, $r->password));
        $this->em->persist($user);
        $this->em->flush();
        $this->logger->info('Регистрация пользователя', ['user_id' => $user->id]);
        $this->metrics->businessEvent('user_registered');

        return $user;
    }

    public function login(LoginRequest $r): TokenPair
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower($r->email)]);
        if (null === $user || !$this->hasher->isPasswordValid($user, $r->password)) {
            $this->logger->notice('Неудачная попытка входа', ['email_hash' => hash('sha256', mb_strtolower($r->email))]);
            throw new CustomUserMessageAuthenticationException('Неверный email или пароль');
        }
        if (!$user->isActive()) {
            throw new CustomUserMessageAuthenticationException('Учётная запись заблокирована');
        }
        [$raw, $token] = $this->refreshTokens->issue($user);
        $this->em->flush();
        $this->logger->info('Вход пользователя', ['user_id' => $user->id]);
        $this->metrics->businessEvent('user_login');

        return new TokenPair($this->jwt->create($user), $this->accessTtl, $raw, $token->expiresAt, $user);
    }

    public function refresh(string $rawRefreshToken): TokenPair
    {
        [$raw, $token] = $this->refreshTokens->rotate($rawRefreshToken);
        $this->em->flush();

        return new TokenPair($this->jwt->create($token->user), $this->accessTtl, $raw, $token->expiresAt, $token->user);
    }

    public function logout(?string $rawRefreshToken): void
    {
        if (null !== $rawRefreshToken) {
            $this->refreshTokens->revoke($rawRefreshToken);
            $this->em->flush();
        }
    }
}

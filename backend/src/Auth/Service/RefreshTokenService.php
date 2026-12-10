<?php

declare(strict_types=1);

namespace App\Auth\Service;

use App\Auth\Entity\RefreshToken;
use App\Auth\Entity\User;
use App\Auth\Repository\RefreshTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Выпуск, ротация и отзыв refresh-токенов. Токен — 256 случайных бит; в БД только SHA-256.
 * Повторное предъявление уже использованного токена считается кражей: отзываются все токены пользователя.
 */
final readonly class RefreshTokenService
{
    public const TTL = 'P30D';

    public function __construct(
        private EntityManagerInterface $em,
        private RefreshTokenRepository $tokens,
        private ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.business')] private LoggerInterface $logger,
    ) {
    }

    /** @return array{0: string, 1: RefreshToken} открытый токен и сущность */
    public function issue(User $user): array
    {
        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $token = new RefreshToken($user, self::hash($raw), $this->clock->now()->add(new \DateInterval(self::TTL)));
        $this->em->persist($token);

        return [$raw, $token];
    }

    /** Ротация: старый токен помечается использованным, выдаётся новый. */
    public function rotate(string $raw): array
    {
        $current = $this->tokens->findOneBy(['tokenHash' => self::hash($raw)]);
        if (null === $current) {
            throw new CustomUserMessageAuthenticationException('Недействительный refresh-токен');
        }
        if ($current->isUsed()) {
            // Окно допуска 30 с: параллельный refresh из второй вкладки — не кража, сессии не отзываются
            if ($current->usedAt > $this->clock->now()->modify('-30 seconds')) {
                throw new CustomUserMessageAuthenticationException('Refresh-токен уже обновлён в другой вкладке');
            }
            $this->revokeAll($current->user);
            $this->em->flush();
            $this->logger->warning('Повторное использование refresh-токена, все токены пользователя отозваны', ['user_id' => $current->user->id]);
            throw new CustomUserMessageAuthenticationException('Refresh-токен уже использован');
        }
        if (!$current->isActive($this->clock->now()) || !$current->user->isActive()) {
            throw new CustomUserMessageAuthenticationException('Refresh-токен истёк или отозван');
        }
        [$newRaw, $new] = $this->issue($current->user);
        $current->markUsed($new);

        return [$newRaw, $new];
    }

    public function revoke(string $raw): void
    {
        $this->tokens->findOneBy(['tokenHash' => self::hash($raw)])?->revoke();
    }

    public function revokeAll(User $user): void
    {
        $this->tokens->revokeAllForUser($user);
    }

    public static function hash(string $raw): string
    {
        return hash('sha256', $raw);
    }
}

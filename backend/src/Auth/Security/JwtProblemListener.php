<?php

declare(strict_types=1);

namespace App\Auth\Security;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTExpiredEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTInvalidEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTNotFoundEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;

/** Ответы 401 JWT-файрвола — в едином формате RFC 9457 и на русском, как остальные ошибки API. */
final class JwtProblemListener
{
    #[AsEventListener(event: Events::JWT_NOT_FOUND)]
    public function notFound(JWTNotFoundEvent $e): void
    {
        $e->setResponse(self::problem('Требуется аутентификация'));
    }

    #[AsEventListener(event: Events::JWT_EXPIRED)]
    public function expired(JWTExpiredEvent $e): void
    {
        $e->setResponse(self::problem('Срок действия токена истёк'));
    }

    #[AsEventListener(event: Events::JWT_INVALID)]
    public function invalid(JWTInvalidEvent $e): void
    {
        $e->setResponse(self::problem('Недействительный токен'));
    }

    #[AsEventListener(event: Events::AUTHENTICATION_FAILURE)]
    public function failure(AuthenticationFailureEvent $e): void
    {
        $message = $e->getException()->getMessageKey();
        $e->setResponse(self::problem('Учётная запись заблокирована' === $message ? $message : 'Ошибка аутентификации'));
    }

    private static function problem(string $title): JsonResponse
    {
        $r = new JsonResponse(['type' => 'about:blank', 'title' => $title, 'status' => 401], 401,
            ['Content-Type' => 'application/problem+json', 'WWW-Authenticate' => 'Bearer']);
        $r->setEncodingOptions($r->getEncodingOptions() | \JSON_UNESCAPED_UNICODE);

        return $r;
    }
}

<?php

declare(strict_types=1);

namespace App\Auth\Controller;

use App\Auth\Dto\LoginRequest;
use App\Auth\Dto\RegisterRequest;
use App\Auth\Dto\TokenPair;
use App\Auth\Entity\User;
use App\Auth\Service\AuthService;
use OpenApi\Attributes as OA;
use App\Shared\Http\ApiController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * REST API аутентификации. Access-токен возвращается в теле ответа (SPA держит его в памяти),
 * refresh-токен — в httpOnly-cookie, недоступной JavaScript (защита от XSS), с SameSite=Strict (от CSRF).
 */
#[Route('/api/auth')]
#[OA\Tag(name: 'Аутентификация')]
final class AuthController extends ApiController
{
    private const COOKIE = 'refresh_token';

    public function __construct(private readonly AuthService $auth)
    {
    }

    #[Route('/register', methods: ['POST'])]
    #[OA\Response(response: 201, description: 'Пользователь создан с ролью ROLE_ANALYST')]
    public function register(#[MapRequestPayload] RegisterRequest $request): JsonResponse
    {
        return $this->json(self::userView($this->auth->register($request)), Response::HTTP_CREATED);
    }

    #[Route('/login', methods: ['POST'])]
    public function login(#[MapRequestPayload] LoginRequest $request): JsonResponse
    {
        return $this->withTokens($this->guard(fn () => $this->auth->login($request)));
    }

    #[Route('/refresh', methods: ['POST'])]
    public function refresh(Request $request): JsonResponse
    {
        $raw = $request->cookies->get(self::COOKIE) ?? throw new UnauthorizedHttpException('Bearer', 'Нет refresh-токена');

        return $this->withTokens($this->guard(fn () => $this->auth->refresh($raw)));
    }

    #[Route('/logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->cookies->get(self::COOKIE));
        $response = new JsonResponse(null, Response::HTTP_NO_CONTENT);
        $response->headers->clearCookie(self::COOKIE, '/api/auth', null, 'prod' === $this->getParameter('kernel.environment'), true, Cookie::SAMESITE_STRICT);

        return $response;
    }

    #[Route('/me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(self::userView($user));
    }

    /** @return array<string, mixed> */
    public static function userView(User $u): array
    {
        return ['id' => (int) $u->id, 'email' => $u->email, 'fullName' => $u->fullName, 'role' => $u->role->code,
            'status' => $u->status->value, 'createdAt' => $u->createdAt->format(\DATE_ATOM)];
    }

    private function guard(callable $action): TokenPair
    {
        try {
            return $action();
        } catch (AuthenticationException $e) {
            // без previous: иначе исключение перехватит точка входа JWT-файрвола
            throw new UnauthorizedHttpException('Bearer', $e->getMessageKey());
        }
    }

    private function withTokens(TokenPair $pair): JsonResponse
    {
        $response = $this->json(['accessToken' => $pair->accessToken, 'expiresIn' => $pair->expiresIn, 'user' => self::userView($pair->user)]);
        $response->headers->setCookie(Cookie::create(self::COOKIE, $pair->refreshToken, $pair->refreshExpiresAt, '/api/auth')
            ->withHttpOnly(true)->withSecure('prod' === $this->getParameter('kernel.environment'))->withSameSite(Cookie::SAMESITE_STRICT));

        return $response;
    }
}

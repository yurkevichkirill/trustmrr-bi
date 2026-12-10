<?php

declare(strict_types=1);

namespace App\Shared\Http;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Единый формат ошибок REST API — RFC 9457 «Problem Details for HTTP APIs».
 * Ошибки валидации (422) содержат список нарушений по полям; 5xx логируются с трассировкой.
 */
#[AsEventListener(priority: -10)]
final readonly class ProblemDetailsListener
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }
        $e = $event->getThrowable();
        [$status, $title] = match (true) {
            $e instanceof HttpExceptionInterface && 403 === $e->getStatusCode() => [403, 'Недостаточно прав'],
            $e instanceof HttpExceptionInterface && 405 === $e->getStatusCode() => [405, 'Метод не поддерживается'],
            $e instanceof HttpExceptionInterface && 404 === $e->getStatusCode() && str_starts_with($e->getMessage(), 'No route') => [404, 'Ресурс не найден'],
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), $e->getMessage() ?: 'Ошибка запроса'],
            $e instanceof AuthenticationException => [401, 'Требуется аутентификация'],
            $e instanceof AccessDeniedException => [403, 'Недостаточно прав'],
            $e instanceof \DomainException => [409, $e->getMessage()],
            $e instanceof \InvalidArgumentException => [400, $e->getMessage()],
            default => [500, 'Внутренняя ошибка сервера'],
        };
        $body = ['type' => 'about:blank', 'title' => $title, 'status' => $status];

        $violations = $e->getPrevious() instanceof ValidationFailedException ? $e->getPrevious()->getViolations() : null;
        if (null !== $violations) {
            $body['title'] = 'Ошибка валидации';
            $body['violations'] = [];
            foreach ($violations as $v) {
                $body['violations'][] = ['field' => $v->getPropertyPath(), 'message' => $v->getMessage()];
            }
        }
        if ($status >= 500) {
            $this->logger->error('Необработанная ошибка', ['exception' => $e]);
        }
        $response = new JsonResponse($body, $status, ['Content-Type' => 'application/problem+json']);
        $response->setEncodingOptions($response->getEncodingOptions() | \JSON_UNESCAPED_UNICODE);
        if ($e instanceof HttpExceptionInterface) {
            $response->headers->add($e->getHeaders());
        }
        $event->setResponse($response);
    }
}

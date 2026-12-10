<?php

declare(strict_types=1);

namespace App\Shared\Logging;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Принимает X-Correlation-Id из запроса и возвращает его в ответе. */
final readonly class CorrelationIdListener
{
    public const HEADER = 'X-Correlation-Id';

    public function __construct(private CorrelationId $correlationId)
    {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 512)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->correlationId->set($event->getRequest()->headers->get(self::HEADER));
        }
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onResponse(ResponseEvent $event): void
    {
        if ($event->isMainRequest()) {
            $event->getResponse()->headers->set(self::HEADER, $this->correlationId->get());
        }
    }
}

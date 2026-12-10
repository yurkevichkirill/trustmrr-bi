<?php

declare(strict_types=1);

namespace App\Shared\Metrics;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Считает HTTP-запросы и их длительность по маршрутам. Сбой Redis не ломает ответ. */
final readonly class HttpMetricsListener
{
    public function __construct(private Metrics $metrics, private LoggerInterface $logger)
    {
    }

    #[AsEventListener(event: KernelEvents::TERMINATE)]
    public function __invoke(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $route = (string) ($request->attributes->get('_route') ?? 'unknown');
        if ('app_metrics' === $route) {
            return;
        }
        $start = (float) $request->server->get('REQUEST_TIME_FLOAT', microtime(true));
        try {
            $this->metrics->httpRequest($request->getMethod(), $route, $event->getResponse()->getStatusCode(), microtime(true) - $start);
        } catch (\Throwable $e) {
            $this->logger->warning('Метрики недоступны', ['error' => $e->getMessage()]);
        }
    }
}

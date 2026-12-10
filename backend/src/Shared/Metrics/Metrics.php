<?php

declare(strict_types=1);

namespace App\Shared\Metrics;

use Prometheus\CollectorRegistry;
use Prometheus\RenderTextFormat;
use Prometheus\Storage\Redis;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Технические метрики в формате Prometheus (задание п. 3.1.5). PHP не хранит состояние между
 * запросами, поэтому счётчики лежат в Redis и общие для всех процессов backend.
 */
final class Metrics
{
    private const NS = 'trustmrr';
    private ?CollectorRegistry $registry = null;

    public function __construct(#[Autowire(env: 'REDIS_URL')] private readonly string $redisUrl)
    {
    }

    public function httpRequest(string $method, string $route, int $status, float $seconds): void
    {
        $this->safe(function () use ($method, $route, $seconds, $status): void {
            $this->registry()->getOrRegisterCounter(self::NS, 'http_requests_total', 'HTTP-запросы', ['method', 'route', 'status'])
                ->inc([$method, $route, (string) $status]);
            $this->registry()->getOrRegisterHistogram(self::NS, 'http_request_duration_seconds', 'Длительность HTTP-запросов', ['route'], [0.05, 0.1, 0.25, 0.5, 1, 2.5, 5])
                ->observe($seconds, [$route]);
        });
    }

    public function externalCall(string $api, string $outcome, float $seconds): void
    {
        $this->safe(function () use ($api, $outcome, $seconds): void {
            $this->registry()->getOrRegisterCounter(self::NS, 'external_api_requests_total', 'Запросы к внешним API', ['api', 'outcome'])
                ->inc([$api, $outcome]);
            $this->registry()->getOrRegisterHistogram(self::NS, 'external_api_duration_seconds', 'Длительность запросов к внешним API', ['api'], [0.1, 0.5, 1, 2, 5, 10])
                ->observe($seconds, [$api]);
        });
    }

    /** @param 'published'|'processed'|'retried'|'dead_lettered'|'failed' $outcome */
    public function kafkaMessage(string $topic, string $outcome): void
    {
        $this->safe(function () use ($outcome, $topic): void {
            $this->registry()->getOrRegisterCounter(self::NS, 'kafka_messages_total', 'Сообщения Kafka', ['topic', 'outcome'])
                ->inc([$topic, $outcome]);
        });
    }

    public function businessEvent(string $event): void
    {
        $this->safe(function () use ($event): void {
            $this->registry()->getOrRegisterCounter(self::NS, 'business_events_total', 'Бизнес-операции', ['event'])->inc([$event]);
        });
    }

    public function render(): string
    {
        return (new RenderTextFormat())->render($this->registry()->getMetricFamilySamples());
    }

    /** Метрики не должны ломать бизнес-операции: недоступность Redis только логируется. */
    private function safe(callable $record): void
    {
        try {
            $record();
        } catch (\Throwable $e) {
            error_log('Метрики недоступны: '.$e->getMessage());
        }
    }

    private function registry(): CollectorRegistry
    {
        if (null === $this->registry) {
            $u = parse_url($this->redisUrl);
            $this->registry = new CollectorRegistry(new Redis([
                'host' => $u['host'] ?? 'redis', 'port' => $u['port'] ?? 6379, 'timeout' => 0.5, 'read_timeout' => '1',
            ]), false);
        }

        return $this->registry;
    }
}

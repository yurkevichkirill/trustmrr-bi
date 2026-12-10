<?php

declare(strict_types=1);

namespace App\Shared\Health;

use App\Shared\Metrics\Metrics;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/** Health check (PostgreSQL, Redis, Kafka) и метрики Prometheus (задание п. 3.1.5). */
#[AsController]
final readonly class HealthController
{
    public function __construct(
        private Connection $db,
        private Metrics $metrics,
        #[Autowire(env: 'REDIS_URL')] private string $redisUrl,
        #[Autowire(env: 'KAFKA_BROKERS')] private string $kafkaBrokers,
        /** Сети, из которых доступны метрики (через запятую, CIDR) */
        #[Autowire(env: 'METRICS_ALLOWED_IPS')] private string $metricsAllowedIps = '',
    ) {
    }

    #[Route('/health', name: 'app_health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        $checks = [
            'postgres' => $this->check(fn () => $this->db->executeQuery('SELECT 1')->fetchOne()),
            'redis' => $this->check(function (): void {
                $u = parse_url($this->redisUrl);
                $r = new \Redis();
                $r->connect($u['host'] ?? 'redis', $u['port'] ?? 6379, 1.0);
                $r->ping();
            }),
            'kafka' => $this->check(function (): void {
                $conf = new \RdKafka\Conf();
                $conf->set('bootstrap.servers', $this->kafkaBrokers);
                $conf->set('socket.timeout.ms', '2000');
                (new \RdKafka\Producer($conf))->getMetadata(true, null, 2000);
            }),
        ];
        $ok = !\in_array('down', $checks, true);

        return new JsonResponse(['status' => $ok ? 'up' : 'down', 'checks' => $checks], $ok ? 200 : 503);
    }

    #[Route('/metrics', name: 'app_metrics', methods: ['GET'])]
    public function metrics(\Symfony\Component\HttpFoundation\Request $request): Response
    {
        // Метрики — только для Prometheus из внутренней сети Docker и локальных адресов
        if (!\Symfony\Component\HttpFoundation\IpUtils::checkIp((string) $request->getClientIp(), array_map('trim', explode(',', $this->metricsAllowedIps)))) {
            return new Response('Forbidden', 403);
        }

        return new Response($this->metrics->render(), 200, ['Content-Type' => 'text/plain; version=0.0.4']);
    }

    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'up';
        } catch (\Throwable) {
            return 'down';
        }
    }
}

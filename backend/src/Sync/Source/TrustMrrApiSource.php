<?php

declare(strict_types=1);

namespace App\Sync\Source;

use App\Shared\Metrics\Metrics;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Клиент TrustMRR API v1 (Bearer-ключ из переменной окружения TRUSTMRR_API_KEY).
 * Перед каждым запросом ждёт токен лимитера (10 запросов в минуту на ключ); таймауты и повторы
 * при 429/5xx — в настройках клиента trustmrr.client. Ключ в логи не попадает.
 */
final readonly class TrustMrrApiSource implements StartupSourceInterface
{
    public const PAGE_SIZE = 10;

    public function __construct(
        #[Autowire(service: 'trustmrr.client')] private HttpClientInterface $http,
        #[Autowire(service: 'limiter.trustmrr_api')] private RateLimiterFactoryInterface $limiter,
        private Metrics $metrics,
        #[Autowire(service: 'monolog.logger.integration')] private LoggerInterface $logger,
    ) {
    }

    public function listPage(int $page, bool $onSaleOnly): array
    {
        $query = ['page' => $page, 'limit' => self::PAGE_SIZE] + ($onSaleOnly ? ['onSale' => 'true'] : ['sort' => 'revenue-desc']);
        $body = $this->get('startups', $query);

        return ['items' => $body['data'] ?? [], 'hasMore' => (bool) ($body['meta']['hasMore'] ?? false),
            'total' => (int) ($body['meta']['total'] ?? 0), 'requests' => 1];
    }

    public function details(string $slug): ?array
    {
        try {
            return $this->get('startups/'.rawurlencode($slug), [])['data'] ?? null;
        } catch (HttpExceptionInterface $e) {
            if (404 === $e->getResponse()->getStatusCode()) {
                return null;
            }
            throw $e;
        }
    }

    /** @param array<string, scalar> $query @return array<string, mixed> */
    private function get(string $path, array $query): array
    {
        $this->limiter->create('trustmrr')->reserve()->wait();
        $start = microtime(true);
        try {
            $response = $this->http->request('GET', $path, ['query' => $query]);
            $data = $response->toArray();
            $this->metrics->externalCall('trustmrr', 'ok', microtime(true) - $start);
            $this->logger->info('Запрос к TrustMRR API', ['path' => $path, 'query' => $query, 'status' => $response->getStatusCode(),
                'ms' => (int) ((microtime(true) - $start) * 1000), 'rate_remaining' => $response->getHeaders(false)['x-ratelimit-remaining'][0] ?? null]);

            return $data;
        } catch (\Throwable $e) {
            $this->metrics->externalCall('trustmrr', 'error', microtime(true) - $start);
            $this->logger->error('Ошибка запроса к TrustMRR API', ['path' => $path, 'query' => $query, 'error' => $e->getMessage()]);
            throw $e;
        }
    }
}

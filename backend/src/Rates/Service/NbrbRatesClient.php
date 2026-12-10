<?php

declare(strict_types=1);

namespace App\Rates\Service;

use App\Shared\Metrics\Metrics;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Клиент API курсов валют НБ РБ: GET /exrates/rates/{код}?parammode=2[&ondate=YYYY-MM-DD].
 * Без аутентификации; таймауты и повторы заданы в настройках клиента nbrb.client.
 */
final readonly class NbrbRatesClient
{
    public function __construct(
        #[Autowire(service: 'nbrb.client')] private HttpClientInterface $http,
        private Metrics $metrics,
        #[Autowire(service: 'monolog.logger.integration')] private LoggerInterface $logger,
    ) {
    }

    /** @return array{currency: string, date: \DateTimeImmutable, rate: string, scale: int} */
    public function fetch(string $currency, ?\DateTimeImmutable $onDate = null): array
    {
        $query = ['parammode' => 2] + ($onDate ? ['ondate' => $onDate->format('Y-m-d')] : []);
        $start = microtime(true);
        try {
            $response = $this->http->request('GET', 'exrates/rates/'.rawurlencode($currency), ['query' => $query]);
            $d = $response->toArray();
            $this->metrics->externalCall('nbrb', 'ok', microtime(true) - $start);
        } catch (\Throwable $e) {
            $this->metrics->externalCall('nbrb', 'error', microtime(true) - $start);
            $this->logger->error('API НБ РБ недоступно', ['currency' => $currency, 'error' => $e->getMessage()]);
            throw $e;
        }
        $this->logger->info('Получен курс НБ РБ', ['currency' => $d['Cur_Abbreviation'] ?? $currency, 'date' => $d['Date'] ?? null,
            'rate' => $d['Cur_OfficialRate'] ?? null, 'ms' => (int) ((microtime(true) - $start) * 1000)]);

        return [
            'currency' => (string) $d['Cur_Abbreviation'],
            'date' => new \DateTimeImmutable(substr((string) $d['Date'], 0, 10)),
            'rate' => number_format((float) $d['Cur_OfficialRate'], 4, '.', ''),
            'scale' => (int) $d['Cur_Scale'],
        ];
    }
}

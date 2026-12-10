<?php

declare(strict_types=1);

namespace App\Sync\Service;

use App\Catalog\Entity\Startup;
use App\Rates\Service\RatesService;
use App\Shared\Kafka\EventPublisherInterface;
use App\Shared\Kafka\Topics;
use App\Shared\Metrics\Metrics;
use App\Sync\Entity\SyncRun;
use App\Sync\Enum\SyncScope;
use App\Sync\Enum\SyncStatus;
use App\Sync\Source\StartupSourceInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Выполнение синхронизации (шаги 4–7 сценария 8.1): постраничная загрузка списка с контрольной точкой
 * (last_page), карточки листингов на продаже, флаги качества, курс НБ РБ на дату синхронизации,
 * событие trustmrr.sync.completed для аналитического сервиса.
 */
final readonly class SyncService
{
    /** Карточку перезагружаем, если она старше недели. */
    private const DETAILS_MAX_AGE = 'P7D';
    /** Подряд неудачных страниц, после которых синхронизация завершается как PARTIAL. */
    private const MAX_PAGE_FAILURES = 3;

    public function __construct(
        private EntityManagerInterface $em,
        private StartupIngestor $ingestor,
        private RatesService $rates,
        private EventPublisherInterface $publisher,
        private Metrics $metrics,
        #[Autowire(service: 'monolog.logger.integration')] private LoggerInterface $logger,
    ) {
    }

    public function run(int $syncRunId, StartupSourceInterface $source): SyncRun
    {
        $run = $this->em->find(SyncRun::class, $syncRunId) ?? throw new \InvalidArgumentException("Нет синхронизации $syncRunId");
        if ($run->status->isFinished()) {
            $this->logger->info('Синхронизация уже завершена, повтор пропущен', ['sync_run_id' => $syncRunId]);

            return $run;
        }
        $run->start();
        $this->em->flush();
        $onSaleOnly = SyncScope::OnSale === $run->scope;
        $started = microtime(true);
        $page = $run->lastPage + 1;
        $failures = 0;
        $status = SyncStatus::Completed;
        $error = null;

        try {
            while (true) {
                try {
                    $result = $source->listPage($page, $onSaleOnly);
                    $failures = 0;
                } catch (\Throwable $e) {
                    // Неверный или отозванный ключ API — повторять бессмысленно, синхронизация завершается ошибкой
                    if ($e instanceof \Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface
                        && \in_array($e->getResponse()->getStatusCode(), [401, 403], true)) {
                        throw $e;
                    }
                    if (++$failures >= self::MAX_PAGE_FAILURES) {
                        [$status, $error] = [SyncStatus::Partial, "Страница $page не получена: ".$e->getMessage()];
                        break;
                    }
                    continue;
                }
                $requests = $result['requests'];
                $fetchedAt = new \DateTimeImmutable();
                foreach ($result['items'] as $item) {
                    $details = null;
                    if (true === ($item['onSale'] ?? false) && $this->needsDetails((string) $item['slug'])) {
                        try {
                            $details = $source->details((string) $item['slug']);
                            $requests += $result['requests'];
                        } catch (\Throwable $e) {
                            $this->logger->warning('Карточка не получена', ['slug' => $item['slug'], 'error' => $e->getMessage()]);
                        }
                    }
                    $at = isset($item['_fetchedAt']) ? new \DateTimeImmutable($item['_fetchedAt']) : $fetchedAt;
                    $this->ingestor->ingest($item, $details, $run, $at);
                }
                $run->pageDone($page, \count($result['items']), $requests);
                $this->em->flush();
                $this->em->clear();
                $this->ingestor->reset();
                $run = $this->em->find(SyncRun::class, $syncRunId);
                if (1 === $page % 10) {
                    $this->logger->info('Синхронизация: прогресс', ['sync_run_id' => $syncRunId, 'page' => $page, 'total' => $result['total'], 'records' => $run->recordsReceived]);
                }
                if (!$result['hasMore']) {
                    break;
                }
                ++$page;
            }
        } catch (\Throwable $e) {
            // EntityManager после ошибки БД закрыт — статус фиксируется напрямую через соединение
            $this->em->getConnection()->executeStatement(
                "UPDATE sync_runs SET status = 'FAILED', finished_at = now(), error_message = ? WHERE id = ?",
                [mb_substr($e->getMessage(), 0, 2000), $syncRunId],
            );
            $this->logger->error('Синхронизация завершилась ошибкой', ['sync_run_id' => $syncRunId, 'error' => $e->getMessage()]);
            $this->metrics->businessEvent('sync_failed');
            throw $e;
        }

        $this->rates->ensureRate(new \DateTimeImmutable());
        $run->finish($status, $error);
        $this->em->flush();
        $this->logger->info('Синхронизация завершена', ['sync_run_id' => $syncRunId, 'status' => $status->value,
            'records' => $run->recordsReceived, 'requests' => $run->requestsMade, 'seconds' => (int) (microtime(true) - $started)]);
        $this->metrics->businessEvent('sync_'.strtolower($status->value));
        $this->publisher->publish(Topics::SYNC_COMPLETED, 'SyncCompleted', [
            'syncRunId' => $syncRunId, 'status' => $status->value, 'recordsReceived' => $run->recordsReceived,
            'finishedAt' => $run->finishedAt?->format(\DATE_ATOM),
        ], (string) $syncRunId);

        return $run;
    }

    private function needsDetails(string $slug): bool
    {
        $fetched = $this->em->createQueryBuilder()->select('s.detailsFetchedAt')->from(Startup::class, 's')
            ->where('s.slug = :slug')->setParameter('slug', $slug)->getQuery()->getOneOrNullResult();

        return null === $fetched || null === $fetched['detailsFetchedAt']
            || $fetched['detailsFetchedAt'] < (new \DateTimeImmutable())->sub(new \DateInterval(self::DETAILS_MAX_AGE));
    }
}

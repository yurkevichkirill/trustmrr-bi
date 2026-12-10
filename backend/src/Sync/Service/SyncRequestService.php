<?php

declare(strict_types=1);

namespace App\Sync\Service;

use App\Auth\Entity\User;
use App\Shared\Kafka\EventPublisherInterface;
use App\Shared\Kafka\Topics;
use App\Shared\Metrics\Metrics;
use App\Sync\Entity\SyncRun;
use App\Sync\Enum\SyncScope;
use App\Sync\Enum\SyncStatus;
use App\Sync\Enum\SyncTrigger;
use App\Sync\Repository\SyncRunRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Запуск синхронизации (UC-17): создаёт sync_runs и публикует trustmrr.sync.requested. */
final readonly class SyncRequestService
{
    public function __construct(
        private EntityManagerInterface $em,
        private SyncRunRepository $runs,
        private EventPublisherInterface $publisher,
        private Metrics $metrics,
        #[Autowire(service: 'monolog.logger.business')] private LoggerInterface $logger,
    ) {
    }

    public function request(SyncTrigger $trigger, SyncScope $scope, ?User $by = null): SyncRun
    {
        // Зависшие запуски (запрос ушёл в DLT или процесс упал) не блокируют новые: REQUESTED дольше 15 мин,
        // RUNNING дольше 12 ч считаются неуспешными
        $this->em->getConnection()->executeStatement("UPDATE sync_runs SET status = 'FAILED', finished_at = now(),
            error_message = 'Запуск не завершился вовремя' WHERE (status = 'REQUESTED' AND requested_at < now() - interval '15 minutes')
            OR (status = 'RUNNING' AND started_at < now() - interval '12 hours')");
        if ($this->runs->count(['status' => [SyncStatus::Requested, SyncStatus::Running]]) > 0) {
            throw new \DomainException('Синхронизация уже выполняется');
        }
        $run = new SyncRun($trigger, $scope, $by);
        $this->em->persist($run);
        $this->em->flush();
        $this->publisher->publish(Topics::SYNC_REQUESTED, 'SyncRequested', [
            'syncRunId' => (int) $run->id, 'trigger' => $trigger->value, 'scope' => $scope->value,
            'requestedBy' => null !== $by ? (int) $by->id : null,
        ], (string) $run->id);
        $this->logger->info('Запрошена синхронизация', ['sync_run_id' => $run->id, 'trigger' => $trigger->value, 'scope' => $scope->value]);
        $this->metrics->businessEvent('sync_requested');

        return $run;
    }
}

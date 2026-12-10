<?php

declare(strict_types=1);

namespace App\Sync\Service;

use App\Shared\Kafka\EventEnvelope;
use App\Shared\Kafka\KafkaHandlerInterface;
use App\Shared\Kafka\Topics;
use App\Sync\Entity\SyncRun;
use App\Sync\Enum\SyncStatus;
use App\Sync\Message\RunSync;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Обработчик trustmrr.sync.requested (решение 24 модели): переводит синхронизацию в RUNNING и ставит
 * длительную задачу в очередь Messenger, после чего смещение Kafka фиксируется. Так консьюмер не
 * держит сообщение часами и не выпадает из группы; повторная доставка не запускает синхронизацию дважды.
 */
final readonly class SyncRequestedHandler implements KafkaHandlerInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private MessageBusInterface $bus,
        #[Autowire(service: 'monolog.logger.integration')] private LoggerInterface $logger,
    ) {
    }

    public static function topic(): string
    {
        return Topics::SYNC_REQUESTED;
    }

    public function handle(EventEnvelope $event): void
    {
        $id = (int) ($event->payload['syncRunId'] ?? 0);
        $run = $this->em->find(SyncRun::class, $id) ?? throw new \App\Shared\Kafka\InvalidMessageException("Нет синхронизации $id");
        if (SyncStatus::Requested !== $run->status) {
            $this->logger->info('Повторная доставка запроса синхронизации, пропуск', ['sync_run_id' => $id, 'status' => $run->status->value]);

            return;
        }
        $run->start();
        $this->em->flush();
        $this->bus->dispatch(new RunSync($id, $event->correlationId));
    }
}

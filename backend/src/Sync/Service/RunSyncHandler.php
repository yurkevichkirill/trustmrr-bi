<?php

declare(strict_types=1);

namespace App\Sync\Service;

use App\Notification\Service\NotificationService;
use App\Shared\Logging\CorrelationId;
use App\Sync\Enum\SyncScope;
use App\Sync\Enum\SyncTrigger;
use App\Sync\Message\RequestScheduledSync;
use App\Sync\Message\RunSync;
use App\Sync\Source\TrustMrrApiSource;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Обработчики очереди Messenger модуля синхронизации. */
final readonly class RunSyncHandler
{
    public function __construct(
        private SyncService $sync,
        private SyncRequestService $requests,
        private TrustMrrApiSource $api,
        private CorrelationId $correlationId,
        private NotificationService $notifications,
    ) {
    }

    #[AsMessageHandler]
    public function run(RunSync $message): void
    {
        $this->correlationId->set($message->correlationId);
        try {
            $run = $this->sync->run($message->syncRunId, $this->api);
            if (\App\Sync\Enum\SyncStatus::Partial === $run->status) {
                $this->notifications->notifyAdmins('SYNC_FAILED', sprintf('Синхронизация %d завершена частично: %s', $message->syncRunId, mb_substr((string) $run->errorMessage, 0, 150)));
            }
        } catch (\Throwable $e) {
            $this->notifications->notifyAdmins('SYNC_FAILED', sprintf('Синхронизация %d завершилась ошибкой: %s', $message->syncRunId, mb_substr($e->getMessage(), 0, 150)));
            // Статус FAILED уже записан: повторы Messenger бесполезны, сообщение сразу уходит в failed-транспорт
            throw new \Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException($e->getMessage(), 0, $e);
        }
    }

    /** Ежедневная синхронизация по расписанию (если не выполняется другая). */
    #[AsMessageHandler]
    public function scheduled(RequestScheduledSync $message): void
    {
        try {
            $this->requests->request(SyncTrigger::Scheduled, SyncScope::OnSale);
        } catch (\DomainException) {
            // синхронизация уже идёт — пропускаем запуск по расписанию
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Shared\Kafka\EventEnvelope;
use App\Shared\Kafka\KafkaHandlerInterface;
use App\Shared\Kafka\Topics;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * analytics.model.recalculated: сброс кэша агрегатов (дашборды и тенденции читают новую версию модели)
 * и уведомление администраторов, если версия деградировала или не рассчитана.
 */
final readonly class ModelRecalculatedHandler implements KafkaHandlerInterface
{
    public function __construct(
        #[Autowire(service: 'cache.app')] private AdapterInterface $cache,
        private NotificationService $notifications,
        #[Autowire(service: 'monolog.logger.business')] private LoggerInterface $logger,
    ) {
    }

    public static function topic(): string
    {
        return Topics::MODEL_RECALCULATED;
    }

    public function handle(EventEnvelope $event): void
    {
        $p = $event->payload;
        $this->cache->clear();
        $this->logger->info('Кэш аналитики сброшен после пересчёта модели', ['model_run_id' => $p['modelRunId'] ?? null, 'status' => $p['status'] ?? null]);
        if (\in_array($p['status'] ?? null, ['DEGRADED', 'FAILED'], true)) {
            $this->notifications->notifyAdmins('MODEL_DEGRADED', sprintf('Модель %s: версия %s в статусе %s (R² = %s)',
                $p['modelCode'] ?? '?', $p['modelRunId'] ?? '?', $p['status'], $p['r2'] ?? '—'));
        }
    }
}

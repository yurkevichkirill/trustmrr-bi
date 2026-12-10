<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Shared\Metrics\Metrics;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Создание уведомлений. Вставка идемпотентна (ON CONFLICT по UNIQUE(user_id, anomaly_id)): повторная
 * доставка события Kafka не создаёт дублей. Уведомления внутри приложения считаются доставленными (SENT).
 */
final readonly class NotificationService
{
    public function __construct(
        private Connection $db,
        private Metrics $metrics,
        #[Autowire(service: 'monolog.logger.business')] private LoggerInterface $logger,
    ) {
    }

    /** Уведомления по новой аномалии — подписчикам с подходящими типом, категорией и условием «только избранное». */
    public function forAnomaly(int $anomalyId, string $title): int
    {
        $n = $this->db->executeStatement(<<<'SQL'
            INSERT INTO notifications (user_id, kind, anomaly_id, title, status, created_at, sent_at)
            SELECT DISTINCT ns.user_id, 'ANOMALY', a.id, :title, 'SENT', now(), now()
            FROM anomalies a JOIN startups s ON s.id = a.startup_id
            JOIN notification_subscriptions ns ON ns.anomaly_type_id = a.anomaly_type_id AND ns.is_active
            JOIN users u ON u.id = ns.user_id AND u.status = 'ACTIVE'
            WHERE a.id = :id AND (ns.category_id IS NULL OR ns.category_id = s.category_id)
              AND (NOT ns.watchlist_only OR EXISTS (SELECT 1 FROM watchlist_items w WHERE w.user_id = ns.user_id AND w.startup_id = s.id))
            ON CONFLICT (user_id, anomaly_id) DO NOTHING
            SQL, ['id' => $anomalyId, 'title' => mb_substr($title, 0, 255)]);
        if ($n > 0) {
            $this->logger->info('Созданы уведомления об аномалии', ['anomaly_id' => $anomalyId, 'count' => $n]);
            $this->metrics->businessEvent('notifications_created');
        }

        return $n;
    }

    /** Системные уведомления администраторам (деградация модели, сбой синхронизации). */
    public function notifyAdmins(string $kind, string $title): int
    {
        return $this->db->executeStatement(<<<'SQL'
            INSERT INTO notifications (user_id, kind, title, status, created_at, sent_at)
            SELECT u.id, :kind, :title, 'SENT', now(), now() FROM users u JOIN roles r ON r.id = u.role_id
            WHERE r.code = 'ROLE_ADMIN' AND u.status = 'ACTIVE'
            SQL, ['kind' => $kind, 'title' => mb_substr($title, 0, 255)]);
    }
}

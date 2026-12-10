<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Shared\Kafka\EventEnvelope;
use App\Shared\Kafka\InvalidMessageException;
use App\Shared\Kafka\KafkaHandlerInterface;
use App\Shared\Kafka\Topics;

/** analytics.anomaly.detected → уведомления подписчикам (шаг 12 сценария 8.1). */
final readonly class AnomalyDetectedHandler implements KafkaHandlerInterface
{
    private const TITLES = [
        'OVERPRICED' => 'Цена выше справедливой', 'UNDERPRICED' => 'Цена ниже справедливой',
        'DATA_INCONSISTENCY' => 'Противоречивые данные', 'EXTREME_GROWTH' => 'Экстремальный рост', 'OUTLIER' => 'Выброс',
    ];

    public function __construct(private NotificationService $notifications)
    {
    }

    public static function topic(): string
    {
        return Topics::ANOMALY_DETECTED;
    }

    public function handle(EventEnvelope $event): void
    {
        $p = $event->payload;
        if (!isset($p['anomalyId'], $p['anomalyType'], $p['slug'])) {
            throw new InvalidMessageException('Нет anomalyId, anomalyType или slug');
        }
        $title = (self::TITLES[$p['anomalyType']] ?? $p['anomalyType']).': '.$p['slug'];
        if (isset($p['askingPrice'], $p['fairPrice']) && $p['fairPrice'] > 0) {
            $title .= sprintf(' (цена в %s раза %s модельной)', number_format(max($p['askingPrice'] / $p['fairPrice'], $p['fairPrice'] / $p['askingPrice']), 1, ',', ''),
                $p['askingPrice'] > $p['fairPrice'] ? 'выше' : 'ниже');
        }
        $this->notifications->forAnomaly((int) $p['anomalyId'], $title);
    }
}

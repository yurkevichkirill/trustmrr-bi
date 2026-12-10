<?php

declare(strict_types=1);

namespace App\Shared\Kafka;

/** Топики системы (раздел 6 модели). Для каждого есть DLT: <топик>.DLT. */
final class Topics
{
    public const SYNC_REQUESTED = 'trustmrr.sync.requested';
    public const SYNC_COMPLETED = 'trustmrr.sync.completed';
    public const MODEL_RECALCULATED = 'analytics.model.recalculated';
    public const ANOMALY_DETECTED = 'analytics.anomaly.detected';

    public static function dlt(string $topic): string
    {
        return $topic.'.DLT';
    }
}

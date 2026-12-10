<?php

declare(strict_types=1);

namespace App\Sync\Message;

/** Команда локальной очереди Messenger: выполнить синхронизацию (длительная задача вне Kafka-консьюмера). */
final readonly class RunSync
{
    public function __construct(public int $syncRunId, public string $correlationId)
    {
    }
}

<?php

declare(strict_types=1);

namespace App\Shared\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/** Добавляет correlation_id в каждую запись лога. */
#[AsMonologProcessor]
final readonly class CorrelationIdProcessor implements ProcessorInterface
{
    public function __construct(private CorrelationId $correlationId)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(extra: $record->extra + ['correlation_id' => $this->correlationId->get()]);
    }
}

<?php

declare(strict_types=1);

namespace App\Sync\Enum;

/** Жизненный цикл синхронизации (раздел 9 модели). */
enum SyncStatus: string
{
    case Requested = 'REQUESTED';
    case Running = 'RUNNING';
    case Completed = 'COMPLETED';
    case Partial = 'PARTIAL';
    case Failed = 'FAILED';

    public function isFinished(): bool
    {
        return \in_array($this, [self::Completed, self::Partial, self::Failed], true);
    }
}

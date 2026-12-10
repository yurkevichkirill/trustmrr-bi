<?php

declare(strict_types=1);

namespace App\Notification\Enum;

enum NotificationKind: string
{
    case Anomaly = 'ANOMALY';
    case ModelDegraded = 'MODEL_DEGRADED';
    case SyncFailed = 'SYNC_FAILED';
}

<?php

declare(strict_types=1);

namespace App\Sync\Enum;

enum SyncTrigger: string
{
    case Scheduled = 'SCHEDULED';
    case Manual = 'MANUAL';
}

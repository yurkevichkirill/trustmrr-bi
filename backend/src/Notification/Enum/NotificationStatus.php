<?php

declare(strict_types=1);

namespace App\Notification\Enum;

enum NotificationStatus: string
{
    case Created = 'CREATED';
    case Sent = 'SENT';
    case Read = 'READ';
    case Failed = 'FAILED';
}

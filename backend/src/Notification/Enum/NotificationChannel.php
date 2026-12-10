<?php

declare(strict_types=1);

namespace App\Notification\Enum;

enum NotificationChannel: string
{
    case InApp = 'IN_APP';
    case Email = 'EMAIL';
}

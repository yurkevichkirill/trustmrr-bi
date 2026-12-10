<?php

declare(strict_types=1);

namespace App\Sync\Enum;

/** Объём синхронизации: только листинги на продаже с карточками или весь каталог. */
enum SyncScope: string
{
    case OnSale = 'ON_SALE';
    case Full = 'FULL';
}

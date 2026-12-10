<?php

declare(strict_types=1);

namespace App\Anomaly\Enum;

/** Жизненный цикл аномалии (раздел 9 модели): NEW → CONFIRMED | REJECTED; NEW, CONFIRMED → CLOSED. */
enum AnomalyStatus: string
{
    case New = 'NEW';
    case Confirmed = 'CONFIRMED';
    case Rejected = 'REJECTED';
    case Closed = 'CLOSED';
}

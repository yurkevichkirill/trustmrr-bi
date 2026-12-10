<?php

declare(strict_types=1);

namespace App\Analytics\Enum;

/** Встроенные модели, выбранные на этапе 1 исследования. */
enum ModelCode: string
{
    case FairPrice = 'FAIR_PRICE';
    case Segments = 'SEGMENTS';
}

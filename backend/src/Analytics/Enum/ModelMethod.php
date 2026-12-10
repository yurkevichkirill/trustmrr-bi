<?php

declare(strict_types=1);

namespace App\Analytics\Enum;

enum ModelMethod: string
{
    case OlsLog = 'OLS_LOG';
    case Kmeans = 'KMEANS';
}

<?php

declare(strict_types=1);

namespace App\Sync\Enum;

/**
 * Действие правила целостности: только пометить снимок, не использовать фактор (рост — при R01,
 * возраст — при R09/R10) или исключить снимок из выборок моделей (R02, R15).
 */
enum RuleAction: string
{
    case Flag = 'FLAG';
    case IgnoreFactor = 'IGNORE_FACTOR';
    case ExcludeFromModel = 'EXCLUDE_FROM_MODEL';
}

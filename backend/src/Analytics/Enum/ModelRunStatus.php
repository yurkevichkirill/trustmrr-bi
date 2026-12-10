<?php

declare(strict_types=1);

namespace App\Analytics\Enum;

/** Жизненный цикл версии модели (раздел 9 модели системы). */
enum ModelRunStatus: string
{
    case Created = 'CREATED';
    case Training = 'TRAINING';
    case Validating = 'VALIDATING';
    case Active = 'ACTIVE';
    case Degraded = 'DEGRADED';
    case Failed = 'FAILED';
    case Archived = 'ARCHIVED';
}

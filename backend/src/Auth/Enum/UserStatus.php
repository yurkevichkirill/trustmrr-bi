<?php

declare(strict_types=1);

namespace App\Auth\Enum;

/** Состояние учётной записи (раздел 9 модели: ACTIVE ⇄ BLOCKED). */
enum UserStatus: string
{
    case Active = 'ACTIVE';
    case Blocked = 'BLOCKED';
}

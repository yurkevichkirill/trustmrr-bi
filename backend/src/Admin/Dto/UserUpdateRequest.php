<?php

declare(strict_types=1);

namespace App\Admin\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Изменение пользователя администратором (UC-19). */
final readonly class UserUpdateRequest
{
    public function __construct(
        #[Assert\Choice(choices: ['ROLE_ANALYST', 'ROLE_ADMIN'])] public ?string $role = null,
        #[Assert\Choice(choices: ['ACTIVE', 'BLOCKED'])] public ?string $status = null,
    ) {
    }
}

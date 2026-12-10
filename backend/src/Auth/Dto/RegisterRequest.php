<?php

declare(strict_types=1);

namespace App\Auth\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Тело запроса регистрации (UC-01). */
final readonly class RegisterRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
        public string $email = '',
        #[Assert\NotBlank, Assert\Length(min: 2, max: 120)]
        public string $fullName = '',
        #[Assert\NotBlank, Assert\Length(min: 8, max: 72)]
        #[Assert\Regex(pattern: '/^(?=.*\p{L})(?=.*\d).+$/u', message: 'Пароль должен содержать буквы и цифры')]
        public string $password = '',
    ) {
    }
}

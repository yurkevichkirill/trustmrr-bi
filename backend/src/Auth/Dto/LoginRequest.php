<?php

declare(strict_types=1);

namespace App\Auth\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Тело запроса входа (UC-02). */
final readonly class LoginRequest
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email]
        public string $email = '',
        #[Assert\NotBlank]
        public string $password = '',
    ) {
    }
}

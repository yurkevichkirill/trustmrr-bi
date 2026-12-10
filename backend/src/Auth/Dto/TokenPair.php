<?php

declare(strict_types=1);

namespace App\Auth\Dto;

use App\Auth\Entity\User;

/** Результат входа или обновления: access JWT и refresh-токен (открытый текст — только для cookie). */
final readonly class TokenPair
{
    public function __construct(
        public string $accessToken,
        public int $expiresIn,
        public string $refreshToken,
        public \DateTimeImmutable $refreshExpiresAt,
        public User $user,
    ) {
    }
}

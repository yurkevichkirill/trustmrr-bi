<?php

declare(strict_types=1);

namespace App\Shared\Logging;

use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Сквозной идентификатор корреляции: берётся из заголовка X-Correlation-Id запроса или сообщения Kafka,
 * иначе генерируется. Попадает во все записи лога и в заголовки исходящих сообщений.
 */
final class CorrelationId implements ResetInterface
{
    private ?string $current = null;

    public function get(): string
    {
        return $this->current ??= Uuid::v7()->toRfc4122();
    }

    public function set(?string $id): void
    {
        $this->current = (null !== $id && '' !== $id && \strlen($id) <= 64) ? $id : Uuid::v7()->toRfc4122();
    }

    public function reset(): void
    {
        $this->current = null;
    }
}

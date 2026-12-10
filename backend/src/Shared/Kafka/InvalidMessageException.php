<?php

declare(strict_types=1);

namespace App\Shared\Kafka;

/** Неисправимая ошибка сообщения (формат, контракт): повторять бессмысленно, сообщение уходит в DLT сразу. */
final class InvalidMessageException extends \RuntimeException
{
}

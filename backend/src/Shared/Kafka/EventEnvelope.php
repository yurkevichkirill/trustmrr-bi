<?php

declare(strict_types=1);

namespace App\Shared\Kafka;

use Symfony\Component\Uid\Uuid;

/**
 * Конверт события Kafka (раздел 6 модели): {eventId, eventType, occurredAt, correlationId, payload}.
 * eventId позволяет проследить сообщение в логах и DLT; идемпотентность обработки обеспечивают проверки
 * статусов и уникальные ключи в БД (повторная доставка не создаёт дублей).
 */
final readonly class EventEnvelope
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $eventId,
        public string $eventType,
        public \DateTimeImmutable $occurredAt,
        public string $correlationId,
        public array $payload,
    ) {
    }

    /** @param array<string, mixed> $payload */
    public static function create(string $eventType, array $payload, string $correlationId): self
    {
        return new self(Uuid::v7()->toRfc4122(), $eventType, new \DateTimeImmutable(), $correlationId, $payload);
    }

    public function toJson(): string
    {
        return json_encode([
            'eventId' => $this->eventId, 'eventType' => $this->eventType,
            'occurredAt' => $this->occurredAt->format(\DATE_RFC3339_EXTENDED),
            'correlationId' => $this->correlationId, 'payload' => $this->payload,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /** @throws InvalidMessageException сообщение не соответствует контракту — сразу в DLT */
    public static function fromJson(string $json): self
    {
        try {
            $d = json_decode($json, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidMessageException('Сообщение не является JSON: '.$e->getMessage());
        }
        foreach (['eventId', 'eventType', 'occurredAt', 'payload'] as $k) {
            if (!isset($d[$k])) {
                throw new InvalidMessageException("В сообщении нет поля $k");
            }
        }
        if (!\is_array($d['payload'])) {
            throw new InvalidMessageException('payload должен быть объектом');
        }

        return new self((string) $d['eventId'], (string) $d['eventType'], new \DateTimeImmutable((string) $d['occurredAt']),
            (string) ($d['correlationId'] ?? $d['eventId']), $d['payload']);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Kafka\EventEnvelope;
use App\Shared\Kafka\EventPublisherInterface;

/** Публикатор событий для тестов HTTP API: сохраняет события в памяти вместо Kafka. */
final class InMemoryEventPublisher implements EventPublisherInterface
{
    /** @var list<array{topic: string, key: ?string, event: EventEnvelope}> */
    public array $published = [];

    public function publish(string $topic, string $eventType, array $payload, ?string $key = null, array $headers = []): EventEnvelope
    {
        $e = EventEnvelope::create($eventType, $payload, 'test');
        $this->published[] = ['topic' => $topic, 'key' => $key, 'event' => $e];

        return $e;
    }

    public function publishRaw(string $topic, string $value, ?string $key, array $headers): void
    {
        $this->published[] = ['topic' => $topic, 'key' => $key, 'event' => EventEnvelope::fromJson($value)];
    }
}

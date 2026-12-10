<?php

declare(strict_types=1);

namespace App\Shared\Kafka;

interface EventPublisherInterface
{
    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    public function publish(string $topic, string $eventType, array $payload, ?string $key = null, array $headers = []): EventEnvelope;

    /** @param array<string, string> $headers */
    public function publishRaw(string $topic, string $value, ?string $key, array $headers): void;
}

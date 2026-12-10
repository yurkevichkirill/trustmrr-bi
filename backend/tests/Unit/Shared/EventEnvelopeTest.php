<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Kafka\EventEnvelope;
use App\Shared\Kafka\InvalidMessageException;
use PHPUnit\Framework\TestCase;

/** Контракт конверта события Kafka. */
final class EventEnvelopeTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $e = EventEnvelope::create('SyncRequested', ['syncRunId' => 7, 'note' => 'тест'], 'corr-1');
        $back = EventEnvelope::fromJson($e->toJson());
        self::assertSame($e->eventId, $back->eventId);
        self::assertSame('SyncRequested', $back->eventType);
        self::assertSame('corr-1', $back->correlationId);
        self::assertSame(['syncRunId' => 7, 'note' => 'тест'], $back->payload);
    }

    public function testInvalidJsonIsNotRetriable(): void
    {
        $this->expectException(InvalidMessageException::class);
        EventEnvelope::fromJson('{oops');
    }

    public function testMissingFieldIsNotRetriable(): void
    {
        $this->expectException(InvalidMessageException::class);
        EventEnvelope::fromJson('{"eventId":"1","eventType":"X","payload":{}}');
    }
}

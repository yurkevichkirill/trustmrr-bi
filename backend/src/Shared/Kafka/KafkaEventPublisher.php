<?php

declare(strict_types=1);

namespace App\Shared\Kafka;

use App\Shared\Logging\CorrelationId;
use App\Shared\Metrics\Metrics;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Продюсер Kafka на php-rdkafka: acks=all и идемпотентный режим (без дублей при повторной отправке),
 * синхронное подтверждение доставки (flush с таймаутом) — событие не теряется молча.
 */
final class KafkaEventPublisher implements EventPublisherInterface
{
    private const FLUSH_TIMEOUT_MS = 10_000;
    private ?\RdKafka\Producer $producer = null;

    public function __construct(
        #[Autowire(env: 'KAFKA_BROKERS')] private readonly string $brokers,
        private readonly CorrelationId $correlationId,
        private readonly Metrics $metrics,
        #[Autowire(service: 'monolog.logger.kafka')] private readonly LoggerInterface $logger,
    ) {
    }

    public function publish(string $topic, string $eventType, array $payload, ?string $key = null, array $headers = []): EventEnvelope
    {
        $envelope = EventEnvelope::create($eventType, $payload, $this->correlationId->get());
        $this->publishRaw($topic, $envelope->toJson(), $key, $headers + [
            'eventType' => $eventType, 'correlationId' => $envelope->correlationId,
        ]);
        $this->logger->info('Событие опубликовано', ['topic' => $topic, 'event_type' => $eventType, 'event_id' => $envelope->eventId, 'key' => $key]);

        return $envelope;
    }

    public function publishRaw(string $topic, string $value, ?string $key, array $headers): void
    {
        $producer = $this->producer();
        $producer->newTopic($topic)->producev(\RD_KAFKA_PARTITION_UA, 0, $value, $key, $headers);
        $producer->poll(0);
        $result = $producer->flush(self::FLUSH_TIMEOUT_MS);
        if (\RD_KAFKA_RESP_ERR_NO_ERROR !== $result) {
            $this->metrics->kafkaMessage($topic, 'failed');
            throw new \RuntimeException(sprintf('Kafka не подтвердила доставку в %s: %s', $topic, rd_kafka_err2str($result)));
        }
        $this->metrics->kafkaMessage($topic, 'published');
    }

    private function producer(): \RdKafka\Producer
    {
        if (null === $this->producer) {
            $conf = new \RdKafka\Conf();
            $conf->set('bootstrap.servers', $this->brokers);
            $conf->set('acks', 'all');
            $conf->set('enable.idempotence', 'true');
            $conf->set('message.timeout.ms', '10000');
            $conf->set('client.id', 'trustmrr-backend');
            $this->producer = new \RdKafka\Producer($conf);
        }

        return $this->producer;
    }
}

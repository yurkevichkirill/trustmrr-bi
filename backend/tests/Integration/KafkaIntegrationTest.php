<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Shared\Kafka\EventEnvelope;
use App\Shared\Kafka\KafkaConsumeCommand;
use App\Shared\Kafka\KafkaEventPublisher;
use App\Shared\Kafka\KafkaHandlerInterface;
use App\Shared\Kafka\Topics;
use App\Shared\Logging\CorrelationId;
use App\Shared\Metrics\Metrics;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Отправка и обработка сообщений Kafka (задание п. 3.4.1) на реальном брокере в контейнере:
 * доставка обработчику, повторы при временной ошибке, перенаправление в DLT.
 */
final class KafkaIntegrationTest extends TestCase
{
    private static string $brokers;

    public static function setUpBeforeClass(): void
    {
        self::$brokers = Containers::kafka();
        Containers::redis();
    }

    private function publisher(): KafkaEventPublisher
    {
        return new KafkaEventPublisher(self::$brokers, new CorrelationId(), new Metrics($_ENV['REDIS_URL']), new NullLogger());
    }

    private function consume(KafkaHandlerInterface $handler, string $group, int $messages = 1): void
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('isOpen')->willReturn(true);
        $command = new KafkaConsumeCommand([$handler], self::$brokers, $this->publisher(), $em, new CorrelationId(),
            new Metrics($_ENV['REDIS_URL']), new NullLogger(), 10);
        (new CommandTester($command))->execute(['--group' => $group, '--max-messages' => (string) $messages, '--idle-timeout' => '30']);
    }

    /** @return list<\RdKafka\Message> */
    private function readAll(string $topic): array
    {
        $conf = new \RdKafka\Conf();
        $conf->set('bootstrap.servers', self::$brokers);
        $conf->set('group.id', 'reader-'.bin2hex(random_bytes(4)));
        $conf->set('auto.offset.reset', 'earliest');
        $c = new \RdKafka\KafkaConsumer($conf);
        $c->subscribe([$topic]);
        $out = [];
        $deadline = microtime(true) + 20;
        while (microtime(true) < $deadline) {
            $m = $c->consume(1000);
            if (\RD_KAFKA_RESP_ERR_NO_ERROR === $m->err) {
                $out[] = $m;
            } elseif ([] !== $out) {
                break;
            }
        }
        $c->close();

        return $out;
    }

    public function testEventIsDeliveredToHandler(): void
    {
        $sent = $this->publisher()->publish(Topics::SYNC_REQUESTED, 'SyncRequested', ['syncRunId' => 42], '42');
        $handler = new class implements KafkaHandlerInterface {
            /** @var list<EventEnvelope> */
            public array $received = [];

            public static function topic(): string
            {
                return Topics::SYNC_REQUESTED;
            }

            public function handle(EventEnvelope $event): void
            {
                $this->received[] = $event;
            }
        };
        $this->consume($handler, 'test-ok');
        self::assertCount(1, $handler->received);
        self::assertSame($sent->eventId, $handler->received[0]->eventId);
        self::assertSame(42, $handler->received[0]->payload['syncRunId']);
    }

    public function testFailingMessageIsRetriedThenDeadLettered(): void
    {
        $this->publisher()->publish(Topics::SYNC_REQUESTED, 'SyncRequested', ['syncRunId' => 7], '7');
        $handler = new class implements KafkaHandlerInterface {
            public int $attempts = 0;

            public static function topic(): string
            {
                return Topics::SYNC_REQUESTED;
            }

            public function handle(EventEnvelope $event): void
            {
                if (7 === $event->payload['syncRunId']) {
                    ++$this->attempts;
                    throw new \RuntimeException('База данных недоступна');
                }
            }
        };
        // Группа читает топик с начала: сообщение 42 из предыдущего теста обрабатывается успешно, 7 — с ошибкой
        $this->consume($handler, 'test-fail', 2);
        self::assertSame(KafkaConsumeCommand::MAX_RETRIES + 1, $handler->attempts, 'Первая попытка и три повтора');
        $dlt = $this->readAll(Topics::dlt(Topics::SYNC_REQUESTED));
        self::assertNotEmpty($dlt);
        $last = end($dlt);
        self::assertSame('База данных недоступна', $last->headers['dlt.error']);
        self::assertSame('4', $last->headers['dlt.attempts']);
        self::assertSame(Topics::SYNC_REQUESTED, $last->headers['dlt.original.topic']);
        self::assertSame(7, EventEnvelope::fromJson($last->payload)->payload['syncRunId']);
    }
}

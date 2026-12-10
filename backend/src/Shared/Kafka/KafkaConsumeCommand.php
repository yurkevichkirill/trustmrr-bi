<?php

declare(strict_types=1);

namespace App\Shared\Kafka;

use App\Shared\Logging\CorrelationId;
use App\Shared\Metrics\Metrics;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Консьюмер Kafka backend. Смещение фиксируется вручную только после обработки сообщения.
 * Ошибка обработки: до 3 повторов с экспоненциальной задержкой (1, 2, 4 с), затем — в <топик>.DLT
 * с заголовками причины. Ошибка формата (InvalidMessageException) — в DLT сразу.
 */
#[AsCommand(name: 'app:kafka:consume', description: 'Обработка событий Kafka (топики backend)')]
final class KafkaConsumeCommand extends Command
{
    public const MAX_RETRIES = 3;

    /** @var array<string, list<KafkaHandlerInterface>> */
    private array $handlers = [];
    private bool $stop = false;

    /** @param iterable<KafkaHandlerInterface> $handlers */
    public function __construct(
        #[AutowireIterator('app.kafka_handler')] iterable $handlers,
        #[Autowire(env: 'KAFKA_BROKERS')] private readonly string $brokers,
        private readonly EventPublisherInterface $publisher,
        private readonly EntityManagerInterface $em,
        private readonly CorrelationId $correlationId,
        private readonly Metrics $metrics,
        #[Autowire(service: 'monolog.logger.kafka')] private readonly LoggerInterface $logger,
        #[Autowire(env: 'int:KAFKA_RETRY_BASE_MS')] private readonly int $retryBaseDelayMs = 1000,
    ) {
        foreach ($handlers as $h) {
            $this->handlers[$h::topic()][] = $h;
        }
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('topic', 't', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Топики (по умолчанию все, у которых есть обработчики)')
            ->addOption('group', 'g', InputOption::VALUE_REQUIRED, 'Группа консьюмеров', 'backend')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Все топики backend')
            ->addOption('max-messages', null, InputOption::VALUE_REQUIRED, 'Остановиться после N сообщений (для тестов)', '0')
            ->addOption('idle-timeout', null, InputOption::VALUE_REQUIRED, 'Остановиться после N секунд без сообщений (0 — не останавливаться)', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $topics = $input->getOption('topic') ?: array_keys($this->handlers);
        $consumer = $this->createConsumer((string) $input->getOption('group'));
        $consumer->subscribe($topics);
        $this->logger->info('Консьюмер запущен', ['topics' => $topics, 'group' => $input->getOption('group')]);
        pcntl_async_signals(true);
        pcntl_signal(\SIGTERM, fn () => $this->stop = true);
        pcntl_signal(\SIGINT, fn () => $this->stop = true);

        $max = (int) $input->getOption('max-messages');
        $idleLimit = (int) $input->getOption('idle-timeout');
        $processed = 0;
        $idleSince = time();
        while (!$this->stop) {
            $message = $consumer->consume(1000);
            if (\RD_KAFKA_RESP_ERR__TIMED_OUT === $message->err || \RD_KAFKA_RESP_ERR__PARTITION_EOF === $message->err) {
                if ($idleLimit > 0 && time() - $idleSince >= $idleLimit) {
                    break;
                }
                continue;
            }
            if (\RD_KAFKA_RESP_ERR_NO_ERROR !== $message->err) {
                $this->logger->error('Ошибка чтения Kafka', ['error' => $message->errstr()]);
                continue;
            }
            $this->process($message);
            $consumer->commit($message);
            $idleSince = time();
            if ($max > 0 && ++$processed >= $max) {
                break;
            }
        }
        $consumer->close();

        return Command::SUCCESS;
    }

    /** Обработка одного сообщения с повторами; публичный для интеграционных тестов. */
    public function process(\RdKafka\Message $message): void
    {
        $headers = $message->headers ?? [];
        $this->correlationId->set($headers['correlationId'] ?? null);
        $context = ['topic' => $message->topic_name, 'partition' => $message->partition, 'offset' => $message->offset];
        try {
            $event = EventEnvelope::fromJson((string) $message->payload);
        } catch (InvalidMessageException $e) {
            $this->deadLetter($message, $e, 0);

            return;
        }
        $context['event_id'] = $event->eventId;

        for ($attempt = 1; ; ++$attempt) {
            try {
                foreach ($this->handlers[$message->topic_name] ?? [] as $handler) {
                    $handler->handle($event);
                }
                $this->metrics->kafkaMessage($message->topic_name, 'processed');
                $this->logger->info('Сообщение обработано', $context + ['attempt' => $attempt]);

                return;
            } catch (InvalidMessageException $e) {
                $this->deadLetter($message, $e, $attempt);

                return;
            } catch (\Throwable $e) {
                $this->em->clear();
                if (!$this->em->isOpen()) {
                    throw $e; // EntityManager закрыт после ошибки БД — перезапуск процесса (restart: unless-stopped)
                }
                if ($attempt > self::MAX_RETRIES) {
                    $this->deadLetter($message, $e, $attempt);

                    return;
                }
                $delay = $this->retryBaseDelayMs * 2 ** ($attempt - 1);
                $this->metrics->kafkaMessage($message->topic_name, 'retried');
                $this->logger->warning('Ошибка обработки, повтор', $context + ['attempt' => $attempt, 'delay_ms' => $delay, 'error' => $e->getMessage()]);
                usleep($delay * 1000);
            }
        }
    }

    private function deadLetter(\RdKafka\Message $message, \Throwable $e, int $attempts): void
    {
        $dlt = Topics::dlt($message->topic_name);
        $this->publisher->publishRaw($dlt, (string) $message->payload, $message->key, ($message->headers ?? []) + [
            'dlt.error' => mb_substr($e->getMessage(), 0, 500), 'dlt.exception' => $e::class,
            'dlt.original.topic' => $message->topic_name, 'dlt.original.offset' => (string) $message->offset,
            'dlt.attempts' => (string) $attempts,
        ]);
        $this->metrics->kafkaMessage($message->topic_name, 'dead_lettered');
        $this->logger->error('Сообщение отправлено в DLT', ['topic' => $message->topic_name, 'dlt' => $dlt, 'offset' => $message->offset, 'error' => $e->getMessage()]);
    }

    private function createConsumer(string $group): \RdKafka\KafkaConsumer
    {
        $conf = new \RdKafka\Conf();
        $conf->set('bootstrap.servers', $this->brokers);
        $conf->set('group.id', $group);
        $conf->set('enable.auto.commit', 'false');
        $conf->set('auto.offset.reset', 'earliest');
        $conf->set('client.id', 'trustmrr-backend-'.$group);

        return new \RdKafka\KafkaConsumer($conf);
    }
}

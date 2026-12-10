<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Testcontainers\Container\GenericContainer;
use Testcontainers\Container\StartedGenericContainer;
use Testcontainers\Modules\PostgresContainer;
use Testcontainers\Modules\RedisContainer;
use Testcontainers\Utils\PortGenerator\FixedPortGenerator;
use Testcontainers\Wait\WaitForLog;

/**
 * Контейнеры интеграционных тестов (Testcontainers): PostgreSQL 17, Redis 8, Kafka 4.1 (KRaft).
 * Запускаются один раз на процесс PHPUnit; переменные окружения указывают приложению на них.
 */
final class Containers
{
    private static ?StartedGenericContainer $postgres = null;
    private static ?StartedGenericContainer $redis = null;
    private static ?StartedGenericContainer $kafka = null;

    public static function database(): string
    {
        if (null === self::$postgres) {
            self::$postgres = (new PostgresContainer('17-alpine'))
                ->withPostgresUser('test')->withPostgresPassword('test')->withPostgresDatabase('trustmrr')->start();
            register_shutdown_function(static fn () => self::$postgres?->stop());
        }
        $url = sprintf('postgresql://test:test@%s:%d/trustmrr?serverVersion=17&charset=utf8', self::$postgres->getHost(), self::$postgres->getMappedPort(5432));
        self::setEnv('DATABASE_URL', $url);

        return $url;
    }

    public static function redis(): string
    {
        if (null === self::$redis) {
            self::$redis = (new RedisContainer('8-alpine'))->start();
            register_shutdown_function(static fn () => self::$redis?->stop());
        }
        $url = sprintf('redis://%s:%d', self::$redis->getHost(), self::$redis->getMappedPort(6379));
        self::setEnv('REDIS_URL', $url);

        return $url;
    }

    /** Kafka объявляет клиентам адрес localhost:<порт>, поэтому внешний порт равен внутреннему. */
    public static function kafka(): string
    {
        if (null === self::$kafka) {
            $port = self::freePort();
            self::$kafka = (new GenericContainer('apache/kafka:4.1.1'))
                ->withExposedPorts($port)
                ->withPortGenerator(new FixedPortGenerator([$port]))
                ->withEnvironment([
                    'KAFKA_NODE_ID' => '1', 'KAFKA_PROCESS_ROLES' => 'broker,controller',
                    'KAFKA_LISTENERS' => "PLAINTEXT://:$port,CONTROLLER://:9093",
                    'KAFKA_ADVERTISED_LISTENERS' => "PLAINTEXT://localhost:$port",
                    'KAFKA_LISTENER_SECURITY_PROTOCOL_MAP' => 'PLAINTEXT:PLAINTEXT,CONTROLLER:PLAINTEXT',
                    'KAFKA_CONTROLLER_QUORUM_VOTERS' => '1@localhost:9093', 'KAFKA_CONTROLLER_LISTENER_NAMES' => 'CONTROLLER',
                    'KAFKA_OFFSETS_TOPIC_REPLICATION_FACTOR' => '1', 'KAFKA_TRANSACTION_STATE_LOG_REPLICATION_FACTOR' => '1',
                    'KAFKA_TRANSACTION_STATE_LOG_MIN_ISR' => '1', 'KAFKA_GROUP_INITIAL_REBALANCE_DELAY_MS' => '0',
                ])
                ->withWait(new WaitForLog('Kafka Server started'))
                ->start();
            register_shutdown_function(static fn () => self::$kafka?->stop());
            foreach (['trustmrr.sync.requested', 'trustmrr.sync.requested.DLT'] as $topic) {
                self::$kafka->exec(['/opt/kafka/bin/kafka-topics.sh', '--bootstrap-server', "localhost:$port", '--create', '--if-not-exists',
                    '--topic', $topic, '--partitions', '1', '--replication-factor', '1']);
            }
            self::$kafkaPort = $port;
        }
        $brokers = 'localhost:'.self::$kafkaPort;
        self::setEnv('KAFKA_BROKERS', $brokers);

        return $brokers;
    }

    private static int $kafkaPort = 0;

    private static function freePort(): int
    {
        $s = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) explode(':', stream_socket_get_name($s, false))[1];
        fclose($s);

        return $port;
    }

    private static function setEnv(string $name, string $value): void
    {
        $_ENV[$name] = $_SERVER[$name] = $value;
        putenv("$name=$value");
    }
}

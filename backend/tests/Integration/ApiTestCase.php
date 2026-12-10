<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Sync\Entity\SyncRun;
use App\Sync\Enum\SyncScope;
use App\Sync\Enum\SyncTrigger;
use App\Sync\Service\SyncService;
use App\Sync\Source\JsonlFileSource;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * База интеграционных тестов HTTP API: PostgreSQL и Redis в контейнерах, схема — миграциями Doctrine,
 * данные — импорт фрагмента реального снимка TrustMRR (tests/fixtures) через конвейер синхронизации.
 */
abstract class ApiTestCase extends WebTestCase
{
    private static bool $prepared = false;
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        Containers::database();
        Containers::redis();
        $_ENV['KAFKA_BROKERS'] = $_SERVER['KAFKA_BROKERS'] = 'localhost:1';
        $this->client = static::createClient();
        if (!self::$prepared) {
            $app = new Application(static::$kernel);
            $app->setAutoExit(false);
            $out = new BufferedOutput();
            $code = $app->run(new ArrayInput(['command' => 'doctrine:migrations:migrate', '-n' => true]), $out);
            self::assertSame(0, $code, $out->fetch());
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $run = new SyncRun(SyncTrigger::Manual, SyncScope::Full);
            $em->persist($run);
            $em->flush();
            static::getContainer()->get(SyncService::class)->run((int) $run->id,
                new JsonlFileSource(__DIR__.'/../fixtures/list.jsonl', __DIR__.'/../fixtures/details.jsonl'));
            self::$prepared = true;
        }
    }

    protected function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    /** @return array<string, mixed>|null */
    protected function request(string $method, string $uri, ?array $body = null, ?string $token = null): ?array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($method, $uri, [], [], $server, null === $body ? null : json_encode($body));
        $content = $this->client->getResponse()->getContent();

        return '' === $content || false === $content ? null : json_decode($content, true);
    }

    protected function httpStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function login(string $email, string $password = 'Passw0rd!', string $name = 'Тест'): string
    {
        $this->request('POST', '/api/auth/register', ['email' => $email, 'fullName' => $name, 'password' => $password]);

        return $this->request('POST', '/api/auth/login', ['email' => $email, 'password' => $password])['accessToken'];
    }

    protected function admin(): string
    {
        $email = 'admin-'.bin2hex(random_bytes(3)).'@example.com';
        $token = $this->login($email, 'Admin123!');
        $this->db()->executeStatement("UPDATE users SET role_id = (SELECT id FROM roles WHERE code = 'ROLE_ADMIN') WHERE email = ?", [$email]);

        return $this->request('POST', '/api/auth/login', ['email' => $email, 'password' => 'Admin123!'])['accessToken'];
    }
}

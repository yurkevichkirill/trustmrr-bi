<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/** UC-01, UC-02, UC-19: регистрация, вход, ротация refresh-токена, RBAC, блокировка. */
final class AuthApiTest extends ApiTestCase
{
    public function testRegistrationValidation(): void
    {
        $r = $this->request('POST', '/api/auth/register', ['email' => 'плохой', 'fullName' => 'A', 'password' => 'short']);
        self::assertSame(422, $this->httpStatus());
        self::assertEqualsCanonicalizing(['email', 'fullName', 'password', 'password'], array_column($r['violations'], 'field'));
    }

    public function testFullTokenLifecycle(): void
    {
        $reg = $this->request('POST', '/api/auth/register', ['email' => 'Flow@Example.com', 'fullName' => 'Поток', 'password' => 'Passw0rd!']);
        self::assertSame(201, $this->httpStatus());
        self::assertSame('flow@example.com', $reg['email']);
        self::assertSame('ROLE_ANALYST', $reg['role']);
        $this->request('POST', '/api/auth/register', ['email' => 'flow@example.com', 'fullName' => 'Поток', 'password' => 'Passw0rd!']);
        self::assertSame(409, $this->httpStatus());

        $this->request('POST', '/api/auth/login', ['email' => 'flow@example.com', 'password' => 'wrong123']);
        self::assertSame(401, $this->httpStatus());

        $login = $this->request('POST', '/api/auth/login', ['email' => 'flow@example.com', 'password' => 'Passw0rd!']);
        self::assertSame(200, $this->httpStatus());
        self::assertSame(900, $login['expiresIn']);
        $cookie = $this->client->getCookieJar()->get('refresh_token', '/api/auth');
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        $first = $cookie->getValue();
        // В БД — только хеш токена
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT count(*) FROM refresh_tokens WHERE token_hash = ?', [hash('sha256', $first)]));

        self::assertSame('flow@example.com', $this->request('GET', '/api/auth/me', null, $login['accessToken'])['email']);

        // Ротация: новый токен, старый помечен использованным
        $this->request('POST', '/api/auth/refresh');
        self::assertSame(200, $this->httpStatus());
        $second = $this->client->getCookieJar()->get('refresh_token', '/api/auth')->getValue();
        self::assertNotSame($first, $second);

        // Повтор старого токена в течение 30 с (параллельная вкладка): 401, но сессии не отзываются
        $jar = $this->client->getCookieJar();
        $jar->clear();
        $jar->set(new \Symfony\Component\BrowserKit\Cookie('refresh_token', $first, null, '/api/auth'));
        $this->request('POST', '/api/auth/refresh');
        self::assertSame(401, $this->httpStatus());
        $jar->clear();
        $jar->set(new \Symfony\Component\BrowserKit\Cookie('refresh_token', $second, null, '/api/auth'));
        $this->request('POST', '/api/auth/refresh');
        self::assertSame(200, $this->httpStatus(), 'В окне допуска действующий токен не отозван');
        $third = $jar->get('refresh_token', '/api/auth')->getValue();

        // Повтор использованного токена позже окна — признак кражи: отзываются все токены пользователя
        $this->db()->executeStatement("UPDATE refresh_tokens SET used_at = used_at - interval '31 seconds' WHERE used_at IS NOT NULL");
        $jar->clear();
        $jar->set(new \Symfony\Component\BrowserKit\Cookie('refresh_token', $first, null, '/api/auth'));
        $this->request('POST', '/api/auth/refresh');
        self::assertSame(401, $this->httpStatus());
        $jar->clear();
        $jar->set(new \Symfony\Component\BrowserKit\Cookie('refresh_token', $third, null, '/api/auth'));
        $this->request('POST', '/api/auth/refresh');
        self::assertSame(401, $this->httpStatus(), 'После обнаружения кражи отозван и действующий токен');
    }

    public function testRbacAndBlocking(): void
    {
        $this->request('GET', '/api/analytics/market');
        self::assertSame(401, $this->httpStatus());
        $analyst = $this->login('rbac@example.com');
        $this->request('GET', '/api/admin/users', null, $analyst);
        self::assertSame(403, $this->httpStatus());

        $admin = $this->admin();
        $users = $this->request('GET', '/api/admin/users?q=rbac', null, $admin);
        self::assertSame(1, $users['total']);
        $id = $users['items'][0]['id'];
        $this->request('PATCH', "/api/admin/users/$id", ['status' => 'BLOCKED'], $admin);
        self::assertSame(200, $this->httpStatus());
        // Блокировка действует сразу, даже с непросроченным JWT
        $this->request('GET', '/api/auth/me', null, $analyst);
        self::assertSame(401, $this->httpStatus());
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT count(*) FROM refresh_tokens t JOIN users u ON u.id = t.user_id
            WHERE u.id = ? AND t.revoked_at IS NULL', [$id]));
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Notification\Service\AnomalyDetectedHandler;
use App\Shared\Kafka\EventEnvelope;
use App\Shared\Kafka\Topics;
use App\Tests\Support\InMemoryEventPublisher;

/** Импорт снимка, каталог, карточка, избранное, аномалии, уведомления, запуск синхронизации. */
final class CatalogApiTest extends ApiTestCase
{
    public function testImportedSnapshot(): void
    {
        $db = $this->db();
        self::assertSame(58, (int) $db->fetchOne('SELECT count(*) FROM startups'), '60 записей, из них 2 дубликата slug');
        self::assertSame(40, (int) $db->fetchOne('SELECT count(*) FROM startups WHERE details_fetched_at IS NOT NULL'));
        self::assertGreaterThan(0, (int) $db->fetchOne('SELECT count(*) FROM startup_technologies'));
        self::assertGreaterThan(0, (int) $db->fetchOne("SELECT count(*) FROM data_quality_flags f JOIN integrity_rules r ON r.id = f.rule_id WHERE r.code = 'R18'"));
        self::assertSame('COMPLETED', $db->fetchOne('SELECT status FROM sync_runs ORDER BY id LIMIT 1'));
    }

    public function testCatalogFiltersSortingAndPaging(): void
    {
        $guest = $this->request('GET', '/api/startups?onSale=true&size=5&sort=multiple&order=asc');
        self::assertSame(200, $this->httpStatus());
        self::assertSame(40, $guest['total']);
        self::assertSame(8, $guest['pages']);
        self::assertCount(5, $guest['items']);
        self::assertArrayNotHasKey('fairPrice', $guest['items'][0], 'Гость не видит аналитических полей');
        $multiples = array_column($guest['items'], 'multiple');
        $sorted = $multiples;
        sort($sorted);
        self::assertSame($sorted, $multiples);

        $all = $this->request('GET', '/api/startups?size=100');
        self::assertSame(52, $all['total'], 'Stealth-стартапы (6) не выводятся в каталог');
        $rich = $this->request('GET', '/api/startups?minRevenue=10000&size=100');
        foreach ($rich['items'] as $s) {
            self::assertGreaterThanOrEqual(10000, $s['revenueLast30d']);
        }
        $this->request('GET', '/api/startups?sort=bad&size=1000');
        self::assertSame(422, $this->httpStatus());
    }

    public function testCardFairPriceAndWatchlist(): void
    {
        $token = $this->login('card@example.com');
        $slug = $this->db()->fetchOne('SELECT slug FROM startups WHERE details_fetched_at IS NOT NULL ORDER BY id LIMIT 1');
        $card = $this->request('GET', "/api/startups/$slug", null, $token);
        self::assertSame(200, $this->httpStatus());
        self::assertNotEmpty($card['technologies']);
        self::assertIsArray($card['qualityFlags']);
        $fp = $this->request('GET', "/api/startups/$slug/fair-price", null, $token);
        self::assertFalse($fp['available'], 'Модель ещё не рассчитана аналитическим сервисом');

        $stealth = $this->db()->fetchOne('SELECT slug FROM startups WHERE stealth_mode LIMIT 1');
        $this->request('GET', "/api/startups/$stealth", null, $token);
        self::assertSame(404, $this->httpStatus());

        $this->request('PUT', "/api/watchlist/$slug", ['note' => 'посмотреть'], $token);
        self::assertSame(200, $this->httpStatus());
        $this->request('PUT', "/api/watchlist/$slug", ['note' => 'изменено'], $token);
        $list = $this->request('GET', '/api/watchlist', null, $token);
        self::assertCount(1, $list);
        self::assertSame('изменено', $list[0]['note']);
        $this->request('DELETE', "/api/watchlist/$slug", null, $token);
        self::assertSame(204, $this->httpStatus());
        self::assertSame([], $this->request('GET', '/api/watchlist', null, $token));
    }

    public function testAnomalyReviewAndNotifications(): void
    {
        $db = $this->db();
        $token = $this->login('anomaly@example.com');
        $this->request('POST', '/api/subscriptions', ['anomalyType' => 'OVERPRICED'], $token);
        self::assertSame(201, $this->httpStatus());

        // Аномалия, как её записал бы аналитический сервис
        $run = (int) $db->fetchOne('SELECT id FROM sync_runs ORDER BY id LIMIT 1');
        $startup = (int) $db->fetchOne('SELECT id FROM startups WHERE details_fetched_at IS NOT NULL ORDER BY id LIMIT 1');
        $db->executeStatement("INSERT INTO model_runs (model_id, sync_run_id, status, started_at) SELECT id, ?, 'FAILED', now() FROM analytic_models WHERE code = 'FAIR_PRICE'", [$run]);
        $modelRun = (int) $db->lastInsertId();
        $db->executeStatement("INSERT INTO anomalies (startup_id, anomaly_type_id, sync_run_id, model_run_id, score, status, first_detected_at, last_detected_at)
            SELECT ?, id, ?, ?, 3.1, 'NEW', now(), now() FROM anomaly_types WHERE code = 'OVERPRICED'", [$startup, $run, $modelRun]);
        $anomaly = (int) $db->lastInsertId();

        // Событие Kafka analytics.anomaly.detected, доставленное дважды, создаёт одно уведомление
        $handler = static::getContainer()->get(AnomalyDetectedHandler::class);
        $event = EventEnvelope::create('AnomalyDetected', ['anomalyId' => $anomaly, 'anomalyType' => 'OVERPRICED', 'slug' => 'x',
            'askingPrice' => 300000, 'fairPrice' => 100000], 'test');
        $handler->handle($event);
        $handler->handle($event);
        $n = $this->request('GET', '/api/notifications', null, $token);
        self::assertSame(1, $n['total']);
        self::assertSame(1, $n['unread']);
        self::assertStringContainsString('в 3,0 раза выше', $n['items'][0]['title']);

        $list = $this->request('GET', '/api/anomalies?type=OVERPRICED&status=NEW', null, $token);
        self::assertSame(1, $list['total']);
        $this->request('PATCH', "/api/anomalies/$anomaly", ['decision' => 'MAYBE'], $token);
        self::assertSame(422, $this->httpStatus());
        $r = $this->request('PATCH', "/api/anomalies/$anomaly", ['decision' => 'CONFIRM', 'comment' => 'цена завышена'], $token);
        self::assertSame('CONFIRMED', $r['status']);
        $this->request('PATCH', "/api/anomalies/$anomaly", ['decision' => 'REJECT'], $token);
        self::assertSame(409, $this->httpStatus());
    }

    public function testAdminStartsSyncAndPublishesEvent(): void
    {
        $admin = $this->admin();
        $r = $this->request('POST', '/api/admin/sync-runs', ['scope' => 'ON_SALE'], $admin);
        self::assertSame(202, $this->httpStatus());
        $publisher = static::getContainer()->get(InMemoryEventPublisher::class);
        $event = end($publisher->published);
        self::assertSame(Topics::SYNC_REQUESTED, $event['topic']);
        self::assertSame($r['id'], $event['event']->payload['syncRunId']);
        // Пока синхронизация не завершена, вторая не запускается
        $this->request('POST', '/api/admin/sync-runs', ['scope' => 'ON_SALE'], $admin);
        self::assertSame(409, $this->httpStatus());
        $this->db()->executeStatement("UPDATE sync_runs SET status = 'FAILED' WHERE id = ?", [$r['id']]);
    }

    public function testMarketDashboardAndCompare(): void
    {
        $token = $this->login('market@example.com');
        $m = $this->request('GET', '/api/analytics/market', null, $token);
        self::assertSame(58, $m['totals']['startups'], 'В агрегатах stealth учитываются');
        self::assertSame(40, $m['totals']['onSale']);
        $c = $this->request('GET', '/api/analytics/compare?groupBy=mobile&metric=revenue', null, $token);
        self::assertSame(200, $this->httpStatus());
        self::assertSame('revenue', $c['metric']);
        $this->request('GET', '/api/analytics/compare?groupBy=bad', null, $token);
        self::assertSame(400, $this->httpStatus());
    }
}

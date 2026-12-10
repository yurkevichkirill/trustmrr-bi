<?php

declare(strict_types=1);

namespace App\Analytics\Query;

use App\Catalog\Query\CurrentSnapshot;
use App\Shared\Http\Rows;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Агрегаты рынка (UC-06) и тенденции по сегментам (UC-07) по текущему снимку. Агрегация выполняется в
 * PostgreSQL; результат кэшируется в Redis — ключ содержит номер синхронизации, поэтому после новой
 * синхронизации кэш не используется, а по событию пересчёта моделей пул очищается полностью.
 * Stealth-стартапы учитываются только в агрегатах.
 */
final readonly class MarketQuery
{
    public const CACHE_TTL = 3600;

    public function __construct(private Connection $db, private CurrentSnapshot $current, private CacheInterface $cache)
    {
    }

    public function market(): array
    {
        $run = $this->current->syncRunId() ?? 0;

        return $this->cache->get("market.$run", function (ItemInterface $item) use ($run) {
            $item->expiresAfter(self::CACHE_TTL);
            $t = $this->db->fetchAssociative(<<<'SQL'
                SELECT count(*) AS startups,
                       count(*) FILTER (WHERE sn.on_sale) AS on_sale,
                       count(*) FILTER (WHERE sn.revenue_last_30d > 0) AS with_revenue,
                       100.0 * count(*) FILTER (WHERE coalesce(sn.revenue_last_30d, 0) = 0) / nullif(count(*), 0) AS zero_revenue_pct,
                       sum(sn.revenue_last_30d) AS total_revenue_30d,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY sn.revenue_last_30d) FILTER (WHERE sn.revenue_last_30d > 0) AS median_revenue,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY m.multiple) FILTER (WHERE sn.on_sale AND sn.revenue_last_30d >= 100) AS median_multiple,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY sn.asking_price) FILTER (WHERE sn.on_sale AND sn.asking_price > 0) AS median_price
                FROM startup_snapshots sn JOIN v_startup_metrics m ON m.snapshot_id = sn.id WHERE sn.sync_run_id = :run
                SQL, ['run' => $run]);
            // Концентрация выручки: доля 1 % крупнейших стартапов (среди всех, как при аудите) в суммарной выручке
            $top = $this->db->fetchOne(<<<'SQL'
                WITH r AS (SELECT coalesce(revenue_last_30d, 0) AS v, ntile(100) OVER (ORDER BY coalesce(revenue_last_30d, 0) DESC) AS pct
                           FROM startup_snapshots WHERE sync_run_id = :run)
                SELECT 100.0 * sum(v) FILTER (WHERE pct = 1) / nullif(sum(v), 0) FROM r
                SQL, ['run' => $run]);
            $categories = $this->db->fetchAllAssociative(<<<'SQL'
                SELECT c.code, c.name, count(*) AS startups, count(*) FILTER (WHERE sn.on_sale) AS on_sale,
                       100.0 * count(*) FILTER (WHERE sn.revenue_last_30d > 0) / count(*) AS with_revenue_pct,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY sn.revenue_last_30d) FILTER (WHERE sn.revenue_last_30d > 0) AS median_revenue,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY m.multiple) FILTER (WHERE sn.on_sale AND sn.revenue_last_30d >= 100) AS median_multiple,
                       sum(sn.revenue_last_30d) AS total_revenue_30d
                FROM startup_snapshots sn JOIN startups s ON s.id = sn.startup_id JOIN v_startup_metrics m ON m.snapshot_id = sn.id
                LEFT JOIN categories c ON c.id = s.category_id
                WHERE sn.sync_run_id = :run AND c.id IS NOT NULL GROUP BY c.code, c.name ORDER BY startups DESC
                SQL, ['run' => $run]);
            $hist = $this->db->fetchAllAssociative(<<<'SQL'
                SELECT b.label, count(m.multiple) AS listings FROM (VALUES (1,'до 1',0,1),(2,'1–2',1,2),(3,'2–3',2,3),(4,'3–5',3,5),(5,'5–10',5,10),(6,'более 10',10,1e9))
                    AS b(ord, label, lo, hi)
                LEFT JOIN (startup_snapshots sn JOIN v_startup_metrics m ON m.snapshot_id = sn.id)
                    ON sn.sync_run_id = :run AND sn.on_sale AND sn.revenue_last_30d >= 100 AND m.multiple >= b.lo AND m.multiple < b.hi
                GROUP BY b.ord, b.label ORDER BY b.ord
                SQL, ['run' => $run]);

            return ['syncRunId' => $run, 'totals' => Rows::view($t) + ['top1PctRevenueShare' => null === $top ? null : round((float) $top, 2)],
                'categories' => array_map(Rows::view(...), $categories), 'multipleHistogram' => array_map(Rows::view(...), $hist)];
        });
    }

    public function trends(): array
    {
        $run = $this->current->syncRunId() ?? 0;

        return $this->cache->get("trends.$run", function (ItemInterface $item) use ($run) {
            $item->expiresAfter(self::CACHE_TTL);
            // Баланс роста: доли растущих и падающих среди ненулевых значений роста (R01 — рост ненадёжен — исключён)
            $growth = $this->db->fetchAllAssociative(<<<'SQL'
                SELECT c.code, c.name, count(*) AS n,
                       100.0 * count(*) FILTER (WHERE sn.growth_30d > 0) / count(*) AS growing_pct,
                       100.0 * count(*) FILTER (WHERE sn.growth_30d < 0) / count(*) AS declining_pct,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY sn.growth_30d) AS median_growth
                FROM startup_snapshots sn JOIN startups s ON s.id = sn.startup_id JOIN categories c ON c.id = s.category_id
                WHERE sn.sync_run_id = :run AND sn.growth_30d IS NOT NULL AND sn.growth_30d <> 0 AND sn.revenue_last_30d > 0
                  AND NOT EXISTS (SELECT 1 FROM data_quality_flags f JOIN integrity_rules r ON r.id = f.rule_id WHERE f.snapshot_id = sn.id AND r.code = 'R01')
                GROUP BY c.code, c.name HAVING count(*) >= 10
                ORDER BY (count(*) FILTER (WHERE sn.growth_30d > 0) - count(*) FILTER (WHERE sn.growth_30d < 0))::float / count(*)
                SQL, ['run' => $run]);
            $age = $this->db->fetchAllAssociative(<<<'SQL'
                SELECT b.label, count(m.age_years) AS n,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY sn.revenue_last_30d) FILTER (WHERE sn.revenue_last_30d > 0) AS median_revenue,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY m.multiple) FILTER (WHERE sn.on_sale AND sn.revenue_last_30d >= 100) AS median_multiple,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY sn.asking_price) FILTER (WHERE sn.on_sale AND sn.asking_price > 0) AS median_price
                FROM (VALUES (1,'до 0,5 года',0,0.5),(2,'0,5–1 год',0.5,1),(3,'1–2 года',1,2),(4,'2–3 года',2,3),(5,'более 3 лет',3,1000)) AS b(ord,label,lo,hi)
                LEFT JOIN (startup_snapshots sn JOIN v_startup_metrics m ON m.snapshot_id = sn.id)
                    ON sn.sync_run_id = :run AND m.age_years >= b.lo AND m.age_years < b.hi
                   AND NOT EXISTS (SELECT 1 FROM data_quality_flags f JOIN integrity_rules r ON r.id = f.rule_id
                                   WHERE f.snapshot_id = sn.id AND r.code IN ('R09','R10'))
                GROUP BY b.ord, b.label ORDER BY b.ord
                SQL, ['run' => $run]);
            $drops = $this->db->fetchAssociative(<<<'SQL'
                SELECT count(*) FILTER (WHERE sn.on_sale) AS listings,
                       count(*) FILTER (WHERE m.price_drop_pct IS NOT NULL AND sn.on_sale) AS with_drop,
                       100.0 * count(*) FILTER (WHERE m.price_drop_pct IS NOT NULL AND sn.on_sale) / nullif(count(*) FILTER (WHERE sn.on_sale), 0) AS with_drop_pct,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY m.price_drop_pct) AS median_drop_pct
                FROM startup_snapshots sn JOIN v_startup_metrics m ON m.snapshot_id = sn.id WHERE sn.sync_run_id = :run
                SQL, ['run' => $run]);
            // Эластичность цены по выручке из активной модели (коэффициент при ln ARR)
            $elasticity = $this->db->fetchOne("SELECT c.value FROM model_coefficients c JOIN model_factors f ON f.id = c.factor_id
                WHERE f.code = 'ln_arr' AND c.model_run_id = ?", [$this->current->activeModelRun('FAIR_PRICE') ?? 0]);

            return ['syncRunId' => $run, 'growthByCategory' => array_map(Rows::view(...), $growth),
                'byAge' => array_map(Rows::view(...), $age), 'priceDrops' => Rows::view($drops ?: []),
                'priceRevenueElasticity' => false === $elasticity ? null : round((float) $elasticity, 4)];
        });
    }

    /** UC-08: интерес покупателей (офферы, просмотры) по группам листингов. */
    public function buyerInterest(): array
    {
        $run = $this->current->syncRunId() ?? 0;
        $groups = $this->db->fetchAllAssociative(<<<'SQL'
            WITH l AS (SELECT sn.offer_count, sn.pageview_count, m.multiple, m.price_drop_pct, sn.listing_tier,
                              ntile(4) OVER (ORDER BY m.multiple) AS q
                       FROM startup_snapshots sn JOIN v_startup_metrics m ON m.snapshot_id = sn.id
                       WHERE sn.sync_run_id = :run AND sn.on_sale AND sn.revenue_last_30d >= 100 AND m.multiple IS NOT NULL)
            SELECT 'multiple' AS dimension, 'Квартиль мультипликатора ' || q AS grp, count(*) AS n,
                   avg(offer_count) AS mean_offers, avg(pageview_count) AS mean_pageviews, min(multiple) AS from_value, max(multiple) AS to_value
            FROM l GROUP BY q
            UNION ALL
            SELECT 'priceDrop', CASE WHEN price_drop_pct IS NULL THEN 'Цена не снижалась' ELSE 'Цена снижена' END, count(*),
                   avg(offer_count), avg(pageview_count), NULL, NULL FROM l GROUP BY price_drop_pct IS NULL
            UNION ALL
            SELECT 'tier', coalesce(listing_tier, 'нет'), count(*), avg(offer_count), avg(pageview_count), NULL, NULL FROM l GROUP BY listing_tier
            ORDER BY 1, 2
            SQL, ['run' => $run]);

        return ['syncRunId' => $run, 'groups' => array_map(Rows::view(...), $groups)];
    }

}

<?php

declare(strict_types=1);

namespace App\Catalog\Query;

use App\Shared\Http\Page;
use App\Shared\Http\Rows;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Чтение каталога и карточек (SQL через DBAL QueryBuilder: фильтры, сортировка и пагинация выполняются
 * в PostgreSQL по индексам, а не в PHP). Stealth-стартапы в каталог и карточки не выводятся.
 */
final readonly class StartupQuery
{
    private const SORT_COLUMNS = [
        'revenue' => 'sn.revenue_last_30d', 'price' => 'sn.asking_price', 'multiple' => 'm.multiple',
        'growth' => 'sn.growth_30d', 'name' => 'lower(s.name)', 'age' => 'm.age_years', 'fairRatio' => 'fair_ratio',
    ];

    public function __construct(private Connection $db, private CurrentSnapshot $current)
    {
    }

    public function list(StartupFilter $f, bool $analyst): Page
    {
        $run = $this->current->syncRunId();
        if (null === $run) {
            return new Page([], $f->page, $f->size, 0);
        }
        $qb = $this->base($run)->andWhere('NOT s.stealth_mode');
        $this->applyFilters($qb, $f);
        $total = (int) (clone $qb)->select('count(*)')->resetOrderBy()->executeQuery()->fetchOne();

        $sort = self::SORT_COLUMNS[$f->sort] ?? 'sn.revenue_last_30d';
        if ('fairRatio' === $f->sort && !$analyst) {
            $sort = 'sn.revenue_last_30d';
        }
        $qb->select($this->columns($analyst))
            ->orderBy($sort, ('asc' === $f->order ? 'ASC' : 'DESC').' NULLS LAST')->addOrderBy('s.id', 'ASC')
            ->setFirstResult(($f->page - 1) * $f->size)->setMaxResults($f->size);

        return new Page(array_map(fn ($r) => $this->row($r, $analyst), $qb->executeQuery()->fetchAllAssociative()), $f->page, $f->size, $total);
    }

    /** @return array<string, mixed>|null */
    public function card(string $slug): ?array
    {
        $run = $this->current->syncRunId();
        if (null === $run) {
            return null;
        }
        $r = $this->base($run)->select($this->columns(true).', s.description, s.country_code, s.founded_date, s.payment_provider, s.url,
                s.x_handle, s.team_size, s.funding_status, s.pricing_model, s.business_type, s.is_merchant_of_record,
                s.first_listed_for_sale_at, s.details_fetched_at, sn.id AS snapshot_id, sn.mrr, sn.revenue_total, sn.active_subscriptions,
                sn.previous_asking_price, sn.profit_margin_30d, sn.growth_mrr_30d, sn.visitors_30d, sn.google_impressions_30d,
                sn.domain_rating, sn.x_follower_count, sn.listing_tier, sn.offer_count, sn.pageview_count, sn.fetched_at,
                m.mrr_share, m.revenue_per_visitor, m.price_drop_pct')
            ->andWhere('s.slug = :slug')->andWhere('NOT s.stealth_mode')->setParameter('slug', $slug)
            ->executeQuery()->fetchAssociative();
        if (false === $r) {
            return null;
        }
        $card = $this->row($r, true) + [
            'description' => $r['description'], 'countryCode' => $r['country_code'], 'foundedDate' => $r['founded_date'],
            'paymentProvider' => $r['payment_provider'], 'trustmrrUrl' => $r['url'], 'xHandle' => $r['x_handle'],
            'teamSize' => $r['team_size'], 'fundingStatus' => $r['funding_status'], 'pricingModel' => $r['pricing_model'],
            'businessType' => $r['business_type'], 'isMerchantOfRecord' => $r['is_merchant_of_record'],
            'firstListedForSaleAt' => $r['first_listed_for_sale_at'], 'detailsFetchedAt' => $r['details_fetched_at'],
            'mrr' => self::num($r['mrr']), 'revenueTotal' => self::num($r['revenue_total']),
            'activeSubscriptions' => $r['active_subscriptions'], 'previousAskingPrice' => self::num($r['previous_asking_price']),
            'profitMargin30d' => self::num($r['profit_margin_30d']), 'growthMrr30d' => self::num($r['growth_mrr_30d']),
            'visitors30d' => $r['visitors_30d'], 'googleImpressions30d' => $r['google_impressions_30d'],
            'domainRating' => $r['domain_rating'], 'xFollowerCount' => $r['x_follower_count'], 'listingTier' => $r['listing_tier'],
            'offerCount' => $r['offer_count'], 'pageviewCount' => $r['pageview_count'], 'fetchedAt' => $r['fetched_at'],
            'mrrShare' => self::num($r['mrr_share']), 'revenuePerVisitor' => self::num($r['revenue_per_visitor']),
            'priceDropPct' => self::num($r['price_drop_pct']),
        ];
        $card['technologies'] = $this->db->fetchFirstColumn('SELECT t.name FROM startup_technologies st JOIN technologies t ON t.id = st.technology_id
            WHERE st.startup_id = ? ORDER BY t.name', [$r['id']]);
        $card['qualityFlags'] = $this->db->fetchAllAssociative('SELECT r.code, r.description, r.action FROM data_quality_flags f
            JOIN integrity_rules r ON r.id = f.rule_id WHERE f.snapshot_id = ? ORDER BY r.code', [$r['snapshot_id']]);
        $seg = $this->current->activeModelRun('SEGMENTS');
        $card['segment'] = null === $seg ? null : ($this->db->fetchAssociative('SELECT g.number, g.label FROM segment_members sm
            JOIN segments g ON g.id = sm.segment_id WHERE g.model_run_id = ? AND sm.startup_id = ?', [$seg, $r['id']]) ?: null);
        $card['openAnomalies'] = Rows::viewAll($this->db->fetchAllAssociative("SELECT a.id, t.code AS type, a.status, a.score FROM anomalies a
            JOIN anomaly_types t ON t.id = a.anomaly_type_id WHERE a.startup_id = ? AND a.status IN ('NEW','CONFIRMED')", [$r['id']]));
        foreach (['firstListedForSaleAt', 'detailsFetchedAt', 'fetchedAt'] as $k) {
            $card[$k] = null === $card[$k] ? null : (new \DateTimeImmutable($card[$k]))->format(\DATE_ATOM);
        }

        return $card;
    }

    /** UC-05: справедливая цена по активной версии модели или причина, по которой её нет. */
    public function fairPrice(string $slug): ?array
    {
        $run = $this->current->syncRunId();
        $model = $this->current->activeModelRun('FAIR_PRICE');
        $s = $this->db->fetchAssociative('SELECT s.id, sn.on_sale, sn.asking_price, sn.revenue_last_30d FROM startups s
            LEFT JOIN startup_snapshots sn ON sn.startup_id = s.id AND sn.sync_run_id = ? WHERE s.slug = ? AND NOT s.stealth_mode', [$run, $slug]);
        if (false === $s) {
            return null;
        }
        if (null === $model) {
            return ['available' => false, 'reason' => 'Нет активной версии модели справедливой цены'];
        }
        $e = $this->db->fetchAssociative('SELECT e.predicted_value, e.ci_low, e.ci_high, e.residual, r.n_obs, r.r2, r.residual_std, r.finished_at
            FROM model_estimates e JOIN model_runs r ON r.id = e.model_run_id WHERE e.model_run_id = ? AND e.startup_id = ?', [$model, $s['id']]);
        if (false === $e) {
            $minRevenue = (float) $this->db->fetchOne("SELECT min_revenue_usd FROM analytic_models WHERE code = 'FAIR_PRICE'");
            $reason = match (true) {
                !$s['on_sale'] => 'Стартап не выставлен на продажу',
                null === $s['asking_price'] || (float) $s['asking_price'] <= 0 => 'Не указана цена продажи',
                (float) $s['revenue_last_30d'] < $minRevenue => sprintf('Выручка за 30 дней ниже порога модели (%s долл.)', $minRevenue),
                default => 'Нет обязательных факторов модели (рост, возраст) или данные исключены правилами целостности',
            };

            return ['available' => false, 'reason' => $reason];
        }
        $price = (float) $s['asking_price'];
        $fair = (float) $e['predicted_value'];

        return ['available' => true, 'askingPrice' => $price, 'fairPrice' => $fair, 'ciLow' => (float) $e['ci_low'],
            'ciHigh' => (float) $e['ci_high'], 'ratio' => $price / $fair, 'residual' => (float) $e['residual'],
            'score' => (float) $e['residual'] / (float) $e['residual_std'],
            'model' => ['modelRunId' => $model, 'nObs' => (int) $e['n_obs'], 'r2' => (float) $e['r2'], 'calculatedAt' => null === $e['finished_at'] ? null : (new \DateTimeImmutable($e['finished_at']))->format(\DATE_ATOM)]];
    }

    private function base(int $run): QueryBuilder
    {
        $fair = $this->current->activeModelRun('FAIR_PRICE') ?? 0;

        return $this->db->createQueryBuilder()
            ->from('startups', 's')
            ->innerJoin('s', 'startup_snapshots', 'sn', 'sn.startup_id = s.id AND sn.sync_run_id = :run')
            ->innerJoin('sn', 'v_startup_metrics', 'm', 'm.snapshot_id = sn.id')
            ->leftJoin('s', 'categories', 'c', 'c.id = s.category_id')
            ->leftJoin('s', 'model_estimates', 'e', 'e.startup_id = s.id AND e.model_run_id = :fair')
            ->setParameter('run', $run)->setParameter('fair', $fair);
    }

    private function columns(bool $analyst): string
    {
        $cols = 's.id, s.slug, s.name, c.code AS category_code, c.name AS category_name, s.target_audience, s.is_mobile_app,
            sn.revenue_last_30d, sn.asking_price, sn.on_sale, sn.growth_30d, m.arr, m.multiple, m.age_years';

        return $analyst ? $cols.', e.predicted_value AS fair_price, sn.asking_price / nullif(e.predicted_value, 0) AS fair_ratio' : $cols;
    }

    private function applyFilters(QueryBuilder $qb, StartupFilter $f): void
    {
        $num = [
            'minRevenue' => ['sn.revenue_last_30d', '>='], 'maxRevenue' => ['sn.revenue_last_30d', '<='],
            'minPrice' => ['sn.asking_price', '>='], 'maxPrice' => ['sn.asking_price', '<='],
            'minMultiple' => ['m.multiple', '>='], 'maxMultiple' => ['m.multiple', '<='],
            'minGrowth' => ['sn.growth_30d', '>='], 'maxGrowth' => ['sn.growth_30d', '<='],
        ];
        foreach ($num as $prop => [$col, $op]) {
            if (null !== $f->{$prop}) {
                $qb->andWhere("$col $op :$prop")->setParameter($prop, $f->{$prop});
            }
        }
        if (null !== $f->q && '' !== trim($f->q)) {
            $qb->andWhere('lower(s.name) LIKE :q')->setParameter('q', '%'.mb_strtolower(addcslashes(trim($f->q), '%_')).'%');
        }
        if (null !== $f->category) {
            $qb->andWhere('c.code IN (:cats)')->setParameter('cats', explode(',', $f->category), ArrayParameterType::STRING);
        }
        if (null !== $f->onSale) {
            $qb->andWhere('sn.on_sale = :onSale')->setParameter('onSale', $f->onSale, 'boolean');
        }
        if (null !== $f->audience) {
            $qb->andWhere('s.target_audience = :aud')->setParameter('aud', $f->audience);
        }
        if (null !== $f->mobile) {
            $qb->andWhere('s.is_mobile_app = :mob')->setParameter('mob', $f->mobile, 'boolean');
        }
    }

    /** @param array<string, mixed> $r */
    private function row(array $r, bool $analyst): array
    {
        $row = ['id' => (int) $r['id'], 'slug' => $r['slug'], 'name' => $r['name'],
            'category' => null === $r['category_code'] ? null : ['code' => $r['category_code'], 'name' => $r['category_name']],
            'targetAudience' => $r['target_audience'], 'isMobileApp' => (bool) $r['is_mobile_app'],
            'revenueLast30d' => self::num($r['revenue_last_30d']), 'arr' => self::num($r['arr']),
            'askingPrice' => self::num($r['asking_price']), 'onSale' => (bool) $r['on_sale'],
            'multiple' => self::num($r['multiple']), 'growth30d' => self::num($r['growth_30d']), 'ageYears' => self::num($r['age_years'])];
        if ($analyst) {
            $row += ['fairPrice' => self::num($r['fair_price'] ?? null), 'fairRatio' => self::num($r['fair_ratio'] ?? null)];
        }

        return $row;
    }

    private static function num(mixed $v): ?float
    {
        return null === $v ? null : round((float) $v, 4);
    }
}

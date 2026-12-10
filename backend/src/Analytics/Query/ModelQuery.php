<?php

declare(strict_types=1);

namespace App\Analytics\Query;

use App\Catalog\Query\CurrentSnapshot;
use App\Shared\Http\Page;
use App\Shared\Http\Rows;
use Doctrine\DBAL\Connection;

/** Качество версий моделей (UC-16) и сегменты (UC-12). */
final readonly class ModelQuery
{

    public function __construct(private Connection $db, private CurrentSnapshot $current)
    {
    }

    public function models(): array
    {
        $models = $this->db->fetchAllAssociative('SELECT m.code, m.name, m.method, m.min_revenue_usd, m.anomaly_k_sigma, m.min_r2,
            m.growth_clip_low_pct, m.growth_clip_high_pct, m.cluster_count, m.updated_at FROM analytic_models m ORDER BY m.id');
        return array_map(fn ($m) => Rows::view($m) + ['active' => $this->run($this->current->activeModelRun($m['code']))], $models);
    }

    public function runs(string $code, int $page, int $size): Page
    {
        $total = (int) $this->db->fetchOne('SELECT count(*) FROM model_runs r JOIN analytic_models m ON m.id = r.model_id WHERE m.code = ?', [$code]);
        $ids = $this->db->fetchFirstColumn('SELECT r.id FROM model_runs r JOIN analytic_models m ON m.id = r.model_id WHERE m.code = ?
            ORDER BY r.id DESC LIMIT ? OFFSET ?', [$code, $size, ($page - 1) * $size]);

        return new Page(array_map(fn ($id) => $this->run((int) $id, false), $ids), $page, $size, $total);
    }

    public function run(?int $id, bool $withCoefficients = true): ?array
    {
        if (null === $id) {
            return null;
        }
        $r = $this->db->fetchAssociative('SELECT id, sync_run_id, status, n_obs, r2, f_stat, f_crit, approx_error_pct, gq_f, gq_f_crit,
            bp_p_value, residual_std, silhouette, error_message, started_at, finished_at, activated_at FROM model_runs WHERE id = ?', [$id]);
        if (false === $r) {
            return null;
        }
        $r = Rows::view($r);
        $r['homoscedastic'] = null !== $r['gqF'] ? $r['gqF'] < $r['gqFCrit'] : null;
        $r['significant'] = null !== $r['fStat'] ? $r['fStat'] > $r['fCrit'] : null;
        if ($withCoefficients) {
            $r['coefficients'] = array_map(Rows::view(...),
                $this->db->fetchAllAssociative('SELECT f.code, f.name, f.unit, c.value, c.std_error, c.std_error_hc3, c.t_stat, c.vif
                    FROM model_coefficients c JOIN model_factors f ON f.id = c.factor_id WHERE c.model_run_id = ? ORDER BY f.id', [$id]));
        }

        return $r;
    }

    public function segments(): array
    {
        $run = $this->current->activeModelRun('SEGMENTS');

        return ['model' => $this->run($run, false), 'segments' => null === $run ? [] : array_map(
            Rows::view(...),
            $this->db->fetchAllAssociative('SELECT number, label, size, centroid_revenue_usd, centroid_growth_pct, centroid_mrr_share,
                centroid_age_years FROM segments WHERE model_run_id = ? ORDER BY number', [$run]))];
    }

    public function segmentStartups(int $number, int $page, int $size): Page
    {
        $run = $this->current->activeModelRun('SEGMENTS') ?? 0;
        $params = [$run, $number];
        $total = (int) $this->db->fetchOne('SELECT count(*) FROM segment_members sm JOIN segments g ON g.id = sm.segment_id
            JOIN startups s ON s.id = sm.startup_id WHERE g.model_run_id = ? AND g.number = ? AND NOT s.stealth_mode', $params);
        $rows = $this->db->fetchAllAssociative('SELECT s.slug, s.name, sm.distance, sn.revenue_last_30d, sn.growth_30d, sn.on_sale
            FROM segment_members sm JOIN segments g ON g.id = sm.segment_id JOIN startups s ON s.id = sm.startup_id
            LEFT JOIN startup_snapshots sn ON sn.startup_id = s.id AND sn.sync_run_id = ?
            WHERE g.model_run_id = ? AND g.number = ? AND NOT s.stealth_mode ORDER BY sm.distance LIMIT ? OFFSET ?',
            [$this->current->syncRunId() ?? 0, $run, $number, $size, ($page - 1) * $size]);

        return new Page(array_map(static fn ($r) => ['slug' => $r['slug'], 'name' => $r['name'], 'distance' => (float) $r['distance'],
            'revenueLast30d' => null === $r['revenue_last_30d'] ? null : (float) $r['revenue_last_30d'],
            'growth30d' => null === $r['growth_30d'] ? null : (float) $r['growth_30d'], 'onSale' => (bool) $r['on_sale']], $rows), $page, $size, $total);
    }
}

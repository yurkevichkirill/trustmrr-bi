<?php

declare(strict_types=1);

namespace App\Anomaly\Query;

use App\Shared\Http\Page;
use Doctrine\DBAL\ArrayParameterType;
use App\Shared\Http\Rows;
use Doctrine\DBAL\Connection;

/** Реестр аномалий (UC-10): фильтры по типу, статусу и категории, сортировка по силе отклонения и дате. */
final readonly class AnomalyQuery
{
    private const SORTS = ['score' => 'abs(a.score)', 'detected' => 'a.last_detected_at', 'ratio' => 'ratio'];

    public function __construct(private Connection $db)
    {
    }

    public function list(?string $type, ?string $status, ?string $category, string $sort, string $order, int $page, int $size): Page
    {
        $qb = $this->db->createQueryBuilder()->from('anomalies', 'a')
            ->innerJoin('a', 'anomaly_types', 't', 't.id = a.anomaly_type_id')
            ->innerJoin('a', 'startups', 's', 's.id = a.startup_id AND NOT s.stealth_mode')
            ->leftJoin('s', 'categories', 'c', 'c.id = s.category_id')
            ->leftJoin('a', 'integrity_rules', 'r', 'r.id = a.rule_id')
            ->leftJoin('a', 'startup_snapshots', 'sn', 'sn.startup_id = a.startup_id AND sn.sync_run_id = a.sync_run_id')
            ->leftJoin('a', 'model_estimates', 'e', 'e.model_run_id = a.model_run_id AND e.startup_id = a.startup_id');
        foreach (['t.code' => $type, 'a.status' => $status, 'c.code' => $category] as $col => $value) {
            if (null !== $value && '' !== $value) {
                $p = str_replace('.', '_', $col);
                $qb->andWhere("$col IN (:$p)")->setParameter($p, explode(',', $value), ArrayParameterType::STRING);
            }
        }
        $total = (int) (clone $qb)->select('count(*)')->executeQuery()->fetchOne();
        $rows = $qb->select('a.id, t.code AS type, t.name AS type_name, a.status, a.score, a.first_detected_at, a.last_detected_at,
                a.reviewed_at, a.review_comment, s.slug, s.name, c.name AS category, r.code AS rule_code, r.description AS rule_description,
                sn.asking_price, e.predicted_value AS fair_price, sn.asking_price / nullif(e.predicted_value, 0) AS ratio')
            ->orderBy(self::SORTS[$sort] ?? 'abs(a.score)', ('asc' === $order ? 'ASC' : 'DESC').' NULLS LAST')->addOrderBy('a.id', 'DESC')
            ->setFirstResult(($page - 1) * $size)->setMaxResults($size)->executeQuery()->fetchAllAssociative();

        return new Page(array_map(Rows::view(...), $rows), $page, $size, $total);
    }

    public function get(int $id): ?array
    {
        $r = $this->db->fetchAssociative('SELECT a.id, t.code AS type, t.name AS type_name, a.status, a.score, a.first_detected_at,
                a.last_detected_at, a.reviewed_at, a.review_comment, u.full_name AS reviewed_by, s.slug, s.name, c.name AS category,
                r.code AS rule_code, r.description AS rule_description, sn.asking_price, sn.revenue_last_30d,
                e.predicted_value AS fair_price, e.ci_low, e.ci_high, sn.asking_price / nullif(e.predicted_value, 0) AS ratio, a.model_run_id
            FROM anomalies a JOIN anomaly_types t ON t.id = a.anomaly_type_id JOIN startups s ON s.id = a.startup_id
            LEFT JOIN categories c ON c.id = s.category_id LEFT JOIN integrity_rules r ON r.id = a.rule_id
            LEFT JOIN users u ON u.id = a.reviewed_by
            LEFT JOIN startup_snapshots sn ON sn.startup_id = a.startup_id AND sn.sync_run_id = a.sync_run_id
            LEFT JOIN model_estimates e ON e.model_run_id = a.model_run_id AND e.startup_id = a.startup_id
            WHERE a.id = ? AND NOT s.stealth_mode', [$id]);

        return false === $r ? null : Rows::view($r);
    }

}

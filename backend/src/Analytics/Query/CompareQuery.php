<?php

declare(strict_types=1);

namespace App\Analytics\Query;

use App\Analytics\Service\Stats;
use App\Catalog\Query\CurrentSnapshot;
use Doctrine\DBAL\Connection;

/**
 * Сравнение групп стартапов (UC-09) по выбранному показателю: описательные статистики групп и
 * проверка значимости различий — Манн–Уитни для двух групп, Краскел–Уоллис для трёх и более
 * (распределения показателей сильно скошены, поэтому непараметрические критерии, как на этапе 1).
 */
final readonly class CompareQuery
{
    public const GROUPINGS = [
        'audience' => 's.target_audience',
        'mobile' => "CASE WHEN s.is_mobile_app THEN 'Мобильное приложение' ELSE 'Веб' END",
        'funding' => "CASE s.funding_status WHEN 'vc-funded' THEN 'Венчурное финансирование' WHEN 'bootstrapped' THEN 'Собственные средства' END",
        'team' => "CASE WHEN s.team_size IS NULL THEN NULL WHEN s.team_size = '1' THEN 'Один основатель' ELSE 'Команда' END",
        'category' => 'c.name',
    ];
    public const METRICS = [
        'multiple' => ['m.multiple', 'sn.on_sale AND sn.revenue_last_30d >= 100'],
        'price' => ['sn.asking_price', 'sn.on_sale AND sn.asking_price > 0'],
        'revenue' => ['sn.revenue_last_30d', 'sn.revenue_last_30d > 0'],
        'growth' => ['sn.growth_30d', 'sn.revenue_last_30d > 0 AND sn.growth_30d IS NOT NULL AND sn.growth_30d <> 0'],
    ];
    private const MIN_GROUP = 10;

    public function __construct(private Connection $db, private CurrentSnapshot $current)
    {
    }

    public function compare(string $groupBy, string $metric): array
    {
        $g = self::GROUPINGS[$groupBy] ?? throw new \InvalidArgumentException('Неизвестная группировка');
        [$col, $where] = self::METRICS[$metric] ?? throw new \InvalidArgumentException('Неизвестный показатель');
        $rows = $this->db->fetchAllAssociative("SELECT $g AS grp, $col AS v FROM startup_snapshots sn
            JOIN startups s ON s.id = sn.startup_id JOIN v_startup_metrics m ON m.snapshot_id = sn.id
            LEFT JOIN categories c ON c.id = s.category_id
            WHERE sn.sync_run_id = ? AND $where AND $col IS NOT NULL", [$this->current->syncRunId() ?? 0]);
        $values = [];
        foreach ($rows as $r) {
            if (null !== $r['grp']) {
                $values[$r['grp']][] = (float) $r['v'];
            }
        }
        $values = array_filter($values, static fn ($v) => \count($v) >= self::MIN_GROUP);
        uasort($values, static fn ($a, $b) => \count($b) <=> \count($a));
        $groups = [];
        foreach ($values as $name => $v) {
            $groups[] = ['group' => (string) $name, 'n' => \count($v), 'median' => Stats::median($v),
                'q1' => Stats::quantile($v, 0.25), 'q3' => Stats::quantile($v, 0.75), 'mean' => array_sum($v) / \count($v)];
        }
        $test = null;
        if (2 === \count($values)) {
            [$a, $b] = array_values($values);
            $r = Stats::mannWhitney($a, $b);
            $test = ['name' => 'Манна–Уитни', 'statistic' => $r['u'], 'pValue' => $r['p']];
        } elseif (\count($values) > 2) {
            $r = Stats::kruskalWallis(array_values($values));
            $test = ['name' => 'Краскела–Уоллиса', 'statistic' => $r['h'], 'df' => $r['df'], 'pValue' => $r['p']];
        }
        if (null !== $test) {
            $test['significant'] = $test['pValue'] < 0.05;
            $test['conclusion'] = $test['significant'] ? 'Различия между группами статистически значимы (p < 0,05)'
                : 'Статистически значимых различий нет (p ≥ 0,05)';
        }

        return ['groupBy' => $groupBy, 'metric' => $metric, 'groups' => $groups, 'test' => $test, 'minGroupSize' => self::MIN_GROUP];
    }
}

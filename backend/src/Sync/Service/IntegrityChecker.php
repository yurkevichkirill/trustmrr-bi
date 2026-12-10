<?php

declare(strict_types=1);

namespace App\Sync\Service;

/**
 * Правила целостности R01–R18 (аудит данных, scripts/audit_data.py — те же условия).
 * Проверяются по «сырой» записи API в момент загрузки: часть полей (multiple, revenuePerVisitor,
 * customers) в БД не хранится.
 */
final class IntegrityChecker
{
    /** @param array<string, mixed> $r запись API @return list<string> коды нарушенных правил */
    public function check(array $r, \DateTimeImmutable $fetchedAt): array
    {
        $num = static fn (mixed $v): ?float => is_numeric($v) ? (float) $v : null;
        $last30 = $num($r['revenue']['last30Days'] ?? null);
        $total = $num($r['revenue']['total'] ?? null);
        $mrr = $num($r['revenue']['mrr'] ?? null);
        $price = $num($r['askingPrice'] ?? null);
        $prev = $num($r['previousAskingPrice'] ?? null);
        $multiple = $num($r['multiple'] ?? null);
        $visitors = $num($r['visitorsLast30Days'] ?? null);
        $rpv = $num($r['revenuePerVisitor'] ?? null);
        $growth = $num($r['growth30d'] ?? null);
        $margin = $num($r['profitMarginLast30Days'] ?? null);
        $subs = $num($r['activeSubscriptions'] ?? null);
        $onSale = true === ($r['onSale'] ?? false);
        $founded = self::date($r['foundedDate'] ?? null);
        $listed = self::date($r['firstListedForSaleAt'] ?? null);

        $rules = [
            'R01' => $last30 > 0 && null !== $total && $total / $last30 < 2,
            'R02' => null !== $last30 && null !== $total && $last30 > $total * 1.001,
            'R03' => 0.0 === $last30,
            'R04' => $last30 > 0 && null !== $mrr && $mrr > 1.5 * $last30,
            'R05' => $subs > 0 && $last30 > 0 && null !== $mrr && $mrr < 0.01 * $last30,
            'R06' => null !== $multiple && $last30 > 0 && $price > 0 && abs($multiple - $price / ($last30 * 12)) / ($price / ($last30 * 12)) > 0.01,
            'R07' => null !== $rpv && $visitors > 0 && $last30 > 0 && abs($rpv - $last30 / $visitors) / ($last30 / $visitors) > 0.05,
            'R08' => null !== $growth && $growth > 1000,
            'R09' => null !== $founded && '01-01' === $founded->format('m-d'),
            'R10' => null !== $founded && $founded > $fetchedAt,
            'R11' => null !== $founded && null !== $listed && $founded > $listed,
            'R12' => $onSale && null === $price,
            'R13' => !$onSale && null !== $price,
            'R14' => null !== $margin && ($margin < 0 || $margin > 100),
            'R15' => $last30 < 0 || $mrr < 0 || $total < 0 || $price < 0,
            'R16' => null !== $prev && null !== $price && $price > $prev,
            'R17' => null !== $prev && null !== $price && $price < $prev,
            'R18' => 0.0 === $num($r['customers'] ?? null),
        ];

        return array_keys(array_filter($rules));
    }

    private static function date(mixed $v): ?\DateTimeImmutable
    {
        try {
            return \is_string($v) && '' !== $v ? new \DateTimeImmutable($v) : null;
        } catch (\Exception) {
            return null;
        }
    }
}

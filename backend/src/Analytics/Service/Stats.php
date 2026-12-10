<?php

declare(strict_types=1);

namespace App\Analytics\Service;

/**
 * Непараметрическая статистика для сравнения групп (UC-09): медиана и квантили, критерий
 * Манна–Уитни (нормальное приближение с поправкой на связки и непрерывность) и Краскела–Уоллиса
 * (χ²-приближение). Те же методы, что на этапе 1 (scipy.stats), проверяются модульными тестами.
 */
final class Stats
{
    /** @param list<float> $x */
    public static function quantile(array $x, float $q): ?float
    {
        if ([] === $x) {
            return null;
        }
        sort($x);
        $pos = ($q * (\count($x) - 1));
        $lo = (int) floor($pos);
        $hi = (int) ceil($pos);

        return $x[$lo] + ($x[$hi] - $x[$lo]) * ($pos - $lo);
    }

    /** @param list<float> $x */
    public static function median(array $x): ?float
    {
        return self::quantile($x, 0.5);
    }

    /**
     * Средние ранги объединённой выборки и поправка на связки Σ(t³ − t).
     *
     * @param list<list<float>> $groups
     *
     * @return array{0: list<list<float>>, 1: float}
     */
    private static function ranks(array $groups): array
    {
        $all = [];
        foreach ($groups as $g => $xs) {
            foreach ($xs as $v) {
                $all[] = [$v, $g];
            }
        }
        usort($all, static fn ($a, $b) => $a[0] <=> $b[0]);
        $n = \count($all);
        $ranked = array_fill(0, \count($groups), []);
        $ties = 0.0;
        for ($i = 0; $i < $n;) {
            $j = $i;
            while ($j + 1 < $n && $all[$j + 1][0] == $all[$i][0]) {
                ++$j;
            }
            $avg = ($i + $j) / 2 + 1;
            $t = $j - $i + 1;
            $ties += $t ** 3 - $t;
            for ($k = $i; $k <= $j; ++$k) {
                $ranked[$all[$k][1]][] = $avg;
            }
            $i = $j + 1;
        }

        return [$ranked, $ties];
    }

    /**
     * Двусторонний критерий Манна–Уитни.
     *
     * @param list<float> $a
     * @param list<float> $b
     *
     * @return array{u: float, z: float, p: float}
     */
    public static function mannWhitney(array $a, array $b): array
    {
        $n1 = \count($a);
        $n2 = \count($b);
        if ($n1 < 1 || $n2 < 1) {
            throw new \InvalidArgumentException('Пустая группа');
        }
        [[$r1], $ties] = self::ranks([$a, $b]);
        $u1 = array_sum($r1) - $n1 * ($n1 + 1) / 2;
        $u = max($u1, $n1 * $n2 - $u1);
        $n = $n1 + $n2;
        $sigma = sqrt($n1 * $n2 / 12 * (($n + 1) - $ties / ($n * ($n - 1))));
        if ($sigma <= 0) {
            return ['u' => $u1, 'z' => 0.0, 'p' => 1.0];
        }
        $z = ($u - $n1 * $n2 / 2 - 0.5) / $sigma;

        return ['u' => $u1, 'z' => $z, 'p' => min(1.0, 2 * (1 - self::normalCdf($z)))];
    }

    /**
     * Критерий Краскела–Уоллиса для k групп.
     *
     * @param list<list<float>> $groups
     *
     * @return array{h: float, df: int, p: float}
     */
    public static function kruskalWallis(array $groups): array
    {
        $groups = array_values(array_filter($groups, static fn ($g) => \count($g) > 0));
        $k = \count($groups);
        if ($k < 2) {
            throw new \InvalidArgumentException('Нужно не меньше двух групп');
        }
        [$ranked, $ties] = self::ranks($groups);
        $n = array_sum(array_map('count', $groups));
        $h = 0.0;
        foreach ($ranked as $r) {
            $h += array_sum($r) ** 2 / \count($r);
        }
        $h = 12 / ($n * ($n + 1)) * $h - 3 * ($n + 1);
        $h /= 1 - $ties / ($n ** 3 - $n);

        return ['h' => $h, 'df' => $k - 1, 'p' => self::chi2Sf($h, $k - 1)];
    }

    public static function normalCdf(float $z): float
    {
        return 0.5 * (1 + self::erf($z / M_SQRT2));
    }

    /** Функция ошибок (Абрамовиц и Стиган 7.1.26 даёт 1e-7 — уточняем рядом Тейлора для малых |x|). */
    public static function erf(float $x): float
    {
        $sign = $x < 0 ? -1 : 1;
        $x = abs($x);
        if ($x < 2.5) {
            $sum = $term = $x;
            for ($n = 1; $n < 100; ++$n) {
                $term *= -$x * $x / $n;
                $add = $term / (2 * $n + 1);
                $sum += $add;
                if (abs($add) < 1e-16) {
                    break;
                }
            }

            return $sign * 2 / sqrt(M_PI) * $sum;
        }
        // Асимптотика через дополнительную функцию ошибок (непрерывная дробь)
        $t = 0.0;
        for ($k = 60; $k >= 1; --$k) {
            $t = $k / 2 / ($x + $t);
        }

        return $sign * (1 - exp(-$x * $x) / sqrt(M_PI) / ($x + $t));
    }

    /** P(χ²(df) > x) — регуляризованная неполная гамма-функция Q(df/2, x/2). */
    public static function chi2Sf(float $x, int $df): float
    {
        if ($x <= 0) {
            return 1.0;
        }
        $a = $df / 2;
        $x /= 2;
        $gln = self::logGamma($a);
        if ($x < $a + 1) { // ряд для P
            $sum = $del = 1 / $a;
            for ($n = 1, $ap = $a; $n < 500; ++$n) {
                $del *= $x / ++$ap;
                $sum += $del;
                if (abs($del) < abs($sum) * 1e-15) {
                    break;
                }
            }

            return max(0.0, 1 - $sum * exp(-$x + $a * log($x) - $gln));
        }
        // непрерывная дробь для Q (метод Ленца)
        $b = $x + 1 - $a;
        $c = 1 / 1e-300;
        $d = 1 / $b;
        $h = $d;
        for ($i = 1; $i < 500; ++$i) {
            $an = -$i * ($i - $a);
            $b += 2;
            $d = $an * $d + $b;
            $d = abs($d) < 1e-300 ? 1e-300 : $d;
            $c = $b + $an / $c;
            $c = abs($c) < 1e-300 ? 1e-300 : $c;
            $d = 1 / $d;
            $del = $d * $c;
            $h *= $del;
            if (abs($del - 1) < 1e-15) {
                break;
            }
        }

        return exp(-$x + $a * log($x) - $gln) * $h;
    }

    public static function logGamma(float $x): float
    {
        // Аппроксимация Ланцоша (g = 7)
        $c = [0.99999999999980993, 676.5203681218851, -1259.1392167224028, 771.32342877765313, -176.61502916214059,
            12.507343278686905, -0.13857109526572012, 9.9843695780195716e-6, 1.5056327351493116e-7];
        if ($x < 0.5) {
            return log(M_PI / abs(sin(M_PI * $x))) - self::logGamma(1 - $x);
        }
        --$x;
        $s = $c[0];
        for ($i = 1; $i < 9; ++$i) {
            $s += $c[$i] / ($x + $i);
        }
        $t = $x + 7.5;

        return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($s);
    }
}

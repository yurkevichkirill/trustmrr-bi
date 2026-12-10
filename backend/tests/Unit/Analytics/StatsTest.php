<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analytics;

use App\Analytics\Service\Stats;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Эталонные значения получены в scipy.stats (те же методы, что на этапе 1 исследования). */
final class StatsTest extends TestCase
{
    private const A = [1.2, 3.4, 2.2, 5.1, 4.4, 3.3, 2.9, 6.0];
    private const B = [2.1, 5.5, 6.2, 7.7, 4.9, 6.6, 8.1, 5.0, 7.2];
    private const C = [3.0, 3.0, 4.1, 2.2, 9.9, 1.0];

    public function testMannWhitneyMatchesScipy(): void
    {
        $r = Stats::mannWhitney(self::A, self::B);
        self::assertEqualsWithDelta(12.0, $r['u'], 1e-12);
        self::assertEqualsWithDelta(0.02374139453072586, $r['p'], 1e-9);
    }

    public function testKruskalWallisWithTiesMatchesScipy(): void
    {
        $r = Stats::kruskalWallis([self::A, self::B, self::C]);
        self::assertEqualsWithDelta(5.745184910429709, $r['h'], 1e-9);
        self::assertSame(2, $r['df']);
        self::assertEqualsWithDelta(0.05655212751917108, $r['p'], 1e-9);
    }

    /** @return iterable<array{float, int, float}> */
    public static function chi2Cases(): iterable
    {
        yield [7.5, 3, 0.0575584519726364];
        yield [0.3, 1, 0.583882420770365];
        yield [40.0, 10, 1.694474393006737e-05];
    }

    #[DataProvider('chi2Cases')]
    public function testChi2SurvivalFunction(float $x, int $df, float $expected): void
    {
        self::assertEqualsWithDelta($expected, Stats::chi2Sf($x, $df), 1e-10);
    }

    public function testNormalCdf(): void
    {
        self::assertEqualsWithDelta(0.9750021048517795, Stats::normalCdf(1.96), 1e-12);
        self::assertEqualsWithDelta(0.3085375387259869, Stats::normalCdf(-0.5), 1e-12);
        self::assertEqualsWithDelta(1.0, Stats::normalCdf(9.0), 1e-12);
    }

    public function testQuantilesUseLinearInterpolationLikeNumpy(): void
    {
        self::assertEqualsWithDelta(1.95, Stats::quantile([1.2, 3.4, 2.2, 5.1], 0.25), 1e-12);
        self::assertEqualsWithDelta(2.8, Stats::median([1.2, 3.4, 2.2, 5.1]), 1e-12);
        self::assertNull(Stats::median([]));
    }

    public function testEmptyGroupIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Stats::mannWhitney([], [1.0]);
    }
}

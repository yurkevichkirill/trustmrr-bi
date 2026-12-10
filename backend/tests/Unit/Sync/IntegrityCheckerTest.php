<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Sync\Service\IntegrityChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Правила целостности R01–R18 (условия совпадают со scripts/audit_data.py). */
final class IntegrityCheckerTest extends TestCase
{
    private const CLEAN = [
        'revenue' => ['last30Days' => 1000.0, 'mrr' => 800.0, 'total' => 50000.0], 'askingPrice' => 30000,
        'previousAskingPrice' => null, 'multiple' => 2.5, 'visitorsLast30Days' => 1000, 'revenuePerVisitor' => 1.0,
        'growth30d' => 12.5, 'profitMarginLast30Days' => 40, 'activeSubscriptions' => 30, 'onSale' => true,
        'foundedDate' => '2024-05-10T00:00:00Z', 'firstListedForSaleAt' => '2026-10-01T00:00:00Z', 'customers' => 25,
    ];

    private function check(array $override): array
    {
        return (new IntegrityChecker())->check(array_replace_recursive(self::CLEAN, $override), new \DateTimeImmutable('2026-11-23'));
    }

    public function testCleanRecordHasNoFlags(): void
    {
        self::assertSame([], $this->check([]));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function violations(): iterable
    {
        yield 'R01 короткая история' => [['revenue' => ['total' => 1500.0]], 'R01'];
        yield 'R02 выручка за 30 дней больше общей' => [['revenue' => ['total' => 900.0]], 'R02'];
        yield 'R03 нулевая выручка' => [['revenue' => ['last30Days' => 0, 'mrr' => 0]], 'R03'];
        yield 'R04 MRR больше выручки' => [['revenue' => ['mrr' => 1600.0]], 'R04'];
        yield 'R05 MRR меньше 1 %' => [['revenue' => ['mrr' => 5.0]], 'R05'];
        yield 'R06 мультипликатор API неверен' => [['multiple' => 3.0], 'R06'];
        yield 'R07 выручка на посетителя неверна' => [['revenuePerVisitor' => 2.0], 'R07'];
        yield 'R08 рост больше 1000 %' => [['growth30d' => 1500], 'R08'];
        yield 'R09 1 января' => [['foundedDate' => '2023-01-01T00:00:00Z'], 'R09'];
        yield 'R10 дата в будущем' => [['foundedDate' => '2027-03-01T00:00:00Z', 'firstListedForSaleAt' => '2027-04-01T00:00:00Z'], 'R10'];
        yield 'R11 основан после выставления' => [['firstListedForSaleAt' => '2024-01-01T00:00:00Z'], 'R11'];
        yield 'R12 на продаже без цены' => [['askingPrice' => null, 'multiple' => null], 'R12'];
        yield 'R13 цена без продажи' => [['onSale' => false], 'R13'];
        yield 'R14 маржа вне диапазона' => [['profitMarginLast30Days' => 150], 'R14'];
        yield 'R15 отрицательные значения' => [['revenue' => ['total' => -1.0]], 'R15'];
        yield 'R16 цена повышена' => [['previousAskingPrice' => 20000], 'R16'];
        yield 'R17 цена снижена' => [['previousAskingPrice' => 40000], 'R17'];
        yield 'R18 клиентов ноль' => [['customers' => 0], 'R18'];
    }

    #[DataProvider('violations')]
    public function testEachRuleFires(array $override, string $rule): void
    {
        self::assertContains($rule, $this->check($override));
    }

    public function testMissingFieldsDoNotRaiseFlags(): void
    {
        self::assertSame([], (new IntegrityChecker())->check(['slug' => 'x', 'onSale' => false], new \DateTimeImmutable()));
    }
}

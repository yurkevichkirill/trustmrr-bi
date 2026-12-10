<?php

declare(strict_types=1);

namespace App\Report\Service;

use App\Analytics\Query\CompareQuery;
use App\Analytics\Query\MarketQuery;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Экспорт аналитических отчётов (UC-15) в CSV или XLSX. Отчёт — набор таблиц: в XLSX каждая
 * таблица на своём листе, в CSV таблицы идут друг за другом с заголовком-разделителем.
 */
final readonly class ReportExporter
{
    public const TYPES = ['market', 'trends', 'compare'];

    public function __construct(private MarketQuery $market, private CompareQuery $compare)
    {
    }

    /** @return array<string, list<array<string, mixed>>> название таблицы → строки */
    public function tables(string $type, array $params = []): array
    {
        return match ($type) {
            'market' => (function () {
                $m = $this->market->market();

                return ['Итоги' => [$m['totals']], 'Категории' => $m['categories'], 'Мультипликаторы' => $m['multipleHistogram']];
            })(),
            'trends' => (function () {
                $t = $this->market->trends();

                return ['Рост по категориям' => $t['growthByCategory'], 'По возрасту' => $t['byAge'], 'Снижения цен' => [$t['priceDrops']]];
            })(),
            'compare' => (function () use ($params) {
                $c = $this->compare->compare($params['groupBy'] ?? 'audience', $params['metric'] ?? 'multiple');

                return ['Группы' => $c['groups'], 'Критерий' => null === $c['test'] ? [] : [$c['test']]];
            })(),
            default => throw new \InvalidArgumentException('Неизвестный тип отчёта'),
        };
    }

    public function csv(array $tables): string
    {
        $h = fopen('php://temp', 'w+');
        fwrite($h, "\xEF\xBB\xBF"); // BOM — Excel корректно откроет кириллицу
        foreach ($tables as $name => $rows) {
            fputcsv($h, ["# $name"], ';', '"', '');
            if ([] !== $rows) {
                fputcsv($h, array_keys($rows[0]), ';', '"', '');
                foreach ($rows as $r) {
                    fputcsv($h, array_map(static fn ($v) => \is_float($v) ? str_replace('.', ',', (string) round($v, 4)) : (\is_bool($v) ? ($v ? 'да' : 'нет') : $v), $r), ';', '"', '');
                }
            }
            fwrite($h, "\n");
        }
        rewind($h);

        return stream_get_contents($h);
    }

    public function xlsx(array $tables): string
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        foreach ($tables as $name => $rows) {
            $sheet = $book->createSheet()->setTitle(mb_substr($name, 0, 31));
            if ([] === $rows) {
                continue;
            }
            $sheet->fromArray(array_keys($rows[0]), null, 'A1');
            $sheet->fromArray(array_map(static fn ($r) => array_map(static fn ($v) => \is_bool($v) ? ($v ? 'да' : 'нет') : $v, array_values($r)), $rows), null, 'A2');
            $sheet->getStyle('1:1')->getFont()->setBold(true);
            foreach (range(1, \count($rows[0])) as $col) {
                $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
            }
        }
        $h = fopen('php://temp', 'w+');
        (new Xlsx($book))->save($h);
        rewind($h);

        return stream_get_contents($h);
    }
}

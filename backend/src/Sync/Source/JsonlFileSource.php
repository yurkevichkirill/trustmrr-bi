<?php

declare(strict_types=1);

namespace App\Sync\Source;

/**
 * Источник из файлов выгрузки TrustMRR API (JSON Lines: {"data": {...}} на строку) — для импорта
 * снимка без обращения к API, демонстрации и интеграционных тестов. Отдаёт страницы по 10 записей.
 */
final class JsonlFileSource implements StartupSourceInterface
{
    /** @var list<array<string, mixed>>|null */
    private ?array $list = null;
    /** @var array<string, array<string, mixed>>|null */
    private ?array $details = null;

    public function __construct(private readonly string $listPath, private readonly ?string $detailsPath = null)
    {
    }

    public function listPage(int $page, bool $onSaleOnly): array
    {
        $this->list ??= iterator_to_array($this->read($this->listPath), false);
        $all = $onSaleOnly ? array_values(array_filter($this->list, fn ($r) => true === ($r['onSale'] ?? false))) : $this->list;
        $items = \array_slice($all, ($page - 1) * TrustMrrApiSource::PAGE_SIZE, TrustMrrApiSource::PAGE_SIZE);

        return ['items' => $items, 'hasMore' => $page * TrustMrrApiSource::PAGE_SIZE < \count($all), 'total' => \count($all), 'requests' => 0];
    }

    public function details(string $slug): ?array
    {
        if (null === $this->detailsPath) {
            return null;
        }
        if (null === $this->details) {
            $this->details = [];
            foreach ($this->read($this->detailsPath) as $d) {
                $this->details[$d['slug']] = $d;
            }
        }

        return $this->details[$slug] ?? null;
    }

    /** @return \Generator<array<string, mixed>> */
    private function read(string $path): \Generator
    {
        $h = fopen($path, 'r') ?: throw new \InvalidArgumentException("Нет файла $path");
        while (false !== ($line = fgets($h))) {
            $rec = json_decode($line, true);
            if (\is_array($rec['data'] ?? null) && 'not_found' !== ($rec['status'] ?? null)) {
                // время получения записи при выгрузке — чтобы возраст и флаги считались на дату снимка
                yield $rec['data'] + (isset($rec['fetched_at']) ? ['_fetchedAt' => $rec['fetched_at']] : []);
            }
        }
        fclose($h);
    }
}

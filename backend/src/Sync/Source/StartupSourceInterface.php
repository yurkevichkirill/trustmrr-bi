<?php

declare(strict_types=1);

namespace App\Sync\Source;

/** Источник данных о стартапах: TrustMRR API или файл выгрузки (импорт, тесты). */
interface StartupSourceInterface
{
    /** @return array{items: list<array<string, mixed>>, hasMore: bool, total: int, requests: int} */
    public function listPage(int $page, bool $onSaleOnly): array;

    /** Карточка стартапа (GET /startups/{slug}); null — не найдена. @return array<string, mixed>|null */
    public function details(string $slug): ?array;
}

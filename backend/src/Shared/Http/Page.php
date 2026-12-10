<?php

declare(strict_types=1);

namespace App\Shared\Http;

/** Страница списка: единый формат пагинации REST API. */
final readonly class Page implements \JsonSerializable
{
    /** @param list<array<string, mixed>> $items */
    public function __construct(public array $items, public int $page, public int $size, public int $total)
    {
    }

    public static function params(?int $page, ?int $size, int $maxSize = 100): array
    {
        $page = max(1, $page ?? 1);
        $size = max(1, min($maxSize, $size ?? 20));

        return [$page, $size, ($page - 1) * $size];
    }

    public function jsonSerialize(): array
    {
        return ['items' => $this->items, 'page' => $this->page, 'size' => $this->size, 'total' => $this->total,
            'pages' => (int) ceil($this->total / $this->size)];
    }
}

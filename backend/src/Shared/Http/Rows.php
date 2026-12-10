<?php

declare(strict_types=1);

namespace App\Shared\Http;

/** Преобразование строк выборки SQL в представление REST API: ключи camelCase, числовые строки (NUMERIC) — в числа. */
final class Rows
{
    /** @param array<string, mixed> $row */
    public static function view(array $row): array
    {
        $out = [];
        foreach ($row as $k => $v) {
            $out[lcfirst(str_replace('_', '', ucwords((string) $k, '_')))] = match (true) {
                \is_string($v) && is_numeric($v) && !preg_match('/^0\d/', $v) => $v + 0,
                // timestamptz PostgreSQL («2026-11-25 11:08:02+00») → ISO 8601, как в остальных ответах API
                \is_string($v) && 1 === preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d(\.\d+)?[+-]\d\d(:?\d\d)?$/', $v) => (new \DateTimeImmutable($v))->format(\DATE_ATOM),
                default => $v,
            };
        }

        return $out;
    }

    /** @param list<array<string, mixed>> $rows */
    public static function viewAll(array $rows): array
    {
        return array_map(self::view(...), $rows);
    }
}

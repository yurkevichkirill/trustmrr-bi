<?php

declare(strict_types=1);

namespace App\Catalog\Query;

use Doctrine\DBAL\Connection;

/**
 * Текущее состояние рынка — снимки последней успешной синхронизации (COMPLETED или PARTIAL)
 * и активные версии моделей. Каталог, дашборды и аномалии читают данные отсюда.
 */
final class CurrentSnapshot
{
    private ?int $syncRunId = null;
    /** @var array<string, int|null> */
    private array $activeRuns = [];

    public function __construct(private readonly Connection $db)
    {
    }

    public function syncRunId(): ?int
    {
        return $this->syncRunId ??= ($this->db->fetchOne(
            "SELECT id FROM sync_runs WHERE status IN ('COMPLETED','PARTIAL') ORDER BY finished_at DESC, id DESC LIMIT 1",
        ) ?: null);
    }

    public function activeModelRun(string $code): ?int
    {
        if (!\array_key_exists($code, $this->activeRuns)) {
            $id = $this->db->fetchOne("SELECT r.id FROM model_runs r JOIN analytic_models m ON m.id = r.model_id
                WHERE m.code = ? AND r.status = 'ACTIVE'", [$code]);
            $this->activeRuns[$code] = false === $id ? null : (int) $id;
        }

        return $this->activeRuns[$code];
    }
}

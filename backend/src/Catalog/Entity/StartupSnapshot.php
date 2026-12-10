<?php

declare(strict_types=1);

namespace App\Catalog\Entity;

use App\Catalog\Repository\StartupSnapshotRepository;
use App\Sync\Entity\SyncRun;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Снимок показателей стартапа, полученный при конкретной синхронизации.
 * Денежные поля — в долларах США (API отдаёт доллары, не центы), рост — в процентах.
 */
#[ORM\Entity(repositoryClass: StartupSnapshotRepository::class)]
#[ORM\Table(name: 'startup_snapshots')]
#[ORM\UniqueConstraint(name: 'uq_snapshot_startup_run', columns: ['startup_id', 'sync_run_id'])]
#[ORM\Index(name: 'idx_snapshots_run_on_sale', columns: ['sync_run_id', 'on_sale'])]
#[ORM\Index(name: 'idx_snapshots_startup_fetched', columns: ['startup_id', 'fetched_at'])]
class StartupSnapshot
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\Column(name: 'revenue_last_30d', type: Types::DECIMAL, precision: 14, scale: 2, nullable: true)]
    public ?string $revenueLast30d = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, nullable: true)]
    public ?string $mrr = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 16, scale: 2, nullable: true)]
    public ?string $revenueTotal = null;

    #[ORM\Column(nullable: true)]
    public ?int $activeSubscriptions = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, nullable: true)]
    public ?string $askingPrice = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, nullable: true)]
    public ?string $previousAskingPrice = null;

    #[ORM\Column(name: 'profit_margin_30d', type: Types::DECIMAL, precision: 7, scale: 2, nullable: true)]
    public ?string $profitMargin30d = null;

    #[ORM\Column(name: 'growth_30d', type: Types::DECIMAL, precision: 12, scale: 4, nullable: true)]
    public ?string $growth30d = null;

    #[ORM\Column(name: 'growth_mrr_30d', type: Types::DECIMAL, precision: 12, scale: 4, nullable: true)]
    public ?string $growthMrr30d = null;

    #[ORM\Column(name: 'visitors_30d', nullable: true)]
    public ?int $visitors30d = null;

    #[ORM\Column(name: 'google_impressions_30d', nullable: true)]
    public ?int $googleImpressions30d = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public ?int $domainRating = null;

    #[ORM\Column(nullable: true)]
    public ?int $xFollowerCount = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $onSale = false;

    #[ORM\Column(length: 32, nullable: true)]
    public ?string $listingTier = null;

    #[ORM\Column(nullable: true)]
    public ?int $offerCount = null;

    #[ORM\Column(nullable: true)]
    public ?int $pageviewCount = null;

    #[ORM\Column(nullable: true)]
    public ?int $rank = null;

    public function __construct(
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Startup $startup,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) SyncRun $syncRun,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $fetchedAt,
    ) {
    }
}

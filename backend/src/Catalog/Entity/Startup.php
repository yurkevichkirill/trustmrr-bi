<?php

declare(strict_types=1);

namespace App\Catalog\Entity;

use App\Catalog\Enum\TargetAudience;
use App\Catalog\Repository\StartupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Стартап: постоянные атрибуты. Показатели, меняющиеся от синхронизации к синхронизации,
 * хранятся в StartupSnapshot. Производные показатели (ARR, мультипликатор, доля MRR, возраст)
 * не хранятся — считаются в представлении v_startup_metrics (3НФ).
 */
#[ORM\Entity(repositoryClass: StartupRepository::class)]
#[ORM\Table(name: 'startups')]
#[ORM\Index(name: 'idx_startups_category', columns: ['category_id'])]
class Startup
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\Column(length: 255)]
    public string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $description = null;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?Category $category = null;

    #[ORM\Column(length: 2, nullable: true, options: ['fixed' => true])]
    public ?string $countryCode = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $foundedDate = null;

    #[ORM\Column(length: 3, nullable: true, enumType: TargetAudience::class)]
    public ?TargetAudience $targetAudience = null;

    #[ORM\Column(length: 32, nullable: true)]
    public ?string $paymentProvider = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $isMobileApp = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $stealthMode = false;

    #[ORM\Column(length: 512, nullable: true)]
    public ?string $url = null;

    #[ORM\Column(length: 64, nullable: true)]
    public ?string $xHandle = null;

    #[ORM\Column(length: 16, nullable: true)]
    public ?string $teamSize = null;

    #[ORM\Column(length: 32, nullable: true)]
    public ?string $fundingStatus = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $pricingModel = null;

    #[ORM\Column(length: 32, nullable: true)]
    public ?string $businessType = null;

    #[ORM\Column(nullable: true)]
    public ?bool $isMerchantOfRecord = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $firstListedForSaleAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $detailsFetchedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public \DateTimeImmutable $updatedAt;

    /** @var Collection<int, Technology> */
    #[ORM\ManyToMany(targetEntity: Technology::class)]
    #[ORM\JoinTable(name: 'startup_technologies')]
    #[ORM\JoinColumn(name: 'startup_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'technology_id', onDelete: 'CASCADE')]
    public private(set) Collection $technologies;

    public function __construct(
        #[ORM\Column(length: 128, unique: true)]
        public private(set) string $slug,
        string $name,
    ) {
        $this->name = $name;
        $this->technologies = new ArrayCollection();
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    /** @param list<Technology> $technologies */
    public function replaceTechnologies(array $technologies): void
    {
        $this->technologies->clear();
        foreach ($technologies as $t) {
            $this->technologies->add($t);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Sync\Entity;

use App\Catalog\Entity\StartupSnapshot;
use App\Sync\Repository\DataQualityFlagRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Флаг качества: снимок нарушает правило целостности (M:N снимков и правил). */
#[ORM\Entity(repositoryClass: DataQualityFlagRepository::class)]
#[ORM\Table(name: 'data_quality_flags')]
class DataQualityFlag
{
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $detectedAt;

    public function __construct(
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) StartupSnapshot $snapshot,
        #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) IntegrityRule $rule,
    ) {
        $this->detectedAt = new \DateTimeImmutable();
    }
}

<?php

declare(strict_types=1);

namespace App\Anomaly\Entity;

use App\Anomaly\Repository\AnomalyTypeRepository;
use Doctrine\ORM\Mapping as ORM;

/** Тип аномалии: OVERPRICED, UNDERPRICED, DATA_INCONSISTENCY, EXTREME_GROWTH, OUTLIER. */
#[ORM\Entity(repositoryClass: AnomalyTypeRepository::class)]
#[ORM\Table(name: 'anomaly_types')]
class AnomalyType
{
    public const OVERPRICED = 'OVERPRICED';
    public const UNDERPRICED = 'UNDERPRICED';
    public const DATA_INCONSISTENCY = 'DATA_INCONSISTENCY';
    public const EXTREME_GROWTH = 'EXTREME_GROWTH';
    public const OUTLIER = 'OUTLIER';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'smallint')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 32, unique: true)]
        public private(set) string $code,
        #[ORM\Column(length: 128)]
        public private(set) string $name,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Sync\Entity;

use App\Anomaly\Entity\AnomalyType;
use App\Sync\Enum\RuleAction;
use App\Sync\Repository\IntegrityRuleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Правило целостности данных R01–R18 из аудита (раздел 1.4 решений). */
#[ORM\Entity(repositoryClass: IntegrityRuleRepository::class)]
#[ORM\Table(name: 'integrity_rules')]
class IntegrityRule
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::SMALLINT)]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 8, unique: true)]
        public private(set) string $code,
        #[ORM\Column(length: 255)]
        public private(set) string $description,
        #[ORM\Column(length: 24, enumType: RuleAction::class)]
        public RuleAction $action = RuleAction::Flag,
        #[ORM\Column(options: ['default' => true])]
        public bool $isEnabled = true,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        public ?AnomalyType $anomalyType = null,
    ) {
    }
}

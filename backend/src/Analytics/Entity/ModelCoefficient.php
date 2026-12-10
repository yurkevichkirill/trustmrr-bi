<?php

declare(strict_types=1);

namespace App\Analytics\Entity;

use App\Analytics\Repository\ModelCoefficientRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Коэффициент версии модели с обычной и робастной (HC3) стандартными ошибками. */
#[ORM\Entity(repositoryClass: ModelCoefficientRepository::class, readOnly: true)]
#[ORM\Table(name: 'model_coefficients')]
class ModelCoefficient
{
    #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) ModelRun $modelRun;

    #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
    public private(set) ModelFactor $factor;

    #[ORM\Column(type: Types::DECIMAL, precision: 16, scale: 8)]
    public private(set) string $value;

    #[ORM\Column(type: Types::DECIMAL, precision: 16, scale: 8, nullable: true)]
    public private(set) ?string $stdError = null;

    #[ORM\Column(name: 'std_error_hc3', type: Types::DECIMAL, precision: 16, scale: 8, nullable: true)]
    public private(set) ?string $stdErrorHc3 = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 4, nullable: true)]
    public private(set) ?string $tStat = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 4, nullable: true)]
    public private(set) ?string $vif = null;
}

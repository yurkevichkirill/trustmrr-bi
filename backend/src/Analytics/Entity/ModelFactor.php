<?php

declare(strict_types=1);

namespace App\Analytics\Entity;

use App\Analytics\Repository\ModelFactorRepository;
use Doctrine\ORM\Mapping as ORM;

/** Фактор регрессии (ln_arr, growth, age, mrr_share, mobile; константа — intercept). */
#[ORM\Entity(repositoryClass: ModelFactorRepository::class)]
#[ORM\Table(name: 'model_factors')]
class ModelFactor
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'smallint')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 32, unique: true)]
        public private(set) string $code,
        #[ORM\Column(length: 128)]
        public private(set) string $name,
        #[ORM\Column(length: 32, nullable: true)]
        public private(set) ?string $unit = null,
    ) {
    }
}

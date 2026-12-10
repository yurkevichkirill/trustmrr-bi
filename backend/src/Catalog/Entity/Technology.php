<?php

declare(strict_types=1);

namespace App\Catalog\Entity;

use App\Catalog\Repository\TechnologyRepository;
use Doctrine\ORM\Mapping as ORM;

/** Технология из техстека карточки стартапа (techStack[].slug). */
#[ORM\Entity(repositoryClass: TechnologyRepository::class)]
#[ORM\Table(name: 'technologies')]
class Technology
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 64, unique: true)]
        public private(set) string $name,
    ) {
    }
}

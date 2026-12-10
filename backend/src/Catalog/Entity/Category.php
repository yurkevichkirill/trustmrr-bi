<?php

declare(strict_types=1);

namespace App\Catalog\Entity;

use App\Catalog\Repository\CategoryRepository;
use Doctrine\ORM\Mapping as ORM;

/** Категория стартапа (значение поля category TrustMRR API). */
#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'categories')]
class Category
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'smallint')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 64, unique: true)]
        public private(set) string $code,
        #[ORM\Column(length: 128)]
        public private(set) string $name,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Auth\Entity;

use App\Auth\Repository\RoleRepository;
use Doctrine\ORM\Mapping as ORM;

/** Роль RBAC: ROLE_ANALYST, ROLE_ADMIN (иерархия задана в security.yaml). */
#[ORM\Entity(repositoryClass: RoleRepository::class)]
#[ORM\Table(name: 'roles')]
class Role
{
    public const ANALYST = 'ROLE_ANALYST';
    public const ADMIN = 'ROLE_ADMIN';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'smallint')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 32, unique: true)]
        public private(set) string $code,
        #[ORM\Column(length: 64)]
        public private(set) string $name,
    ) {
    }
}

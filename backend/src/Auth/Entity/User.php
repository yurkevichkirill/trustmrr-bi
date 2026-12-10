<?php

declare(strict_types=1);

namespace App\Auth\Entity;

use App\Auth\Enum\UserStatus;
use App\Auth\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Пользователь системы (UC-01, UC-02, UC-19). Пароль хранится только BCrypt-хешем. */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\Column(length: 16, enumType: UserStatus::class, options: ['default' => 'ACTIVE'])]
    public private(set) UserStatus $status = UserStatus::Active;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Column(length: 180, unique: true)]
        public private(set) string $email,
        #[ORM\Column(length: 120)]
        public private(set) string $fullName,
        #[ORM\ManyToOne, ORM\JoinColumn(nullable: false)]
        public private(set) Role $role,
        #[ORM\Column(name: 'password_hash', length: 255)]
        private string $passwordHash = '',
    ) {
        $this->email = mb_strtolower($email);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function changePassword(string $hash): void
    {
        $this->passwordHash = $hash;
    }

    public function changeRole(Role $role): void
    {
        $this->role = $role;
    }

    public function block(): void
    {
        $this->status = UserStatus::Blocked;
    }

    public function unblock(): void
    {
        $this->status = UserStatus::Active;
    }

    public function isActive(): bool
    {
        return UserStatus::Active === $this->status;
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function getRoles(): array
    {
        return [$this->role->code];
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function eraseCredentials(): void
    {
    }
}

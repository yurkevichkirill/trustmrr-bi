<?php

declare(strict_types=1);

namespace App\Auth\Command;

use App\Auth\Entity\Role;
use App\Auth\Entity\User;
use App\Auth\Repository\RoleRepository;
use App\Auth\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Создание первого администратора при развёртывании (самостоятельная регистрация даёт только роль аналитика). */
#[AsCommand(name: 'app:user:create-admin', description: 'Создать администратора или повысить существующего пользователя')]
final readonly class CreateAdminCommand
{
    public function __construct(private EntityManagerInterface $em, private UserRepository $users, private RoleRepository $roles,
        private UserPasswordHasherInterface $hasher)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument] string $email, #[Argument] string $password, #[Argument] string $fullName = 'Администратор'): int
    {
        $role = $this->roles->findOneBy(['code' => Role::ADMIN]);
        $user = $this->users->findOneBy(['email' => mb_strtolower($email)]) ?? new User($email, $fullName, $role);
        $user->changeRole($role);
        $user->changePassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();
        $io->success("Администратор $email готов");

        return 0;
    }
}

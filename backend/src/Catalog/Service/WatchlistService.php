<?php

declare(strict_types=1);

namespace App\Catalog\Service;

use App\Auth\Entity\User;
use App\Catalog\Entity\WatchlistItem;
use App\Catalog\Repository\StartupRepository;
use App\Catalog\Repository\WatchlistItemRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Избранное аналитика (UC-13). */
final readonly class WatchlistService
{
    public function __construct(
        private EntityManagerInterface $em,
        private WatchlistItemRepository $items,
        private StartupRepository $startups,
    ) {
    }

    public function save(User $user, string $slug, ?string $note): WatchlistItem
    {
        $startup = $this->startups->findOneBy(['slug' => $slug, 'stealthMode' => false]) ?? throw new NotFoundHttpException('Стартап не найден');
        $item = $this->items->find(['user' => $user, 'startup' => $startup]);
        if (null === $item) {
            $item = new WatchlistItem($user, $startup, $note);
            $this->em->persist($item);
        } else {
            $item->note = $note;
        }
        $this->em->flush();

        return $item;
    }

    public function remove(User $user, string $slug): void
    {
        $startup = $this->startups->findOneBy(['slug' => $slug]) ?? throw new NotFoundHttpException('Стартап не найден');
        $item = $this->items->find(['user' => $user, 'startup' => $startup]) ?? throw new NotFoundHttpException('Стартапа нет в избранном');
        $this->em->remove($item);
        $this->em->flush();
    }
}

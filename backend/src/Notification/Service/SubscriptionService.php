<?php

declare(strict_types=1);

namespace App\Notification\Service;

use App\Anomaly\Repository\AnomalyTypeRepository;
use App\Auth\Entity\User;
use App\Catalog\Repository\CategoryRepository;
use App\Notification\Dto\SubscriptionRequest;
use App\Notification\Entity\NotificationSubscription;
use App\Notification\Repository\NotificationSubscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** CRUD подписок аналитика (UC-14); чужие подписки недоступны (404). */
final readonly class SubscriptionService
{
    public function __construct(
        private EntityManagerInterface $em,
        private NotificationSubscriptionRepository $subscriptions,
        private AnomalyTypeRepository $types,
        private CategoryRepository $categories,
    ) {
    }

    public function create(User $user, SubscriptionRequest $r): NotificationSubscription
    {
        $s = new NotificationSubscription($user, $this->type($r->anomalyType), $this->category($r->category), $r->watchlistOnly, isActive: $r->isActive);
        $this->em->persist($s);
        $this->em->flush();

        return $s;
    }

    public function update(User $user, int $id, SubscriptionRequest $r): NotificationSubscription
    {
        $s = $this->own($user, $id);
        $s->anomalyType = $this->type($r->anomalyType);
        $s->category = $this->category($r->category);
        $s->watchlistOnly = $r->watchlistOnly;
        $s->isActive = $r->isActive;
        $this->em->flush();

        return $s;
    }

    public function delete(User $user, int $id): void
    {
        $this->em->remove($this->own($user, $id));
        $this->em->flush();
    }

    public function own(User $user, int $id): NotificationSubscription
    {
        return $this->subscriptions->findOneBy(['id' => $id, 'user' => $user]) ?? throw new NotFoundHttpException('Подписка не найдена');
    }

    private function type(string $code): \App\Anomaly\Entity\AnomalyType
    {
        return $this->types->findOneBy(['code' => $code]) ?? throw new \InvalidArgumentException('Неизвестный тип аномалии');
    }

    private function category(?string $code): ?\App\Catalog\Entity\Category
    {
        return null === $code || '' === $code ? null
            : ($this->categories->findOneBy(['code' => $code]) ?? throw new \InvalidArgumentException('Неизвестная категория'));
    }
}

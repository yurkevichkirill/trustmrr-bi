<?php

declare(strict_types=1);

namespace App\Anomaly\Service;

use App\Anomaly\Entity\Anomaly;
use App\Auth\Entity\User;
use App\Shared\Metrics\Metrics;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Рассмотрение аномалии аналитиком (UC-11): подтвердить или отклонить с комментарием. */
final readonly class AnomalyReviewService
{
    public function __construct(
        private EntityManagerInterface $em,
        private Metrics $metrics,
        #[Autowire(service: 'monolog.logger.business')] private LoggerInterface $logger,
    ) {
    }

    public function review(int $id, bool $confirm, User $reviewer, ?string $comment): Anomaly
    {
        $a = $this->em->find(Anomaly::class, $id) ?? throw new NotFoundHttpException('Аномалия не найдена');
        $a->review($confirm, $reviewer, $comment);
        $this->em->flush();
        $this->logger->info('Аномалия рассмотрена', ['anomaly_id' => $id, 'decision' => $a->status->value, 'user_id' => $reviewer->id]);
        $this->metrics->businessEvent('anomaly_'.strtolower($a->status->value));

        return $a;
    }
}

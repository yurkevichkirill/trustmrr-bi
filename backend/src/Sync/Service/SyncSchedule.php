<?php

declare(strict_types=1);

namespace App\Sync\Service;

use App\Rates\Message\RefreshRates;
use App\Sync\Message\RequestScheduledSync;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/** Расписание (Symfony Scheduler): курс НБ РБ в 00:15, синхронизация с TrustMRR в 03:00 (UTC). */
#[AsSchedule]
final readonly class SyncSchedule implements ScheduleProviderInterface
{
    public function __construct(private CacheInterface $cache)
    {
    }

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->add(RecurringMessage::cron('15 0 * * *', new RefreshRates()))
            ->add(RecurringMessage::cron('0 3 * * *', new RequestScheduledSync()))
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true);
    }
}

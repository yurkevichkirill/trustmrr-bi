<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Sync\Entity\SyncRun;
use App\Sync\Enum\SyncScope;
use App\Sync\Enum\SyncStatus;
use App\Sync\Enum\SyncTrigger;
use PHPUnit\Framework\TestCase;

/** Жизненный цикл синхронизации: REQUESTED → RUNNING → COMPLETED | PARTIAL | FAILED. */
final class SyncRunTest extends TestCase
{
    public function testLifecycleAndCheckpoint(): void
    {
        $run = new SyncRun(SyncTrigger::Manual, SyncScope::OnSale);
        self::assertSame(SyncStatus::Requested, $run->status);
        $run->start();
        $run->pageDone(1, 10, 3);
        $run->pageDone(2, 7, 2);
        self::assertSame(2, $run->lastPage);
        self::assertSame(17, $run->recordsReceived);
        self::assertSame(5, $run->requestsMade);
        $run->finish(SyncStatus::Completed);
        self::assertSame(SyncStatus::Completed, $run->status);
        self::assertNotNull($run->finishedAt);
    }

    public function testFinishedRunCannotRestart(): void
    {
        $run = new SyncRun(SyncTrigger::Scheduled, SyncScope::OnSale);
        $run->start();
        $run->finish(SyncStatus::Failed, 'ошибка');
        $this->expectException(\LogicException::class);
        $run->start();
    }

    public function testFinishRequiresFinalStatus(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new SyncRun(SyncTrigger::Manual, SyncScope::Full))->finish(SyncStatus::Running);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Anomaly;

use App\Anomaly\Entity\Anomaly;
use App\Anomaly\Enum\AnomalyStatus;
use App\Auth\Entity\Role;
use App\Auth\Entity\User;
use PHPUnit\Framework\TestCase;

/** Жизненный цикл аномалии (UC-11): рассмотреть можно только новую. */
final class AnomalyReviewTest extends TestCase
{
    private function anomaly(): Anomaly
    {
        return (new \ReflectionClass(Anomaly::class))->newInstanceWithoutConstructor();
    }

    private function user(): User
    {
        return new User('a@example.com', 'Аналитик', new Role(Role::ANALYST, 'Аналитик'));
    }

    public function testConfirm(): void
    {
        $a = $this->anomaly();
        $a->review(true, $this->user(), 'проверено');
        self::assertSame(AnomalyStatus::Confirmed, $a->status);
        self::assertSame('проверено', $a->reviewComment);
        self::assertNotNull($a->reviewedAt);
    }

    public function testReject(): void
    {
        $a = $this->anomaly();
        $a->review(false, $this->user(), null);
        self::assertSame(AnomalyStatus::Rejected, $a->status);
    }

    public function testSecondReviewIsForbidden(): void
    {
        $a = $this->anomaly();
        $a->review(true, $this->user(), null);
        $this->expectException(\DomainException::class);
        $a->review(false, $this->user(), null);
    }
}

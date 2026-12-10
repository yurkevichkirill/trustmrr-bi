<?php

declare(strict_types=1);

namespace App\Analytics\Entity;

use App\Analytics\Repository\SegmentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Сегмент k-средних (UC-12): центроид в исходных единицах признаков этапа 1. */
#[ORM\Entity(repositoryClass: SegmentRepository::class, readOnly: true)]
#[ORM\Table(name: 'segments')]
#[ORM\UniqueConstraint(name: 'uq_segments_run_number', columns: ['model_run_id', 'number'])]
class Segment
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: Types::BIGINT)]
    public private(set) ?string $id = null;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) ModelRun $modelRun;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $number;

    #[ORM\Column(length: 64)]
    public private(set) string $label;

    #[ORM\Column]
    public private(set) int $size;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    public private(set) string $centroidRevenueUsd;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    public private(set) string $centroidGrowthPct;

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 4)]
    public private(set) string $centroidMrrShare;

    #[ORM\Column(type: Types::DECIMAL, precision: 6, scale: 2)]
    public private(set) string $centroidAgeYears;
}

<?php

declare(strict_types=1);

namespace App\Analytics\Entity;

use App\Analytics\Repository\SegmentMemberRepository;
use App\Catalog\Entity\Startup;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Принадлежность стартапа сегменту и расстояние до центроида (в стандартизованных единицах). */
#[ORM\Entity(repositoryClass: SegmentMemberRepository::class, readOnly: true)]
#[ORM\Table(name: 'segment_members')]
#[ORM\Index(name: 'idx_segment_members_startup', columns: ['startup_id'])]
class SegmentMember
{
    #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Segment $segment;

    #[ORM\Id, ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Startup $startup;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 4)]
    public private(set) string $distance;
}

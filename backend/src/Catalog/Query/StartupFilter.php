<?php

declare(strict_types=1);

namespace App\Catalog\Query;

use Symfony\Component\Validator\Constraints as Assert;

/** Фильтры, сортировка и пагинация каталога (UC-03). Суммы — в долларах США в месяц. */
final class StartupFilter
{
    public const SORTS = ['revenue', 'price', 'multiple', 'growth', 'name', 'age', 'fairRatio'];

    public function __construct(
        #[Assert\Length(max: 100)] public ?string $q = null,
        #[Assert\Length(max: 64)] public ?string $category = null,
        public ?bool $onSale = null,
        #[Assert\PositiveOrZero] public ?float $minRevenue = null,
        #[Assert\PositiveOrZero] public ?float $maxRevenue = null,
        #[Assert\PositiveOrZero] public ?float $minPrice = null,
        #[Assert\PositiveOrZero] public ?float $maxPrice = null,
        #[Assert\PositiveOrZero] public ?float $minMultiple = null,
        #[Assert\PositiveOrZero] public ?float $maxMultiple = null,
        public ?float $minGrowth = null,
        public ?float $maxGrowth = null,
        #[Assert\Choice(choices: ['B2B', 'B2C'])] public ?string $audience = null,
        public ?bool $mobile = null,
        #[Assert\Choice(choices: self::SORTS)] public string $sort = 'revenue',
        #[Assert\Choice(choices: ['asc', 'desc'])] public string $order = 'desc',
        #[Assert\Positive] public int $page = 1,
        #[Assert\Range(min: 1, max: 100)] public int $size = 20,
    ) {
    }
}

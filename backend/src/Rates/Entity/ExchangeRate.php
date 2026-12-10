<?php

declare(strict_types=1);

namespace App\Rates\Entity;

use App\Rates\Repository\ExchangeRateRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Официальный курс белорусского рубля НБ РБ: rate_byn BYN за scale единиц валюты на дату. */
#[ORM\Entity(repositoryClass: ExchangeRateRepository::class)]
#[ORM\Table(name: 'exchange_rates')]
// Doctrine не поддерживает дату в составе первичного ключа, поэтому ключ суррогатный, а пара (валюта, дата) уникальна
#[ORM\UniqueConstraint(name: 'uq_exchange_rates_currency_date', columns: ['currency_code', 'rate_date'])]
class ExchangeRate
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $fetchedAt;

    public function __construct(
        #[ORM\Column(length: 3, options: ['fixed' => true])]
        public private(set) string $currencyCode,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public private(set) \DateTimeImmutable $rateDate,
        #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 4)]
        public private(set) string $rateByn,
        #[ORM\Column(options: ['default' => 1])]
        public private(set) int $scale = 1,
    ) {
        $this->fetchedAt = new \DateTimeImmutable();
    }

    /** Сумма в BYN для суммы в валюте курса. */
    public function toByn(float $amount): float
    {
        return $amount * (float) $this->rateByn / $this->scale;
    }
}

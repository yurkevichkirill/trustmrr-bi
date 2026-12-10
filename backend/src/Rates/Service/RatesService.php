<?php

declare(strict_types=1);

namespace App\Rates\Service;

use App\Rates\Entity\ExchangeRate;
use App\Rates\Repository\ExchangeRateRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Курс USD для пересчёта цен и выручки в BYN. Курс на дату не меняется, поэтому хранится в БД и
 * повторно не запрашивается. При недоступности API используется последний известный курс.
 */
final readonly class RatesService
{
    public const USD = 'USD';

    public function __construct(
        private NbrbRatesClient $client,
        private ExchangeRateRepository $rates,
        private EntityManagerInterface $em,
        #[Autowire(service: 'monolog.logger.integration')] private LoggerInterface $logger,
    ) {
    }

    /** Курс на дату: из БД, иначе из API НБ РБ; при ошибке API — последний известный. */
    public function ensureRate(\DateTimeImmutable $date, string $currency = self::USD): ?ExchangeRate
    {
        $day = $date->setTime(0, 0);
        $known = $this->rates->latestOnOrBefore($currency, $day);
        if (null !== $known && $known->rateDate == $day) {
            return $known;
        }
        try {
            $r = $this->client->fetch($currency, $day);
        } catch (\Throwable) {
            $this->logger->warning('Используется последний известный курс', ['currency' => $currency, 'date' => $known?->rateDate->format('Y-m-d')]);

            return $known;
        }
        $existing = $this->rates->findOneBy(['currencyCode' => $r['currency'], 'rateDate' => $r['date']]);
        if (null !== $existing) {
            return $existing;
        }
        $rate = new ExchangeRate($r['currency'], $r['date'], $r['rate'], $r['scale']);
        $this->em->persist($rate);
        $this->em->flush();

        return $rate;
    }

    public function latest(string $currency = self::USD): ?ExchangeRate
    {
        return $this->rates->latestOnOrBefore($currency, new \DateTimeImmutable('tomorrow'));
    }
}

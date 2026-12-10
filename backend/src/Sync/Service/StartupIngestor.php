<?php

declare(strict_types=1);

namespace App\Sync\Service;

use App\Catalog\Entity\Category;
use App\Catalog\Entity\Startup;
use App\Catalog\Entity\StartupSnapshot;
use App\Catalog\Entity\Technology;
use App\Catalog\Enum\TargetAudience;
use App\Catalog\Repository\CategoryRepository;
use App\Catalog\Repository\StartupRepository;
use App\Catalog\Repository\StartupSnapshotRepository;
use App\Catalog\Repository\TechnologyRepository;
use App\Sync\Entity\DataQualityFlag;
use App\Sync\Entity\IntegrityRule;
use App\Sync\Entity\SyncRun;
use App\Sync\Repository\IntegrityRuleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Преобразует запись TrustMRR API в стартап и снимок показателей (upsert по slug; один снимок на
 * стартап и синхронизацию) и записывает флаги качества по включённым правилам целостности.
 * Денежные поля API — в долларах, рост — в процентах (проверено при аудите выгрузки).
 */
final class StartupIngestor
{
    /** @var array<string, int> */
    private array $categoryIds = [];
    /** @var array<string, int> */
    private array $technologyIds = [];
    /** @var array<string, int>|null */
    private ?array $enabledRuleIds = null;
    /**
     * Записи текущей страницы, ещё не сохранённые в БД: один slug может встретиться в выгрузке дважды
     * (API отдаёт дубликаты), а findOneBy видит только сохранённые строки.
     *
     * @var array<string, StartupSnapshot>
     */
    private array $pending = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StartupRepository $startups,
        private readonly StartupSnapshotRepository $snapshots,
        private readonly CategoryRepository $categories,
        private readonly TechnologyRepository $technologies,
        private readonly IntegrityRuleRepository $rules,
        private readonly IntegrityChecker $checker,
    ) {
    }

    /**
     * @param array<string, mixed>      $r       запись списка
     * @param array<string, mixed>|null $details карточка (если загружена)
     */
    public function ingest(array $r, ?array $details, SyncRun $run, \DateTimeImmutable $fetchedAt): StartupSnapshot
    {
        $slug = (string) ($r['slug'] ?? throw new \InvalidArgumentException('Запись без slug'));
        $startup = ($this->pending[$slug] ?? null)?->startup ?? $this->startups->findOneBy(['slug' => $slug]) ?? new Startup($slug, (string) ($r['name'] ?? $slug));
        $this->em->persist($startup);
        $this->applyAttributes($startup, $r);
        if (null !== $details) {
            $this->applyDetails($startup, $details, $fetchedAt);
        }

        $snapshot = $this->pending[$slug] ?? (null !== $startup->id ? $this->snapshots->findOneBy(['startup' => $startup, 'syncRun' => $run]) : null)
            ?? new StartupSnapshot($startup, $run, $fetchedAt);
        $this->em->persist($snapshot);
        $this->pending[$slug] = $snapshot;
        $rev = $r['revenue'] ?? [];
        $snapshot->revenueLast30d = self::money($rev['last30Days'] ?? null);
        $snapshot->mrr = self::money($rev['mrr'] ?? null);
        $snapshot->revenueTotal = self::money($rev['total'] ?? null);
        $snapshot->activeSubscriptions = self::int($r['activeSubscriptions'] ?? null);
        $snapshot->askingPrice = self::money($r['askingPrice'] ?? null);
        $snapshot->previousAskingPrice = self::money($r['previousAskingPrice'] ?? null);
        $snapshot->profitMargin30d = self::dec($r['profitMarginLast30Days'] ?? null, 2, 99999);
        $snapshot->growth30d = self::dec($r['growth30d'] ?? null, 4, 99999999);
        $snapshot->growthMrr30d = self::dec($r['growthMRR30d'] ?? null, 4, 99999999);
        $snapshot->visitors30d = self::int($r['visitorsLast30Days'] ?? null);
        $snapshot->googleImpressions30d = self::int($r['googleSearchImpressionsLast30Days'] ?? null);
        $snapshot->onSale = true === ($r['onSale'] ?? false);
        $snapshot->listingTier = self::str($r['listingTier'] ?? null, 32);
        $snapshot->offerCount = self::int($r['offerCount'] ?? null);
        $snapshot->pageviewCount = self::int($r['pageviewCount'] ?? null);
        $snapshot->rank = self::int($r['rank'] ?? null);
        if (null !== $details) {
            $dr = self::int($details['domainRating'] ?? null);
            $snapshot->domainRating = null !== $dr ? max(0, min(100, $dr)) : null;
            $snapshot->xFollowerCount = self::int($details['xFollowerCount'] ?? null);
        }

        // значения списка приоритетнее (они же записаны в снимок); карточка лишь дополняет поля
        $this->flag($snapshot, $this->checker->check(null !== $details ? $r + $details : $r, $fetchedAt));

        return $snapshot;
    }

    /** @param array<string, mixed> $r */
    private function applyAttributes(Startup $s, array $r): void
    {
        $s->name = self::str($r['name'] ?? null, 255) ?? $s->slug;
        $s->description = self::str($r['description'] ?? null, 10000);
        $s->category = $this->category(self::str($r['category'] ?? null, 128));
        $s->countryCode = \is_string($r['country'] ?? null) && 2 === \strlen($r['country']) ? strtoupper($r['country']) : null;
        $s->foundedDate = self::date($r['foundedDate'] ?? null);
        $s->targetAudience = TargetAudience::tryFrom(strtoupper((string) ($r['targetAudience'] ?? '')));
        $s->paymentProvider = self::str($r['paymentProvider'] ?? null, 32);
        $s->isMobileApp = true === ($r['isMobileApp'] ?? false);
        $s->stealthMode = true === ($r['stealthMode'] ?? false);
        $s->url = self::str($r['url'] ?? null, 512);
        $s->xHandle = self::str($r['xHandle'] ?? null, 64);
        $s->firstListedForSaleAt = self::date($r['firstListedForSaleAt'] ?? null);
        $s->updatedAt = new \DateTimeImmutable();
    }

    /** @param array<string, mixed> $d */
    private function applyDetails(Startup $s, array $d, \DateTimeImmutable $fetchedAt): void
    {
        $insights = \is_array($d['startupInsights'] ?? null) ? $d['startupInsights'] : [];
        $s->teamSize = self::str($insights['teamSize'] ?? null, 16);
        $s->fundingStatus = self::str($insights['fundingStatus'] ?? null, 32);
        $s->pricingModel = self::str($insights['pricingModel'] ?? null, 2000);
        $s->businessType = self::str($insights['businessType'] ?? null, 32);
        $s->isMerchantOfRecord = \is_bool($d['isMerchantOfRecord'] ?? null) ? $d['isMerchantOfRecord'] : null;
        $techs = [];
        foreach ((array) ($d['techStack'] ?? []) as $t) {
            if (\is_array($t) && \is_string($t['slug'] ?? null) && '' !== $t['slug']) {
                $techs[$t['slug']] = $this->technology(mb_substr($t['slug'], 0, 64));
            }
        }
        $s->replaceTechnologies(array_values($techs));
        $s->detailsFetchedAt = $fetchedAt;
    }

    /** @param list<string> $codes */
    private function flag(StartupSnapshot $snapshot, array $codes): void
    {
        $this->enabledRuleIds ??= array_column(array_map(
            static fn (IntegrityRule $r) => ['code' => $r->code, 'id' => $r->id],
            $this->rules->findBy(['isEnabled' => true]),
        ), 'id', 'code');
        if (null !== $snapshot->id) {
            $this->em->createQuery('DELETE FROM '.DataQualityFlag::class.' f WHERE f.snapshot = :s')->setParameter('s', $snapshot)->execute();
        }
        // повторная запись того же slug на странице: флаги пересчитываются, прежние (ещё не сохранённые) снимаются
        foreach ($this->em->getUnitOfWork()->getScheduledEntityInsertions() as $e) {
            if ($e instanceof DataQualityFlag && $e->snapshot === $snapshot) {
                $this->em->detach($e);
            }
        }
        foreach ($codes as $code) {
            if (isset($this->enabledRuleIds[$code])) {
                $this->em->persist(new DataQualityFlag($snapshot, $this->em->getReference(IntegrityRule::class, $this->enabledRuleIds[$code])));
            }
        }
    }

    private function category(?string $name): ?Category
    {
        if (null === $name || '' === $name) {
            return null;
        }
        $code = strtolower((string) (new AsciiSlugger())->slug($name));
        if (!isset($this->categoryIds[$code])) {
            $c = $this->categories->findOneBy(['code' => $code]);
            if (null === $c) {
                $c = new Category($code, $name);
                $this->em->persist($c);
                $this->em->flush();
            }
            $this->categoryIds[$code] = $c->id;
        }

        return $this->em->getReference(Category::class, $this->categoryIds[$code]);
    }

    private function technology(string $name): Technology
    {
        if (!isset($this->technologyIds[$name])) {
            $t = $this->technologies->findOneBy(['name' => $name]);
            if (null === $t) {
                $t = new Technology($name);
                $this->em->persist($t);
                $this->em->flush();
            }
            $this->technologyIds[$name] = $t->id;
        }

        return $this->em->getReference(Technology::class, $this->technologyIds[$name]);
    }

    /** Сброс кэшей ссылок (после EntityManager::clear() при постраничной загрузке они остаются валидными). */
    public function reset(): void
    {
        $this->enabledRuleIds = null;
        $this->pending = [];
    }

    private static function money(mixed $v): ?string
    {
        return is_numeric($v) ? number_format(max(-1e11, min(1e11, (float) $v)), 2, '.', '') : null;
    }

    private static function dec(mixed $v, int $scale, float $limit): ?string
    {
        return is_numeric($v) && is_finite((float) $v) ? number_format(max(-$limit, min($limit, (float) $v)), $scale, '.', '') : null;
    }

    private static function int(mixed $v): ?int
    {
        return is_numeric($v) ? (int) min(2147483647, max(-2147483648, round((float) $v))) : null; // INTEGER PostgreSQL
    }

    private static function str(mixed $v, int $max): ?string
    {
        return \is_string($v) && '' !== trim($v) ? mb_substr(trim($v), 0, $max) : null;
    }

    private static function date(mixed $v): ?\DateTimeImmutable
    {
        try {
            return \is_string($v) && '' !== $v ? new \DateTimeImmutable($v) : null;
        } catch (\Exception) {
            return null;
        }
    }
}

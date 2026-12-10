<?php

declare(strict_types=1);

namespace App\Sync\Command;

use App\Sync\Entity\SyncRun;
use App\Sync\Enum\SyncScope;
use App\Sync\Enum\SyncTrigger;
use App\Sync\Service\SyncService;
use App\Sync\Source\JsonlFileSource;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Импорт снимка из файлов выгрузки TrustMRR API (scripts/trustmrr_export.py) через тот же конвейер,
 * что и синхронизация: снимки, флаги качества, курс НБ РБ, событие trustmrr.sync.completed.
 */
#[AsCommand(name: 'app:sync:import', description: 'Импорт снимка TrustMRR из файлов JSONL')]
final readonly class ImportSnapshotCommand
{
    public function __construct(private EntityManagerInterface $em, private SyncService $sync)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Файл списка стартапов (JSONL)')] string $list,
        #[Option('Файл карточек (JSONL)')] ?string $details = null,
        #[Option('Только листинги на продаже')] bool $onSale = false,
    ): int {
        $run = new SyncRun(SyncTrigger::Manual, $onSale ? SyncScope::OnSale : SyncScope::Full);
        $this->em->persist($run);
        $this->em->flush();
        $run = $this->sync->run((int) $run->id, new JsonlFileSource($list, $details));
        $io->success(sprintf('Синхронизация %d: %s, записей %d', $run->id, $run->status->value, $run->recordsReceived));

        return 0;
    }
}

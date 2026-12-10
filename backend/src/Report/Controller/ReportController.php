<?php

declare(strict_types=1);

namespace App\Report\Controller;

use App\Report\Service\ReportExporter;
use App\Shared\Http\ApiController;
use App\Shared\Metrics\Metrics;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ANALYST')]
#[OA\Tag(name: 'Отчёты')]
final class ReportController extends ApiController
{
    /** UC-15: выгрузка отчёта в CSV или XLSX. */
    #[Route('/api/reports/{type}/export', methods: ['GET'], requirements: ['type' => 'market|trends|compare'])]
    public function export(string $type, ReportExporter $exporter, Metrics $metrics,
        #[Autowire(service: 'monolog.logger.business')] LoggerInterface $logger,
        #[MapQueryParameter] string $format = 'xlsx', #[MapQueryParameter] ?string $groupBy = null, #[MapQueryParameter] ?string $metric = null,
    ): Response {
        if (!\in_array($format, ['csv', 'xlsx'], true)) {
            throw new \InvalidArgumentException('format: csv или xlsx');
        }
        $tables = $exporter->tables($type, array_filter(['groupBy' => $groupBy, 'metric' => $metric]));
        $body = 'csv' === $format ? $exporter->csv($tables) : $exporter->xlsx($tables);
        $file = sprintf('trustmrr-%s-%s.%s', $type, date('Y-m-d'), $format);
        $logger->info('Экспорт отчёта', ['type' => $type, 'format' => $format, 'user' => $this->getUser()?->getUserIdentifier()]);
        $metrics->businessEvent('report_exported');

        $response = new Response($body, 200, [
            'Content-Type' => 'csv' === $format ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file));

        return $response;
    }
}

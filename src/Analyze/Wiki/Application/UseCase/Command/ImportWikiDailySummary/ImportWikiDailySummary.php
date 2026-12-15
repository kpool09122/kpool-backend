<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary;

use Source\Analyze\Shared\Domain\Exception\MetricDefinitionMismatchException;
use Source\Analyze\Wiki\Application\Exception\IncompleteDailyMetricsException;
use Source\Analyze\Wiki\Application\Exception\MetricsFetchFailedException;
use Source\Analyze\Wiki\Application\Service\DailyMetricsFetchServiceInterface;
use Source\Analyze\Wiki\Application\Service\DailyTrafficFetchServiceInterface;
use Source\Analyze\Wiki\Domain\Exception\InvalidDailySummaryException;
use Source\Analyze\Wiki\Domain\Factory\WikiDailySummaryFactoryInterface;
use Source\Analyze\Wiki\Domain\Factory\WikiDailyTrafficReportFactoryInterface;
use Source\Analyze\Wiki\Domain\Repository\WikiDailySummaryRepositoryInterface;
use Source\Analyze\Wiki\Domain\Repository\WikiDailyTrafficReportRepositoryInterface;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;

readonly class ImportWikiDailySummary implements ImportWikiDailySummaryInterface
{
    public function __construct(
        private WikiDailySummaryRepositoryInterface $wikiDailySummaryRepository,
        private WikiDailySummaryFactoryInterface $wikiDailySummaryFactory,
        private DailyMetricsFetchServiceInterface $dailyMetricsFetchService,
        private DailyTrafficFetchServiceInterface $dailyTrafficFetchService,
        private WikiDailyTrafficReportRepositoryInterface $wikiDailyTrafficReportRepository,
        private WikiDailyTrafficReportFactoryInterface $wikiDailyTrafficReportFactory,
    ) {
    }

    /**
     * @throws InvalidDailySummaryException
     * @throws MetricDefinitionMismatchException
     */
    public function process(ImportWikiDailySummaryInputPort $input, ImportWikiDailySummaryOutputPort $output): void
    {
        $day = $input->day();
        $now = $input->now();
        $maxPages = $input->maxPages();

        try {
            $summaryDataset = $this->dailyMetricsFetchService->fetchSummary($day, $now, $maxPages);
        } catch (IncompleteDailyMetricsException|MetricsFetchFailedException|InvalidDailySummaryException|MetricDefinitionMismatchException $exception) {
            $summaryDataset = null;
            $output->recordSummaryFailure($exception);
        }

        if ($summaryDataset !== null) {
            $summaryCount = 0;
            foreach ($this->wikiDailySummaryRepository->findAllByDay($day) as $summary) {
                $data = $summaryDataset->removeFor($summary) ?? $summaryDataset->zeroFor($summary);
                $summary->replaceAnalysis($data->views(), $data->viewers(), $data->engagementTime(), $data->submissions(), $data->publications());
                $summary->correctTranslationSet($data->translationSetIdentifier());
                $summary->replaceRegions($summaryDataset->regionsFor($summary));
                $this->wikiDailySummaryRepository->save($summary);
                $summaryCount++;
            }
            foreach ($summaryDataset->remaining() as $data) {
                $summary = $this->wikiDailySummaryFactory->create(
                    $data->wikiIdentifier(),
                    $data->translationSetIdentifier(),
                    $data->language(),
                    $data->country(),
                    $data->views(),
                    $data->viewers(),
                    $data->engagementTime(),
                    $data->submissions(),
                    $data->publications(),
                );
                $summary->replaceRegions($summaryDataset->regionsFor($summary));
                $this->wikiDailySummaryRepository->save($summary);
                $summaryCount++;
            }
            $output->setSummaryCount($summaryCount);
        }

        // Fetch both directions before filling zeros, since a Wiki may appear in only one direction.
        $trafficToSave = [];
        $knownWikis = [];
        foreach (WikiTrafficDirection::cases() as $direction) {
            $report = $this->wikiDailyTrafficReportRepository->find($day, $direction);
            $previous = $report?->lastConfirmed();
            foreach ($previous->traffic ?? [] as $row) {
                $knownWikis[(string) $row->wikiIdentifier] = $row->wikiIdentifier;
            }

            try {
                $traffic = $this->dailyTrafficFetchService->fetch($day, $now, $maxPages, $direction);
            } catch (IncompleteDailyMetricsException $exception) {
                $output->recordTrafficFailure($direction, $exception);

                continue;
            }
            $report ??= $this->wikiDailyTrafficReportFactory->create($day, $direction);
            if ($traffic === []) {
                $report->markUnmeasured();
                $this->wikiDailyTrafficReportRepository->save($report);

                continue;
            }

            foreach ($traffic as $row) {
                $knownWikis[(string) $row->wikiIdentifier] = $row->wikiIdentifier;
            }
            $trafficToSave[] = [$report, $direction, $traffic];
        }

        if ($trafficToSave === []) {
            return;
        }
        foreach ($this->wikiDailySummaryRepository->findAllByDay($day) as $summary) {
            $wikiIdentifier = $summary->wikiIdentifier();
            $knownWikis[(string) $wikiIdentifier] = $wikiIdentifier;
        }

        foreach ($trafficToSave as [$report, $direction, $traffic]) {
            $wikisWithoutTraffic = $knownWikis;
            foreach ($traffic as $row) {
                unset($wikisWithoutTraffic[(string) $row->wikiIdentifier]);
            }
            foreach ($wikisWithoutTraffic as $wikiIdentifier) {
                $traffic[] = new WikiDailyTraffic($wikiIdentifier, []);
            }
            $report->recordSnapshot(new WikiDailyTrafficSnapshot($day, $direction, $now, $traffic));
            $this->wikiDailyTrafficReportRepository->save($report);
        }
    }
}

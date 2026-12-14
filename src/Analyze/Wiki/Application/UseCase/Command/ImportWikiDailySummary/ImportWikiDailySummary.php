<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Application\UseCase\Command\ImportWikiDailySummary;

use Source\Analyze\Shared\Domain\Exception\MetricDefinitionMismatchException;
use Source\Analyze\Wiki\Application\Exception\IncompleteDailyMetricsException;
use Source\Analyze\Wiki\Application\Exception\MetricsFetchFailedException;
use Source\Analyze\Wiki\Application\Service\DailyMetricsFetchServiceInterface;
use Source\Analyze\Wiki\Application\Service\DailyTrafficFetchServiceInterface;
use Source\Analyze\Wiki\Domain\Exception\InvalidDailySummaryException;
use Source\Analyze\Wiki\Domain\Factory\WikiDailyCollectionFactoryInterface;
use Source\Analyze\Wiki\Domain\Factory\WikiDailySummaryFactoryInterface;
use Source\Analyze\Wiki\Domain\Repository\WikiDailyCollectionRepositoryInterface;
use Source\Analyze\Wiki\Domain\Repository\WikiDailySummaryRepositoryInterface;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyDataset;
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
        private WikiDailyCollectionRepositoryInterface $wikiDailyCollectionRepository,
        private WikiDailyCollectionFactoryInterface $wikiDailyCollectionFactory,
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

        $summaryCollection = $this->wikiDailyCollectionRepository->find($day, WikiDailyDataset::Summary)
            ?? $this->wikiDailyCollectionFactory->create($day, WikiDailyDataset::Summary);

        try {
            $summaryDataset = $this->dailyMetricsFetchService->fetchSummary($day, $now, $maxPages);
        } catch (IncompleteDailyMetricsException|MetricsFetchFailedException|InvalidDailySummaryException|MetricDefinitionMismatchException $exception) {
            $summaryDataset = null;
            $summaryCollection->markMissing();
            $output->recordMissing(WikiDailyDataset::Summary, $exception);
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
            $summaryCollection->recordSummary($now);
        }
        $this->wikiDailyCollectionRepository->save($summaryCollection);

        // Fetch both directions before filling zeros, since a Wiki may appear in only one direction.
        $trafficToSave = [];
        $knownWikis = [];
        foreach (WikiTrafficDirection::cases() as $direction) {
            $dataset = WikiDailyDataset::from($direction->value);
            $collection = $this->wikiDailyCollectionRepository->find($day, $dataset)
                ?? $this->wikiDailyCollectionFactory->create($day, $dataset);
            $previous = $collection->lastConfirmed();
            foreach ($previous->traffic ?? [] as $row) {
                $knownWikis[(string) $row->wikiIdentifier] = $row->wikiIdentifier;
            }

            try {
                $traffic = $this->dailyTrafficFetchService->fetch($day, $now, $maxPages, $direction);
            } catch (IncompleteDailyMetricsException $exception) {
                $collection->markMissing();
                $this->wikiDailyCollectionRepository->save($collection);
                $output->recordMissing($dataset, $exception);

                continue;
            }
            if ($traffic === []) {
                $collection->markUnmeasured();
                $this->wikiDailyCollectionRepository->save($collection);

                continue;
            }

            foreach ($traffic as $row) {
                $knownWikis[(string) $row->wikiIdentifier] = $row->wikiIdentifier;
            }
            $trafficToSave[] = [$collection, $direction, $traffic];
        }

        if ($trafficToSave === []) {
            return;
        }
        foreach ($this->wikiDailySummaryRepository->findAllByDay($day) as $summary) {
            $wikiIdentifier = $summary->wikiIdentifier();
            $knownWikis[(string) $wikiIdentifier] = $wikiIdentifier;
        }

        foreach ($trafficToSave as [$collection, $direction, $traffic]) {
            $wikisWithoutTraffic = $knownWikis;
            foreach ($traffic as $row) {
                unset($wikisWithoutTraffic[(string) $row->wikiIdentifier]);
            }
            foreach ($wikisWithoutTraffic as $wikiIdentifier) {
                $traffic[] = new WikiDailyTraffic($wikiIdentifier, []);
            }
            $collection->recordTraffic(new WikiDailyTrafficSnapshot($day, $direction, $now, $traffic));
            $this->wikiDailyCollectionRepository->save($collection);
        }
    }
}

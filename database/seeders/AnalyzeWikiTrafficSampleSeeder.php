<?php

declare(strict_types=1);

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Domain\Factory\WikiDailyTrafficReportFactoryInterface;
use Source\Analyze\Wiki\Domain\Repository\WikiDailyTrafficReportRepositoryInterface;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTraffic;
use Source\Analyze\Wiki\Domain\ValueObject\WikiDailyTrafficSnapshot;
use Source\Analyze\Wiki\Domain\ValueObject\WikiTrafficDirection;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

class AnalyzeWikiTrafficSampleSeeder extends Seeder
{
    private const string EDITOR_ID = '01965bb2-bcc9-7c6f-8b90-89f7f217fa03';

    private const array TOPICS = [
        'stage' => ['ja' => '流入分析サンプル・ステージ', 'en' => 'Traffic Sample Stage', 'ko' => '유입 분석 샘플 스테이지'],
        'studio' => ['ja' => '流入分析サンプル・スタジオ', 'en' => 'Traffic Sample Studio', 'ko' => '유입 분석 샘플 스튜디오'],
    ];

    // Cover the largest permitted reporting period, including leap years.
    private const int SAMPLE_DAYS = 184;
    private const int ZERO_DAY_OFFSET = 28;
    private const int SAMPLED_DAY_OFFSET = 29;
    private const int UNCOLLECTED_DAY_OFFSET = 30;

    public function run(
        WikiDailyTrafficReportFactoryInterface $wikiDailyTrafficReportFactory,
        WikiDailyTrafficReportRepositoryInterface $wikiDailyTrafficReportRepository,
    ): void {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        if (! DB::table('account_principals')->where('id', self::EDITOR_ID)->exists()) {
            $this->call(AnalyzeSampleSeeder::class);
        }

        $end = CarbonImmutable::today('UTC')->subDays(3);
        $start = $end->subDays(self::SAMPLE_DAYS - 1);
        [$created, $momoRows] = DB::transaction(function () use ($wikiDailyTrafficReportFactory, $wikiDailyTrafficReportRepository, $start, $end): array {
            $wikiPairs = $this->seedWikis($start);
            $created = 0;
            for ($offset = 0; $offset < self::SAMPLE_DAYS; $offset++) {
                $date = $end->subDays($offset);
                $day = new UtcDate($date->toDateString());
                foreach (WikiTrafficDirection::cases() as $direction) {
                    if ($wikiDailyTrafficReportRepository->find($day, $direction) !== null) {
                        continue;
                    }

                    $report = $wikiDailyTrafficReportFactory->create($day, $direction);
                    if ($offset !== self::UNCOLLECTED_DAY_OFFSET) {
                        $report->recordSnapshot(new WikiDailyTrafficSnapshot(
                            $day,
                            $direction,
                            $date->addDays(3),
                            $this->traffic($wikiPairs, $direction, $offset),
                        ));
                    }
                    $wikiDailyTrafficReportRepository->save($report);
                    $created++;
                }
            }

            return [$created, $this->seedMomoTraffic($wikiPairs['ko']['stage'])];
        });

        $zero = $end->subDays(self::ZERO_DAY_OFFSET)->toDateString();
        $sampled = $end->subDays(self::SAMPLED_DAY_OFFSET)->toDateString();
        $uncollected = $end->subDays(self::UNCOLLECTED_DAY_OFFSET)->toDateString();
        $this->command?->info("Wiki traffic samples: {$start->toDateString()} through {$end->toDateString()} (UTC), {$created} new reports.");
        $this->command?->info("Korean Momo Wiki: {$momoRows} new traffic rows.");
        $this->command?->info("Sample dates (UTC): measured zero {$zero}, sampled {$sampled}, not collected {$uncollected}.");
    }

    /** @return array<string, array{stage: string, studio: string}> */
    private function seedWikis(CarbonImmutable $publishedAt): array
    {
        $pairs = [];
        foreach (['ja', 'en', 'ko'] as $languageIndex => $language) {
            $pairs[$language] = [
                'stage' => $this->seedWiki('stage', $language, 1, $languageIndex, $publishedAt),
                'studio' => $this->seedWiki('studio', $language, 2, $languageIndex, $publishedAt),
            ];
        }

        return $pairs;
    }

    /** @param 'stage'|'studio' $topic */
    private function seedWiki(string $topic, string $language, int $topicNumber, int $languageIndex, CarbonImmutable $publishedAt): string
    {
        $id = $this->wikiSampleIdentifier($topicNumber * 10 + $languageIndex);
        DB::table('wikis')->insertOrIgnore([
            'id' => $id,
            'translation_set_identifier' => $this->wikiSampleIdentifier($topicNumber),
            'language' => $language,
            'resource_type' => 'group',
            'slug' => "gr-traffic-sample-{$topic}",
            'sections' => '[]',
            'version' => 1,
            'editor_id' => self::EDITOR_ID,
            'published_at' => $publishedAt,
            'created_at' => $publishedAt,
            'updated_at' => $publishedAt,
        ]);
        $name = self::TOPICS[$topic][$language];
        DB::table('wiki_group_basics')->insertOrIgnore([
            'wiki_id' => $id,
            'name' => $name,
            'normalized_name' => mb_strtolower($name),
            'group_type' => 'girl_group',
            'status' => 'active',
            'fandom_name' => '',
            'official_colors' => '[]',
            'emoji' => '',
            'representative_symbol' => '',
            'created_at' => $publishedAt,
            'updated_at' => $publishedAt,
        ]);

        return $id;
    }

    private function wikiSampleIdentifier(int $sequence): string
    {
        return sprintf('01970000-7140-7000-8000-%012d', $sequence);
    }

    private function seedMomoTraffic(string $sampleWikiIdentifier): int
    {
        $momoIdentifier = DB::table('wikis')->where('slug', 'tl-momo')->where('language', 'ko')->value('id');
        if ($momoIdentifier === null) {
            return 0;
        }

        // The Korean stage fixture identifies reports with sample data. Keep existing Momo rows.
        $samples = DB::table('analyze_wiki_daily_traffic')
            ->where('wiki_identifier', $sampleWikiIdentifier)
            ->select('report_id')
            ->selectRaw('cast(? as uuid) as wiki_identifier', [$momoIdentifier])
            ->addSelect('total', 'breakdown', 'quality', 'status');

        return DB::table('analyze_wiki_daily_traffic')->insertOrIgnoreUsing(
            ['report_id', 'wiki_identifier', 'total', 'breakdown', 'quality', 'status'],
            $samples,
        );
    }

    /**
     * @param array<string, array{stage: string, studio: string}> $wikiPairs
     * @return list<WikiDailyTraffic>
     */
    private function traffic(array $wikiPairs, WikiTrafficDirection $direction, int $offset): array
    {
        if ($offset === self::ZERO_DAY_OFFSET) {
            return [];
        }

        $quality = $offset === self::SAMPLED_DAY_OFFSET ? ['sampled'] : [];
        $rows = [];
        foreach (array_values($wikiPairs) as $languageIndex => $pair) {
            $dailyVariation = $offset % 7 + $languageIndex;
            $rows[] = new WikiDailyTraffic(new WikiIdentifier($pair['stage']), $this->breakdown($direction, $pair['studio'], 2, $dailyVariation), $quality);
            $rows[] = new WikiDailyTraffic(new WikiIdentifier($pair['studio']), $this->breakdown($direction, $pair['stage'], 1, $dailyVariation), $quality);
        }

        return $rows;
    }

    /** @return list<array{category: string, counterpart: string, count: int}> */
    private function breakdown(WikiTrafficDirection $direction, string $otherWiki, int $weight, int $dailyVariation): array
    {
        return match ($direction) {
            WikiTrafficDirection::Inbound => [
                ['category' => 'wiki', 'counterpart' => $otherWiki, 'count' => 18 * $weight + $dailyVariation],
                ['category' => 'wiki', 'counterpart' => 'unknown', 'count' => $weight],
                ['category' => 'search_google', 'counterpart' => '', 'count' => 35 * $weight + $dailyVariation],
                ['category' => 'social_x', 'counterpart' => '', 'count' => 9 * $weight],
                ['category' => 'ai_chatgpt', 'counterpart' => '', 'count' => 4 * $weight],
                ['category' => 'external_other', 'counterpart' => 'example.org', 'count' => 7 * $weight],
                ['category' => 'direct_unknown', 'counterpart' => '', 'count' => 15 * $weight],
            ],
            WikiTrafficDirection::Outbound => [
                ['category' => 'wiki', 'counterpart' => $otherWiki, 'count' => 10 * $weight + $dailyVariation],
                ['category' => 'internal_other', 'counterpart' => '', 'count' => 5 * $weight],
                ['category' => 'social_instagram', 'counterpart' => '', 'count' => 8 * $weight],
                ['category' => 'external_other', 'counterpart' => 'example.net', 'count' => 4 * $weight],
                ['category' => 'external_other', 'counterpart' => 'example.org', 'count' => 2 * $weight],
            ],
        };
    }
}

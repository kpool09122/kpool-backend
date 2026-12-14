<?php

declare(strict_types=1);

namespace Tests\Analyze\Wiki\Domain\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Analyze\Wiki\Domain\Service\TrafficClassifier;

class TrafficClassifierTest extends TestCase
{
    #[DataProvider('sources')]
    public function testInboundClassification(string $referrer, string $utm, string $category): void
    {
        $classifier = new TrafficClassifier('https://k-pool.com');
        self::assertSame($category, $classifier->inbound($referrer, '', $utm, 'referral')->category);
    }

    /** @return list<array{string, string, string}> */
    public static function sources(): array
    {
        return [
            ['https://k-pool.com/ja/wiki/group-slug', 'google', 'wiki'],
            ['https://k-pool.com/search', 'chatgpt', 'internal_other'],
            ['https://www.google.co.jp/search', '', 'search_google'],
            ['https://search.yahoo.co.jp/search', '', 'search_yahoo'],
            ['https://www.bing.com/search', '', 'search_bing'],
            ['https://duckduckgo.com/', '', 'search_other'],
            ['https://t.co/x', '', 'social_x'],
            ['https://l.instagram.com/', '', 'social_instagram'],
            ['https://vm.tiktok.com/', '', 'social_tiktok'],
            ['https://m.facebook.com/', '', 'social_other'],
            ['https://chat.openai.com/', '', 'ai_chatgpt'],
            ['https://gemini.google.com/', '', 'ai_gemini'],
            ['https://claude.ai/', '', 'ai_claude'],
            ['https://www.perplexity.ai/', '', 'ai_other'],
            ['https://copilot.com/', '', 'ai_other'],
            ['https://www.threads.com/', '', 'social_other'],
            ['https://bard.google.com/', '', 'ai_gemini'],
            ['https://youtu.be/abc', '', 'social_other'],
            ['https://example.org/', '', 'external_other'],
            ['', '', 'direct_unknown'],
            ['https://google.com.evil.org/', '', 'external_other'],
            ['https://notgoogle.com/', '', 'external_other'],
            ['https://example.org/', 'chatgpt', 'ai_chatgpt'],
            ['https://example.org/', 'arbitrary', 'external_other'],
            ['https://www.google.com/search', '', 'search_google'],
        ];
    }

    public function testInternalHostFallbackNeverReusesEntryCampaign(): void
    {
        $classifier = new TrafficClassifier('https://k-pool.com');
        self::assertSame('internal_other', $classifier->inbound('', '', 'google', 'organic', 'k-pool.com')->category);
        $id = '69200000-0000-7000-8000-000000000001';
        $bucket = $classifier->inbound('', $id, 'google', 'organic', 'k-pool.com');
        self::assertSame('wiki', $bucket->category);
        self::assertSame($id, $bucket->counterpart);
    }

    public function testAllowedSourceDoesNotRequireOptionalMedium(): void
    {
        $classifier = new TrafficClassifier('https://k-pool.com');
        self::assertSame('ai_chatgpt', $classifier->inbound('https://example.org/', '', 'chatgpt', '')->category);
        self::assertSame('ai_chatgpt', $classifier->inbound('', '', 'chatgpt', '(not set)')->category);
    }

    public function testOutboundRejectsNonPageUrlsAndKeepsWikiUnknownSeparate(): void
    {
        $classifier = new TrafficClassifier('https://k-pool.com');
        foreach (['#anchor', '#', 'javascript:alert(1)', 'mailto:a@example.org', '/path#anchor'] as $path) {
            self::assertNull($classifier->outbound('external', $path, 'example.org', ''));
        }
        $wiki = $classifier->outbound('wiki', '/ja/wiki/slug', '', 'slug');
        self::assertNotNull($wiki);
        self::assertSame('wiki', $wiki->category);
        self::assertSame('', $wiki->counterpart);
        $external = $classifier->outbound('external', '/path', 'EXAMPLE.ORG.', '');
        self::assertNotNull($external);
        self::assertSame('example.org', $external->counterpart);
    }

    public function testHttpPathnameMayBeginWithTwoSlashesWithoutChangingSeparateHost(): void
    {
        $classifier = new TrafficClassifier('https://k-pool.com');
        $bucket = $classifier->outbound('external', '//other.example/article', 'example.org', '');
        self::assertNotNull($bucket);
        self::assertSame('external_other', $bucket->category);
        self::assertSame('example.org', $bucket->counterpart);
    }

    public function testOnlyProvidedValidIdentifiersResolveWikiDetails(): void
    {
        $classifier = new TrafficClassifier('https://k-pool.com');
        self::assertSame('', $classifier->inbound('https://k-pool.com/ja/wiki/not-a-uuid', '', '', '')->counterpart);
        $id = '69200000-0000-7000-8000-000000000001';
        self::assertSame($id, $classifier->inbound('https://k-pool.com/ja/wiki/not-a-uuid', $id, '', '')->counterpart);
        self::assertSame('external_other', $classifier->inbound('https://k-pool.com.evil.org/ja/wiki/slug', $id, '', '')->category);
    }
}

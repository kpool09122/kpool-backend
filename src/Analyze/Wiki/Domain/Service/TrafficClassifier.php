<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\Service;

use InvalidArgumentException;
use Source\Analyze\Wiki\Domain\ValueObject\TrafficBucket;

final readonly class TrafficClassifier
{
    public const string VERSION = '1';

    // Closed source vocabulary from frontend PR #743 (schema v2), not arbitrary campaigns:
    // https://github.com/kpool09122/kpool-frontend/pull/743
    private const array SOURCES = ['google' => 'search_google', 'yahoo' => 'search_yahoo', 'bing' => 'search_bing', 'x' => 'social_x', 'twitter' => 'social_x', 'instagram' => 'social_instagram', 'tiktok' => 'social_tiktok', 'facebook' => 'social_other', 'youtube' => 'social_other', 'chatgpt' => 'ai_chatgpt', 'gemini' => 'ai_gemini', 'claude' => 'ai_claude', 'perplexity' => 'ai_other', 'copilot' => 'ai_other'];
    private const array MEDIUMS = ['organic', 'social', 'referral', 'ai', 'cpc', 'email'];

    // Search/social alias provenance: the source-category list linked by Google's channel documentation:
    // https://support.google.com/analytics/answer/9756891?hl=en#list
    // https://storage.googleapis.com/support-kms-prod/qn1xhBu8MVcZPIZ2WZMNdI40FtZXFPGYxj2K
    // This is our closed, versioned subset, not GA's session-channel classifier (video is social here).
    // AI product/redirect identities: https://help.openai.com/en/articles/9260256-chatgpt-capabilities-overview
    // https://gemini.google.com/ https://claude.ai/ https://www.perplexity.ai/ https://copilot.microsoft.com/
    // t.co is X's mandatory link wrapper: https://help.x.com/en/using-x/url-shortener
    // Observed permanent/product redirects: chat.openai.com -> chatgpt.com, bard.google.com -> gemini.google.com,
    // copilot.microsoft.com -> copilot.com, threads.net -> www.threads.com, youtu.be -> www.youtube.com.
    // Additional product identities: https://search.brave.com/ https://bsky.app/
    // l.instagram.com / l.facebook.com are referral wrappers, not separate services.
    // Match AI-specific hosts before Google/Bing: a Google search URL does NOT prove an AI answer.
    private const array HOSTS = [
        'gemini.google.com' => 'ai_gemini', 'bard.google.com' => 'ai_gemini',
        'chatgpt.com' => 'ai_chatgpt', 'chat.openai.com' => 'ai_chatgpt',
        'claude.ai' => 'ai_claude', 'perplexity.ai' => 'ai_other', 'copilot.microsoft.com' => 'ai_other', 'copilot.com' => 'ai_other',
        'google.com' => 'search_google', 'google.co.jp' => 'search_google', 'google.co.uk' => 'search_google', 'google.de' => 'search_google', 'google.fr' => 'search_google', 'google.co.kr' => 'search_google',
        'yahoo.com' => 'search_yahoo', 'yahoo.co.jp' => 'search_yahoo', 'bing.com' => 'search_bing',
        'duckduckgo.com' => 'search_other', 'baidu.com' => 'search_other', 'yandex.com' => 'search_other', 'yandex.ru' => 'search_other', 'search.brave.com' => 'search_other', 'ecosia.org' => 'search_other', 'search.naver.com' => 'search_other',
        'x.com' => 'social_x', 'twitter.com' => 'social_x', 't.co' => 'social_x',
        'instagram.com' => 'social_instagram', 'tiktok.com' => 'social_tiktok',
        'facebook.com' => 'social_other', 'fb.com' => 'social_other', 'fb.me' => 'social_other', 'youtube.com' => 'social_other', 'youtu.be' => 'social_other', 'reddit.com' => 'social_other', 'linkedin.com' => 'social_other', 'lnkd.in' => 'social_other', 'pinterest.com' => 'social_other', 'threads.net' => 'social_other', 'threads.com' => 'social_other', 'bsky.app' => 'social_other',
    ];

    public function __construct(private string $frontendUrl)
    {
        if (self::url($frontendUrl) === null) {
            throw new InvalidArgumentException('A valid HTTP(S) frontend origin is required.');
        }
    }

    public function inbound(string $referrer, string $wiki, string $source, string $medium, string $referrerHost = ''): TrafficBucket
    {
        $url = self::url($referrer);
        if ($url !== null && $this->internal($url)) {
            return $this->internalBucket($url['path'] ?? '/', $wiki);
        }
        $fallbackHost = self::host($referrerHost);
        $frontend = self::url($this->frontendUrl);
        if ($url === null && $frontend !== null && $fallbackHost === $frontend['host']) {
            $identifier = self::identifier($wiki);

            return $identifier === '' ? new TrafficBucket('internal_other') : new TrafficBucket('wiki', $identifier);
        }
        $source = strtolower($source);
        if (isset(self::SOURCES[$source]) && (in_array(strtolower($medium), self::MEDIUMS, true) || in_array($medium, ['', '(not set)'], true))) {
            return new TrafficBucket(self::SOURCES[$source]);
        }
        $host = $url['host'] ?? self::host($referrerHost);
        if ($host === '') {
            return new TrafficBucket('direct_unknown');
        }

        return $this->external($host);
    }

    public function outbound(string $type, string $path, string $host, string $wiki): ?TrafficBucket
    {
        // v2 strips query/hash before emission and emits only HTTP(S) page links.
        // Reject corrupt/legacy rows instead of treating script URLs as page links.
        if (! str_starts_with($path, '/') || strpbrk($path, "?#\r\n") !== false) {
            return null;
        }
        if ($type === 'external') {
            $host = self::host($host);

            return $host === '' ? null : $this->external($host);
        }
        if ($type !== 'wiki' && $type !== 'internal') {
            return null;
        }

        return $this->internalBucket($path, $wiki);
    }

    private function internalBucket(string $path, string $wiki): TrafficBucket
    {
        if (preg_match('~^/(?:(?:ja|en|ko)/wiki|wiki/(?:ja|en|ko))/([^/]+)/?$~D', $path, $match) && $match[1] !== 'edit') {
            return new TrafficBucket('wiki', self::identifier($wiki));
        }

        return new TrafficBucket('internal_other');
    }

    public static function identifier(string $value): string
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di', $value) ? strtolower($value) : '';
    }

    public static function host(string $value): string
    {
        $host = strtolower(rtrim($value, '.'));
        if (strlen($host) > 253 || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return '';
        }

        return $host;
    }

    private function external(string $host): TrafficBucket
    {
        foreach (self::HOSTS as $domain => $category) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return new TrafficBucket($category);
            }
        }

        return new TrafficBucket('external_other', $host);
    }

    /** @param array{scheme: string, host: string, port?: int, path?: string} $url */
    private function internal(array $url): bool
    {
        $frontend = self::url($this->frontendUrl);

        return $frontend !== null && $url['scheme'] === $frontend['scheme'] && $url['host'] === $frontend['host']
            && ($url['port'] ?? ($url['scheme'] === 'https' ? 443 : 80)) === ($frontend['port'] ?? ($frontend['scheme'] === 'https' ? 443 : 80));
    }

    /** @return array{scheme: string, host: string, port?: int, path?: string}|null */
    private static function url(string $value): ?array
    {
        $url = parse_url($value);
        if (! is_array($url) || ! isset($url['scheme'], $url['host']) || ! in_array(strtolower($url['scheme']), ['http', 'https'], true) || isset($url['user']) || isset($url['pass'])) {
            return null;
        }
        $url['scheme'] = strtolower($url['scheme']);
        $url['host'] = self::host($url['host']);
        if ($url['host'] === '') {
            return null;
        }

        return array_intersect_key($url, array_flip(['scheme', 'host', 'port', 'path']));
    }
}

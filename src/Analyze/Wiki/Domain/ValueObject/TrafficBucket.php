<?php

declare(strict_types=1);

namespace Source\Analyze\Wiki\Domain\ValueObject;

use InvalidArgumentException;

final readonly class TrafficBucket
{
    public const array CATEGORIES = ['wiki', 'internal_other', 'search_google', 'search_yahoo', 'search_bing', 'search_other', 'social_x', 'social_instagram', 'social_tiktok', 'social_other', 'ai_chatgpt', 'ai_gemini', 'ai_claude', 'ai_other', 'external_other', 'direct_unknown'];

    public function __construct(public string $category, public string $counterpart = '')
    {
        if (! in_array($category, self::CATEGORIES, true) || strlen($counterpart) > 253) {
            throw new InvalidArgumentException('Invalid traffic bucket.');
        }
    }
}

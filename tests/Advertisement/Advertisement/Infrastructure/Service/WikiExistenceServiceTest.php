<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Infrastructure\Service;

use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Advertisement\Application\Service\WikiExistenceServiceInterface;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\CreateWiki;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class WikiExistenceServiceTest extends TestCase
{
    public function testChecksWikiExistence(): void
    {
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        $service = $this->app()->make(WikiExistenceServiceInterface::class);
        self::assertFalse($service->exists($wiki));
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'ad-' . $wiki]);
        self::assertTrue($service->exists($wiki));
    }
}

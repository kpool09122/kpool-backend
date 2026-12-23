<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Query;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Query\AdvertisementReadModel;

class AdvertisementReadModelTest extends TestCase
{
    public function testSerialization(): void
    {
        $model = new AdvertisementReadModel('ad', 'wiki', 'Selected Wiki', 'image', '/preview/image', 'mobile-image', '/preview/mobile-image', 25, 10000, '2026-12-19T12:34:56+00:00', '2027-01-08T12:34:56+00:00', 'unpublished');
        self::assertSame([
            'advertisementIdentifier' => 'ad',
            'wikiIdentifier' => 'wiki',
            'wikiName' => 'Selected Wiki',
            'imageIdentifier' => 'image',
            'imageUrl' => '/preview/image',
            'mobileImageIdentifier' => 'mobile-image',
            'mobileImageUrl' => '/preview/mobile-image',
            'cpc' => 25,
            'budget' => 10000,
            'startsAt' => '2026-12-19T12:34:56+00:00',
            'endsAt' => '2027-01-08T12:34:56+00:00',
            'status' => 'unpublished',
        ], $model->toArray());
    }
}
